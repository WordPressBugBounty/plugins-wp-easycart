<?php
/**
 * WP EasyCart — building products with an AI assistant ( 6.0.7, after the first claude.ai runs: "those limitations will prevent
 * them from using it" ): photos from the media library or a web address, the store's saved option sets and modifiers, and one
 * product's whole setup read and changed after it is made: its option sets and what each choice adds, its variations, modifiers
 * and the questions customers answer, stock tracking, categories, brand and photos.
 *
 * A setup change is previewed first ( preview-product-setup answers each change as before → after and a plan_id ) and made by
 * update-product-setup, which the assistant asks the store owner before calling. Everything goes through the product writer and
 * the product builder, so the rules are the product editor's: a service's locks ( Square, a fulfillment partner ), the plan's
 * limits ( Pro for modifiers, variations' own details, photos per choice, more than two option sets ), the variation limit. A
 * part of a change with anything refused is left as it is, so a mistyped id never takes a product's photos, categories or
 * option sets away. The product's setup before the change is kept in Recent changes ( kind product_setup ), whose Undo puts it
 * back while nothing changed it since.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_abilities_products' ) ) :

	/**
	 * The product-building abilities.
	 */
	class wp_easycart_abilities_products {

		/** Photos one call may bring into the media library. */
		const MAX_DOWNLOADS = 10;

		/** Media library images one find-media call answers. */
		const MEDIA_PAGE = 20;

		/** Variations get-product-setup lists. */
		const MAX_VARIATIONS = 250;

		/** Variations above which a preview warns ( long lists for shoppers, a slow variation table ). */
		const MANY_VARIATIONS = 300;

		/**
		 * Hook Undo for setup changes ( Recent changes, undo-change ).
		 */
		public static function init() {
			add_filter( 'wp_easycart_settings_history_undo_product_setup', array( __CLASS__, 'undo_setup' ), 10, 2 );
		}

		/* ---- Definitions ---- */

		/**
		 * The option set shapes create-product and preview-product-setup share.
		 *
		 * @return array JSON Schema for one option set.
		 */
		public static function option_schema() {
			return array(
				'type'       => 'object',
				'properties' => array(
					'set'     => array(
						'type'        => 'integer',
						'description' => 'One of the store\'s saved variation sets by id ( list-option-sets ), used as it is: leave out name, choices and prices ( a saved set\'s prices are shared by every product using it ).',
					),
					'name'    => array( 'type' => 'string' ),
					'choices' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
					'prices'  => array(
						'type'                 => 'object',
						'description'          => 'What a choice adds to the product\'s price, by its name, such as {"3 tiers": 150}. Choices left out add nothing ( on a product that has them, they keep what they add ). Amounts are 0 or more.',
						'additionalProperties' => array( 'type' => array( 'number', 'string' ) ),
					),
					'style'   => array(
						'type' => 'string',
						'enum' => array( 'dropdown', 'swatches' ),
					),
				),
			);
		}

		/**
		 * A modifier made for the product ( gift wrap, a delivery charge ), as new_modifiers takes it.
		 *
		 * @return array JSON Schema for one modifier.
		 */
		public static function addon_schema() {
			return array(
				'type'       => 'object',
				'properties' => array(
					'name'     => array( 'type' => 'string' ),
					'type'     => array(
						'type'        => 'string',
						'enum'        => array( 'dropdown', 'choices', 'checkboxes' ),
						'description' => 'dropdown ( default ), choices ( one of them, as buttons ) or checkboxes ( any of them ).',
					),
					'choices'  => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
					'prices'   => array(
						'type'                 => 'object',
						'description'          => 'What each choice adds, by its name, such as {"Gift wrap": 5}.',
						'additionalProperties' => array( 'type' => array( 'number', 'string' ) ),
					),
					'charged'  => array(
						'type'        => 'string',
						'enum'        => array( 'each', 'once' ),
						'description' => 'each ( default ): the price is added to every item bought; once: added once to the order line, whatever the quantity.',
					),
					'required' => array( 'type' => 'boolean' ),
					'share'    => array(
						'type'        => 'boolean',
						'description' => 'true: save it to the store\x27s modifiers too, so other products add this one ( add_modifiers ) instead of each having its own copy. Use it for anything several products offer, such as milk or syrups on drinks.',
					),
				),
				'required'   => array( 'name', 'choices' ),
			);
		}

		/**
		 * What customers type in or upload.
		 *
		 * @return array JSON Schema for one input.
		 */
		public static function input_schema() {
			return array(
				'type'       => 'object',
				'properties' => array(
					'type'       => array(
						'type' => 'string',
						'enum' => array( 'text', 'textarea', 'date', 'file' ),
					),
					'label'      => array(
						'type'        => 'string',
						'description' => 'What the product page asks, such as "Name on the cake".',
					),
					'required'   => array( 'type' => 'boolean' ),
					'max_length' => array(
						'type'        => 'integer',
						'description' => 'Text: the most characters ( 0 = no limit ).',
					),
				),
				'required'   => array( 'type', 'label' ),
			);
		}

		/**
		 * A variation's own details.
		 *
		 * @return array JSON Schema for one variation.
		 */
		public static function variation_schema() {
			return array(
				'type'       => 'object',
				'properties' => array(
					'choices' => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'string' ),
						'description' => 'One choice of each option set, in the option sets\' order, such as ["Large", "Red"].',
					),
					'sku'     => array( 'type' => 'string' ),
					'price'   => array(
						'type'        => array( 'number', 'string' ),
						'description' => 'Its own price, in place of the product\'s price and what its choices add.',
					),
					'weight'  => array( 'type' => array( 'number', 'string' ) ),
					'stock'   => array(
						'type'        => 'integer',
						'description' => 'Units in stock, when stock is counted per variation.',
					),
					'active'  => array(
						'type'        => 'boolean',
						'description' => 'false: shoppers can\'t buy this combination.',
					),
				),
				'required'   => array( 'choices' ),
			);
		}

		/**
		 * Photos for each choice of the first option set.
		 *
		 * @return array JSON Schema.
		 */
		public static function option_photos_schema() {
			return array(
				'type'        => 'array',
				'description' => 'Photos shown when a choice of the first option set is picked, such as each colour ( Pro ).',
				'items'       => array(
					'type'       => 'object',
					'properties' => array(
						'choice' => array( 'type' => 'string' ),
						'images' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'integer' ),
						),
					),
					'required'   => array( 'choice', 'images' ),
				),
			);
		}

		/**
		 * The definitions ( see wp_easycart_abilities::definitions() ).
		 *
		 * @return array
		 */
		public static function definitions() {
			$products = array( 'wpec_products' );
			$product  = array(
				'product_id' => array( 'type' => 'integer' ),
				'find_sku'   => array(
					'type'        => 'string',
					'description' => 'The product\'s SKU, when its product_id is not known.',
				),
			);
			$change   = array_merge(
				$product,
				array(
					'options'        => array(
						'type'        => 'array',
						'description' => 'The product\'s option sets as they should be, in order ( up to 2 on the Free plan, 5 on Pro ): every set it keeps, changed or not. A set the list leaves out is taken off. Choices that stay keep their variations\' details.',
						'items'       => self::option_schema(),
					),
					'prices'         => array(
						'type'                 => 'object',
						'description'          => 'Change only what choices add, by option set name and choice, such as {"Tiers": {"3 tiers": 175}}, without restating the option sets. Only the product\'s own sets: a saved set is shared with other products.',
						'additionalProperties' => array(
							'type'                 => 'object',
							'additionalProperties' => array( 'type' => array( 'number', 'string' ) ),
						),
					),
					'variations'     => array(
						'type'        => 'array',
						'description' => 'Variations to change ( Pro ): each named by its choices; only the fields given change.',
						'items'       => self::variation_schema(),
					),
					'stock_tracking' => array(
						'type'        => 'string',
						'enum'        => array( 'none', 'total', 'variation' ),
						'description' => 'Not counted, one count for the product, or a count for each variation ( Pro ).',
					),
					'quantity'       => array(
						'type'        => 'integer',
						'description' => 'Units in stock, when stock is counted as one total ( with stock_tracking total, or on its own for a product that already counts a total ). 0 shows it sold out.',
					),
					'add_modifiers'  => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'integer' ),
						'description' => 'Saved modifiers to add, by id ( list-option-sets; Pro ).',
					),
					'new_modifiers'  => array(
						'type'        => 'array',
						'description' => 'Modifiers to make for this product, such as gift wrap, a message card or a delivery charge, with what each choice adds ( Pro ).',
						'items'       => self::addon_schema(),
					),
					'inputs'         => array(
						'type'        => 'array',
						'description' => 'Questions customers answer on the product page by typing, picking a date or uploading a file, such as a name to engrave ( Pro ).',
						'items'       => self::input_schema(),
					),
					'remove'         => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'integer' ),
						'description' => 'Modifiers or questions to take off this product, by the id get-product-setup lists. A saved modifier stays in the store; one made for this product is deleted.',
					),
					'categories'     => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'integer' ),
						'description' => 'The categories it is in, as they should be ( replaces them ).',
					),
					'new_categories' => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'string' ),
						'description' => 'Categories to make ( or find by name ) and put it in.',
					),
					'brand'          => array(
						'type'        => 'string',
						'description' => 'Its brand by name: found in any case, else made.',
					),
					'brand_id'       => array(
						'type'        => 'integer',
						'description' => 'Its brand by id; 0 for none.',
					),
					'images'         => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'integer' ),
						'description' => 'Its photos as media library ids, the main photo first ( replaces them ). find-media and add-media-from-url give ids.',
					),
					'option_photos'  => self::option_photos_schema(),
				)
			);
			return array(
				'find-media'            => array(
					'label'       => __( 'Find photos', 'wp-easycart' ),
					'description' => 'Images in the WordPress media library, newest first or by words in their title, file name or alt text: id ( for create-product and preview-product-setup ), title, alt text, size and address. 20 at a time with offset.',
					'category'    => 'wp-easycart-catalog',
					'caps'        => $products,
					'input'       => array(
						'search' => array( 'type' => 'string' ),
						'offset' => array( 'type' => 'integer' ),
					),
					'callback'    => array( __CLASS__, 'find_media' ),
				),
				'add-media-from-url'    => array(
					'label'       => __( 'Add photos from a web address', 'wp-easycart' ),
					'description' => 'Copy up to 10 images from public web addresses ( http or https ) into the media library and answer their ids for a product. Only images the store owner may use: their own site, a supplier\'s product photos they are allowed to use, their own uploads. The address must be the image file itself, not a page showing it; Google Drive and Dropbox share links are turned into their download links. A photo already copied from the same address is reused. JPEG, PNG, GIF, WebP or AVIF, and HEIC where the server can turn it into a JPEG, up to 20 MB each. Give a title: the file is named after it when the address names nothing useful.',
					'category'    => 'wp-easycart-catalog',
					'kind'        => 'change',
					'ask'         => true,
					'caps'        => $products,
					'input'       => array(
						'images'     => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'url'   => array( 'type' => 'string' ),
									'alt'   => array(
										'type'        => 'string',
										'description' => 'What the photo shows, for shoppers who can\'t see it and for search engines.',
									),
									'title' => array( 'type' => 'string' ),
								),
								'required'   => array( 'url' ),
							),
						),
						'product_id' => array(
							'type'        => 'integer',
							'description' => 'The product the photos are for ( they are filed under its page ); nothing on the product changes.',
						),
					),
					'required'    => array( 'images' ),
					'callback'    => array( __CLASS__, 'add_media' ),
				),
				'list-option-sets'      => array(
					'label'       => __( 'List option sets', 'wp-easycart' ),
					'description' => 'The store\'s saved option sets, shared by products: variation sets ( such as Size or Colour: each combination is a variation; use one in create-product or preview-product-setup as options [ { "set": id } ] ) and modifiers ( such as gift wrap or engraving text, with what each choice adds; add one with modifiers or add_modifiers, Pro ). Each with how many products use it, its label ( what the product page shows, a dropdown\x27s first line ), the name the cart prints with the choice, and a prompt_hint when a dropdown\x27s label is a bare name. Change one with preview-option-set-changes.',
					'category'    => 'wp-easycart-catalog',
					'caps'        => $products,
					'input'       => array(
						'search' => array( 'type' => 'string' ),
						'kind'   => array(
							'type' => 'string',
							'enum' => array( 'all', 'variation', 'modifier' ),
						),
					),
					'callback'    => array( __CLASS__, 'option_sets' ),
				),
				'get-product-setup'     => array(
					'label'       => __( 'Get a product\'s setup', 'wp-easycart' ),
					'description' => 'One product\'s setup: what kind of product it is ( its type, whether it ships or is picked up, a download, a subscription, a gift card ) and whether it takes backorders, its option sets with what each choice adds ( own or a saved set shared with other products ), its variations with their SKU, price, weight, stock and on or off, its modifiers and the questions customers answer ( ids for remove, and for preview-option-set-changes: rename, labels, prices, saving a product\x27s own set for other products ), stock tracking, categories, brand, photos and photos per choice, and what a service manages ( locked ). Read it before preview-product-setup, and keep changes to what the kind can use ( no delivery charge on a product that is picked up ).',
					'category'    => 'wp-easycart-catalog',
					'caps'        => $products,
					'input'       => $product,
					'callback'    => array( __CLASS__, 'get_setup' ),
				),
				'preview-product-setup' => array(
					'label'       => __( 'Preview product setup changes', 'wp-easycart' ),
					'description' => 'Check changes to one product\'s setup before making them: option sets and what choices add, variations, stock tracking, modifiers, questions for customers, categories, brand and photos. Answers each change as before → after, the variations before and after, warnings to show the store owner, anything refused and why ( a part with anything refused is left as it is ), and a plan_id for update-product-setup. Read get-product-setup first.',
					'category'    => 'wp-easycart-catalog',
					'kind'        => 'preview',
					'caps'        => $products,
					'input'       => $change,
					'callback'    => array( __CLASS__, 'preview_setup' ),
				),
				'update-product-setup'  => array(
					'label'       => __( 'Update a product\'s setup', 'wp-easycart' ),
					'description' => 'Make the setup changes a preview-product-setup plan_id holds; show the store owner the preview\'s changes and warnings first. Recent changes lists them with Undo ( undo-change with the batch this answers ), which puts the product\'s setup back while nothing changed it since.',
					'category'    => 'wp-easycart-catalog',
					'kind'        => 'change',
					'ask'         => true,
					'caps'        => $products,
					'input'       => array(
						'plan_id' => array( 'type' => 'string' ),
					),
					'required'    => array( 'plan_id' ),
					'callback'    => array( __CLASS__, 'update_setup' ),
				),
			);
		}

		/* ---- Helpers ---- */

		/**
		 * Plain text.
		 *
		 * @param string $value Text.
		 * @return string
		 */
		private static function text( $value ) {
			return wp_easycart_abilities_setup::text( $value );
		}

		/**
		 * A name to compare ( spaces around it and case ignored ).
		 *
		 * @param string $value Name.
		 * @return string
		 */
		public static function key( $value ) {
			$value = trim( (string) $value );
			return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value ) : strtolower( $value );
		}

		/**
		 * An amount given as a number or as text in the store's money.
		 *
		 * @param mixed $value Amount.
		 * @return float|null null when it is not an amount.
		 */
		private static function amount( $value ) {
			if ( is_numeric( $value ) ) {
				return (float) $value;
			}
			return class_exists( 'wp_easycart_admin_setup_area' ) ? wp_easycart_admin_setup_area::parse_money( (string) $value ) : null;
		}

		/**
		 * The product a change names.
		 *
		 * @param array $in product_id or find_sku.
		 * @return object|WP_Error ec_product row.
		 */
		private static function find_product( $in ) {
			global $wpdb;
			$row = null;
			if ( ! empty( $in['product_id'] ) ) {
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', (int) $in['product_id'] ) );
			} elseif ( ! empty( $in['find_sku'] ) ) {
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE model_number = %s', sanitize_text_field( (string) $in['find_sku'] ) ) );
			}
			return $row ? $row : new WP_Error( 'wp_easycart_product', __( 'No product has that product_id or SKU.', 'wp-easycart' ) );
		}

		/**
		 * The plan's words for what needs Pro.
		 *
		 * @param string[] $needs What needs it.
		 * @return WP_Error
		 */
		public static function needs_pro( $needs ) {
			$plan = wp_easycart_admin_product_builder::plan();
			$text = wp_easycart_admin_product_builder::text();
			$what = implode( '; ', array_unique( $needs ) );
			$out  = sprintf( $text['lock'], $what, $plan['plan'] );
			if ( 'update' === $plan['state'] ) {
				$out .= ' ' . __( 'Update WP EasyCart PRO to use it.', 'wp-easycart' );
			}
			return new WP_Error( 'wp_easycart_builder_plan', self::text( $out ) );
		}

		/**
		 * What each choice adds, by name, as preview-product-setup and create-product read it.
		 *
		 * @param string $set     Option set name.
		 * @param array  $choices Choices.
		 * @param array  $raw     Choice name => amount.
		 * @return array|WP_Error choice as given in choices => amount.
		 */
		public static function choice_prices( $set, $choices, $raw ) {
			$names = array();
			foreach ( $choices as $choice ) {
				$names[ self::key( $choice ) ] = (string) $choice;
			}
			$out = array();
			foreach ( (array) $raw as $name => $amount ) {
				$key = self::key( $name );
				if ( ! isset( $names[ $key ] ) ) {
					/* translators: 1: choice name, 2: option set name */
					return new WP_Error( 'wp_easycart_choice_price', sprintf( __( 'A price names “%1$s”, which isn’t a choice of %2$s.', 'wp-easycart' ), (string) $name, $set ) );
				}
				$value = self::amount( $amount );
				if ( null === $value || $value < 0 ) {
					/* translators: 1: choice name, 2: option set name */
					return new WP_Error( 'wp_easycart_choice_price', sprintf( __( 'The price added for “%1$s” in %2$s must be an amount of 0 or more.', 'wp-easycart' ), (string) $name, $set ) );
				}
				$out[ $names[ $key ] ] = round( (float) $value, 2 );
			}
			return $out;
		}

		/**
		 * Choices as given, each once ( the same name in any case and spacing counts once ).
		 *
		 * @param array    $raw      Choices.
		 * @param string   $set      Option set or modifier name, for the warning.
		 * @param string[] $warnings Warnings to add to ( a choice given twice ).
		 * @return string[]
		 */
		public static function unique_choices( $raw, $set, &$warnings ) {
			$choices = array();
			$seen    = array();
			foreach ( (array) $raw as $choice ) {
				$choice = trim( sanitize_text_field( (string) $choice ) );
				if ( '' === $choice ) {
					continue;
				}
				if ( isset( $seen[ self::key( $choice ) ] ) ) {
					/* translators: 1: choice, 2: option set or modifier name */
					$warnings[] = sprintf( __( '“%1$s” was given twice in %2$s; it is listed once.', 'wp-easycart' ), $choice, $set );
					continue;
				}
				$seen[ self::key( $choice ) ] = true;
				$choices[]                    = $choice;
			}
			return $choices;
		}

		/**
		 * Whether a modifier sounds like delivery or shipping ( for a product that doesn't ship ).
		 *
		 * @param array $set addon_set().
		 * @return bool
		 */
		public static function sounds_like_delivery( $set ) {
			$words = array( $set['name'] );
			foreach ( $set['items'] as $item ) {
				$words[] = $item['name'];
			}
			/**
			 * Words that make a modifier read as delivery, for the warning on a product that is picked up or doesn't ship.
			 *
			 * @since 6.0.7
			 * @param string $pattern A regular expression.
			 */
			$pattern = (string) apply_filters( 'wp_easycart_abilities_delivery_words', '/\b(deliver(y|ies|ed)?|shipping|ship(ped)?|postage|courier|freight)\b/i' );
			return (bool) preg_match( $pattern, implode( ' ', $words ) );
		}

		/**
		 * How a product reaches the customer, in the words a warning uses: picked up, not shipped, or '' when it ships.
		 *
		 * @param object $row ec_product row.
		 * @return string
		 */
		public static function not_shipped_words( $row ) {
			if ( ! empty( $row->is_preorder_type ) ) {
				return __( 'is ordered ahead and picked up', 'wp-easycart' );
			}
			if ( ! empty( $row->is_restaurant_type ) ) {
				return __( 'is a restaurant item that is picked up', 'wp-easycart' );
			}
			if ( empty( $row->is_shippable ) ) {
				return __( 'doesn’t ship', 'wp-easycart' );
			}
			return '';
		}

		/**
		 * A modifier made for the product as the writer makes it ( wp_easycart_product_writer::add_owned_modifier() ).
		 *
		 * @param array $raw name, type, choices, prices, charged, required.
		 * @return array|WP_Error merged lists the warnings for choices given twice; take it off before the writer.
		 */
		public static function addon_set( $raw ) {
			$raw     = (array) $raw;
			$name    = isset( $raw['name'] ) ? trim( sanitize_text_field( (string) $raw['name'] ) ) : '';
			$merged  = array();
			$choices = self::unique_choices( isset( $raw['choices'] ) ? (array) $raw['choices'] : array(), $name, $merged );
			if ( '' === $name || ! $choices ) {
				return new WP_Error( 'wp_easycart_addon', __( 'A modifier needs a name and at least one choice.', 'wp-easycart' ) );
			}
			$prices = self::choice_prices( $name, $choices, isset( $raw['prices'] ) ? (array) $raw['prices'] : array() );
			if ( is_wp_error( $prices ) ) {
				return $prices;
			}
			$types = array(
				'dropdown'   => 'combo',
				'choices'    => 'radio',
				'checkboxes' => 'checkbox',
			);
			$once  = isset( $raw['charged'] ) && 'once' === $raw['charged'];
			$items = array();
			foreach ( $choices as $choice ) {
				$add     = isset( $prices[ $choice ] ) ? $prices[ $choice ] : 0;
				$items[] = array(
					'name'    => $choice,
					'price'   => $once ? 0 : $add,
					'onetime' => $once ? $add : 0,
				);
			}
			return array(
				'name'     => $name,
				'type'     => ( isset( $raw['type'] ) && isset( $types[ $raw['type'] ] ) ) ? $types[ $raw['type'] ] : 'combo',
				'required' => empty( $raw['required'] ) ? 0 : 1,
				'items'    => $items,
				'share'    => empty( $raw['share'] ) ? 0 : 1,
				'merged'   => $merged,
			);
		}

		/**
		 * A prompt suggestion for a dropdown whose label is a bare name ( wp_easycart_abilities_option_sets::prompt_hint() ).
		 *
		 * @param object $row ec_option row.
		 * @return string
		 */
		private static function prompt_hint( $row ) {
			return class_exists( 'wp_easycart_abilities_option_sets' ) ? wp_easycart_abilities_option_sets::prompt_hint( $row ) : '';
		}

		/**
		 * What to say when a modifier about to be made exists already ( 6.0.7, Batch 5: the café run made Milk seven times, one copy a
		 * drink ): one of the store's saved modifiers of the same name, or other products' own copies.
		 *
		 * @param array $set        addon_set().
		 * @param int   $product_id The product it is for ( 0 for one not made yet ).
		 * @return string[] Warnings.
		 */
		public static function reuse_hints( $set, $product_id = 0 ) {
			global $wpdb;
			$out = array();
			if ( ! wp_easycart_product_writer::ready() ) {
				return $out;
			}
			$key   = self::key( $set['name'] );
			$saved = array();
			$own   = array();
			foreach ( (array) $wpdb->get_results( "SELECT option_id, option_name, owner_product_id FROM ec_option WHERE option_type NOT IN ( 'basic-combo', 'basic-swatch' )" ) as $row ) {
				if ( self::key( self::text( $row->option_name ) ) !== $key ) {
					continue;
				}
				if ( 0 === (int) $row->owner_product_id ) {
					$saved[] = (int) $row->option_id;
				} elseif ( (int) $row->owner_product_id !== (int) $product_id ) {
					$own[ (int) $row->owner_product_id ] = (int) $row->option_id;
				}
			}
			if ( $saved ) {
				$uses  = self::set_uses( $saved );
				$out[] = sprintf(
					/* translators: 1: modifier, 2: id, 3: products */
					__( 'The store already has a saved modifier called %1$s ( id %2$d, on %3$d products ): add that one ( add_modifiers, or modifiers on create-product ) instead of making another copy, unless this one must differ.', 'wp-easycart' ),
					self::text( $set['name'] ),
					$saved[0],
					isset( $uses[ $saved[0] ] ) ? (int) $uses[ $saved[0] ] : 0
				);
			} elseif ( $own ) {
				$out[] = sprintf(
					/* translators: 1: products, 2: modifier */
					_n( '%1$d other product has its own %2$s modifier. Make this one with share: true, then preview-option-set-changes with merge_copies: true puts the saved one in place of the copies.', '%1$d other products have their own %2$s modifier. Make this one with share: true, then preview-option-set-changes with merge_copies: true puts the saved one in place of the copies.', count( $own ), 'wp-easycart' ),
					count( $own ),
					self::text( $set['name'] )
				);
			}
			return $out;
		}

		/**
		 * A modifier made for the product, in words: "Gift wrap: None, Gift wrap ( + $5.00 )".
		 *
		 * @param array $set addon_set().
		 * @return string
		 */
		private static function addon_words( $set ) {
			$out = array();
			foreach ( $set['items'] as $item ) {
				$out[] = self::choice_words( $item['name'], $item['price'], $item['onetime'] );
			}
			return $set['name'] . ': ' . implode( ', ', $out ) . ( $set['required'] ? ' ' . __( '( required )', 'wp-easycart' ) : '' );
		}

		/**
		 * A choice with what it adds.
		 *
		 * @param string $name    Choice.
		 * @param float  $price   Added to each item.
		 * @param float  $onetime Added once.
		 * @return string
		 */
		private static function choice_words( $name, $price, $onetime = 0 ) {
			if ( (float) $price > 0 ) {
				return sprintf( '%s ( + %s )', $name, wp_easycart_abilities::money( $price ) );
			}
			if ( (float) $onetime > 0 ) {
				/* translators: 1: choice, 2: amount */
				return sprintf( __( '%1$s ( + %2$s once )', 'wp-easycart' ), $name, wp_easycart_abilities::money( $onetime ) );
			}
			return (string) $name;
		}

		/**
		 * Inputs as the writer makes them ( wp_easycart_product_writer::add_owned_input() ).
		 *
		 * @param array $raw Inputs.
		 * @return array
		 */
		public static function input_sets( $raw ) {
			$list = array();
			foreach ( (array) $raw as $input ) {
				$input  = (array) $input;
				$list[] = array(
					'type'       => isset( $input['type'] ) ? (string) $input['type'] : '',
					'label'      => isset( $input['label'] ) ? (string) $input['label'] : '',
					'max_length' => isset( $input['max_length'] ) ? (int) $input['max_length'] : 0,
					'required'   => ! empty( $input['required'] ),
				);
			}
			return wp_easycart_admin_product_builder::clean_inputs( $list );
		}

		/**
		 * Variation rows as the product builder writes them ( wp_easycart_admin_product_builder::variant_rows() ).
		 *
		 * @param array $raw choices, sku, price, weight, stock, active.
		 * @return array list of array( v, sku, price, weight, q, on ).
		 */
		public static function variation_rows( $raw ) {
			$out = array();
			foreach ( array_slice( (array) $raw, 0, 200 ) as $row ) {
				$row   = (array) $row;
				$entry = array( 'v' => isset( $row['choices'] ) ? array_values( (array) $row['choices'] ) : array() );
				foreach ( array( 'sku', 'price', 'weight' ) as $field ) {
					if ( isset( $row[ $field ] ) && '' !== trim( (string) $row[ $field ] ) ) {
						$entry[ $field ] = (string) $row[ $field ];
					}
				}
				if ( isset( $row['stock'] ) && '' !== trim( (string) $row['stock'] ) ) {
					$entry['q'] = (string) max( 0, (int) $row['stock'] );
				}
				if ( array_key_exists( 'active', $row ) ) {
					$entry['on'] = ! empty( $row['active'] );
				}
				$out[] = $entry;
			}
			return $out;
		}

		/**
		 * Photos per choice as the product builder takes them ( vimg ).
		 *
		 * @param array $raw choice, images.
		 * @return array list of array( n, images ).
		 */
		public static function option_photo_rows( $raw ) {
			$out = array();
			foreach ( (array) $raw as $row ) {
				$row   = (array) $row;
				$out[] = array(
					'n'      => isset( $row['choice'] ) ? (string) $row['choice'] : '',
					'images' => isset( $row['images'] ) ? array_map( 'intval', (array) $row['images'] ) : array(),
				);
			}
			return $out;
		}

		/**
		 * Images among these ids ( attachments that are images ), in order, each once.
		 *
		 * @param array $ids Ids.
		 * @return array good => ids, bad => ids.
		 */
		private static function image_ids( $ids ) {
			$good = array();
			$bad  = array();
			foreach ( (array) $ids as $id ) {
				$id = (int) $id;
				if ( $id > 0 && wp_attachment_is_image( $id ) ) {
					if ( ! in_array( $id, $good, true ) ) {
						$good[] = $id;
					}
				} else {
					$bad[] = $id;
				}
			}
			return array(
				'good' => $good,
				'bad'  => $bad,
			);
		}

		/**
		 * Photos in words for a preview: each by its title and id, the main photo first.
		 *
		 * @param array $photos Attachment ids, or addresses ( the free plan's photo slots, a gallery's image: entries ).
		 * @param bool  $main   Name the first one the main photo ( the product's photos; not a choice's, not a list of some ).
		 * @return string
		 */
		private static function photo_words( $photos, $main = true ) {
			$out = array();
			foreach ( array_values( (array) $photos ) as $at => $photo ) {
				if ( is_numeric( $photo ) ) {
					$title = self::text( get_the_title( (int) $photo ) );
					$words = ( '' !== $title ? $title : __( 'Untitled', 'wp-easycart' ) ) . ' ( ' . (int) $photo . ' )';
				} else {
					$words = wp_basename( (string) wp_parse_url( preg_replace( '/^image:/', '', (string) $photo ), PHP_URL_PATH ) );
				}
				/* translators: %s: the main photo */
				$out[] = ( $main && 0 === $at ) ? sprintf( __( '%s, the main photo', 'wp-easycart' ), $words ) : $words;
			}
			return $out ? implode( '; ', $out ) : __( 'None', 'wp-easycart' );
		}

		/**
		 * The photos a product shows now: its gallery, else its photo slots.
		 *
		 * @param object $row ec_product row.
		 * @return array Attachment ids or addresses.
		 */
		private static function photos_now( $row ) {
			$out = array();
			foreach ( array_filter( array_map( 'trim', explode( ',', (string) $row->product_images ) ) ) as $token ) {
				$out[] = is_numeric( $token ) ? (int) $token : $token;
			}
			if ( ! $out ) {
				for ( $i = 1; $i <= 5; $i++ ) {
					if ( '' !== (string) $row->{'image' . $i} ) {
						$out[] = (string) $row->{'image' . $i};
					}
				}
			}
			return $out;
		}

		/* ---- Media ---- */

		/**
		 * One image as an assistant reads it.
		 *
		 * @param int $id Attachment.
		 * @return array
		 */
		private static function media_out( $id ) {
			$meta = wp_get_attachment_metadata( $id );
			$file = get_attached_file( $id );
			$out  = array(
				'id'     => (int) $id,
				'title'  => self::text( get_the_title( $id ) ),
				'alt'    => self::text( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ),
				'file'   => $file ? wp_basename( $file ) : '',
				'width'  => is_array( $meta ) && isset( $meta['width'] ) ? (int) $meta['width'] : 0,
				'height' => is_array( $meta ) && isset( $meta['height'] ) ? (int) $meta['height'] : 0,
				'url'    => (string) wp_get_attachment_url( $id ),
				'added'  => (string) get_the_date( 'Y-m-d', $id ),
			);
			/* 6.0.7 ( case study L18: two photos had none, so a store card loaded a 4.4 MB file ): the smaller copies WordPress made. */
			if ( class_exists( 'wp_easycart_abilities_media' ) ) {
				$state                 = wp_easycart_abilities_media::sizes_state( $id );
				$out['smaller_copies'] = $state['copies'];
				if ( '' !== $state['note'] ) {
					$out['note'] = $state['note'];
				}
			}
			return $out;
		}

		/**
		 * Images in the media library.
		 *
		 * @param array $in search, offset.
		 * @return array
		 */
		public static function find_media( $in ) {
			$offset = isset( $in['offset'] ) ? max( 0, (int) $in['offset'] ) : 0;
			$args   = array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image',
				'posts_per_page' => self::MEDIA_PAGE,
				'offset'         => $offset,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'ids',
			);
			$search = isset( $in['search'] ) ? trim( sanitize_text_field( (string) $in['search'] ) ) : '';
			if ( '' !== $search ) {
				$args['s'] = $search;
			}
			$query = new WP_Query( $args );
			$ids   = array_map( 'intval', (array) $query->posts );
			if ( '' !== $search && ! $ids && 0 === $offset ) {
				/* WordPress's search reads titles and captions only: try the alt text and the file name too. */
				global $wpdb;
				$like  = '%' . $wpdb->esc_like( $search ) . '%';
				$ids   = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE %s AND ( ( m.meta_key = '_wp_attachment_image_alt' AND m.meta_value LIKE %s ) OR ( m.meta_key = '_wp_attached_file' AND m.meta_value LIKE %s ) ) ORDER BY p.post_date DESC LIMIT %d", 'image/%', $like, $like, self::MEDIA_PAGE ) ) );
				$total = count( $ids );
			} else {
				$total = (int) $query->found_posts;
			}
			$out = array();
			foreach ( $ids as $id ) {
				$out[] = self::media_out( $id );
			}
			return wp_easycart_abilities::answer(
				/* translators: 1: images shown, 2: images found */
				sprintf( _n( '%1$d of %2$d image.', '%1$d of %2$d images.', $total, 'wp-easycart' ), count( $out ), $total ),
				array(
					'images'      => $out,
					'total'       => $total,
					'next_offset' => ( $offset + count( $out ) < $total ) ? $offset + count( $out ) : null,
				),
				array( __( 'Media library', 'wp-easycart' ) => admin_url( 'upload.php' ) )
			);
		}

		/**
		 * Copy images from web addresses into the media library.
		 *
		 * @param array $in images ( url, alt, title ), product_id.
		 * @return array|WP_Error
		 */
		public static function add_media( $in ) {
			if ( ! current_user_can( 'upload_files' ) ) {
				return new WP_Error( 'wp_easycart_media_cap', __( 'The WordPress user the assistant signs in as can’t add files to the media library.', 'wp-easycart' ) );
			}
			$images = array_slice( isset( $in['images'] ) ? array_values( (array) $in['images'] ) : array(), 0, self::MAX_DOWNLOADS + 1 );
			if ( ! $images ) {
				return new WP_Error( 'wp_easycart_media_none', __( 'Give at least one image address.', 'wp-easycart' ) );
			}
			if ( count( $images ) > self::MAX_DOWNLOADS ) {
				/* translators: %d: images */
				return new WP_Error( 'wp_easycart_media_many', sprintf( __( 'Add at most %d images at a time.', 'wp-easycart' ), self::MAX_DOWNLOADS ) );
			}
			$product_id = isset( $in['product_id'] ) ? (int) $in['product_id'] : 0;
			$added      = array();
			$failed     = array();
			foreach ( $images as $image ) {
				$image = is_array( $image ) ? $image : array( 'url' => $image );
				$url   = isset( $image['url'] ) ? trim( (string) $image['url'] ) : '';
				if ( ! preg_match( '#^https?://#i', $url ) ) {
					$failed[] = array(
						'url' => $url,
						'why' => __( 'It needs a web address starting with https:// ( or http:// ) that leads to the image.', 'wp-easycart' ),
					);
					continue;
				}
				if ( ! wp_http_validate_url( $url ) ) {
					$failed[] = array(
						'url' => $url,
						'why' => __( 'That address is on a private or local network ( such as 127.0.0.1 or the server’s own network ), which WordPress never fetches. Use a public web address.', 'wp-easycart' ),
					);
					continue;
				}
				$alt   = isset( $image['alt'] ) ? trim( sanitize_text_field( (string) $image['alt'] ) ) : '';
				$title = isset( $image['title'] ) ? trim( sanitize_text_field( (string) $image['title'] ) ) : '';
				$id    = wp_easycart_product_writer::attachment( $url, $product_id, '' !== $title ? $title : $alt );
				if ( is_wp_error( $id ) ) {
					$failed[] = array(
						'url' => $url,
						'why' => self::text( $id->get_error_message() ),
					);
					continue;
				}
				$reused = (int) get_post_meta( $id, '_wp_easycart_assistant_added', true ) > 0 || get_post_time( 'U', true, $id ) < time() - 60;
				if ( '' !== $alt && ( ! $reused || '' === (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ) {
					update_post_meta( $id, '_wp_attachment_image_alt', $alt );
				}
				if ( '' !== $title && ! $reused ) {
					wp_update_post(
						array(
							'ID'         => $id,
							'post_title' => $title,
						)
					);
				}
				if ( ! $reused ) {
					update_post_meta( $id, '_wp_easycart_assistant_added', time() );
					wp_easycart_settings_history::note(
						array(
							'kind'     => 'note',
							'key'      => 'media:' . $id,
							'label'    => __( 'Photo added to the media library', 'wp-easycart' ),
							'new'      => $id,
							'new_text' => wp_basename( (string) get_attached_file( $id ) ),
						)
					);
				}
				/* 6.0.7 ( case study L18 ): a photo saved without its smaller copies gets them now, or says why not. */
				if ( class_exists( 'wp_easycart_abilities_media' ) ) {
					$state = wp_easycart_abilities_media::sizes_state( $id );
					if ( '' !== $state['note'] ) {
						$rebuilt = wp_easycart_abilities_media::rebuild_one( $id );
						if ( is_wp_error( $rebuilt ) ) {
							$image['sizes_why'] = wp_strip_all_tags( $rebuilt->get_error_message() );
						}
					}
				}
				$out           = self::media_out( $id );
				$out['reused'] = $reused;
				if ( ! empty( $image['sizes_why'] ) ) {
					$out['note'] = $image['sizes_why'];
				}
				$from_type     = strtolower( pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
				$saved_type    = strtolower( pathinfo( $out['file'], PATHINFO_EXTENSION ) );
				if ( in_array( $from_type, array( 'heic', 'heif' ), true ) && '' !== $saved_type && $saved_type !== $from_type ) {
					/* translators: %s: the file type it was saved as, such as JPG */
					$out['note'] = sprintf( __( 'A HEIC photo, saved as %s so every browser shows it.', 'wp-easycart' ), strtoupper( $saved_type ) );
				}
				$added[] = $out;
			}
			$batch = wp_easycart_abilities::commit();
			return wp_easycart_abilities::answer(
				/* translators: %d: images */
				sprintf( _n( '%d image is in the media library.', '%d images are in the media library.', count( $added ), 'wp-easycart' ), count( $added ) ) . ( $failed ? ' ' . __( 'Some could not be added; see failed.', 'wp-easycart' ) : '' ),
				array(
					'images' => $added,
					'failed' => $failed,
					'batch'  => $batch,
				),
				array( __( 'Media library', 'wp-easycart' ) => admin_url( 'upload.php' ) )
			);
		}

		/* ---- Saved option sets ---- */

		/**
		 * How many products use each option set ( slots and linked modifiers ).
		 *
		 * @param int[] $ids Option sets.
		 * @return array option_id => products.
		 */
		private static function set_uses( $ids ) {
			global $wpdb;
			$ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
			$out = array_fill_keys( $ids, 0 );
			if ( ! $ids ) {
				return $out;
			}
			$in = implode( ',', $ids );
			for ( $slot = 1; $slot <= 5; $slot++ ) {
				foreach ( (array) $wpdb->get_results( "SELECT option_id_{$slot} AS id, COUNT(*) AS n FROM ec_product WHERE option_id_{$slot} IN ( $in ) GROUP BY option_id_{$slot}" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $slot is 1-5, $in a list of integers.
					$out[ (int) $row->id ] += (int) $row->n;
				}
			}
			foreach ( (array) $wpdb->get_results( "SELECT option_id AS id, COUNT( DISTINCT product_id ) AS n FROM ec_option_to_product WHERE option_id IN ( $in ) GROUP BY option_id" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is a list of integers.
				$out[ (int) $row->id ] += (int) $row->n;
			}
			return $out;
		}

		/**
		 * The store's saved option sets.
		 *
		 * @param array $in search, kind.
		 * @return array
		 */
		public static function option_sets( $in ) {
			global $wpdb;
			$kind   = isset( $in['kind'] ) ? sanitize_key( (string) $in['kind'] ) : 'all';
			$search = isset( $in['search'] ) ? trim( sanitize_text_field( (string) $in['search'] ) ) : '';
			if ( '' === $search ) {
				$sets = wp_easycart_admin_product_builder::saved_sets();
			} else {
				$versions = wp_easycart_admin_product_builder::find_sets( 'versions', $search );
				$mods     = wp_easycart_admin_product_builder::find_sets( 'modifiers', $search );
				$sets     = array(
					'versions'  => $versions['versions'],
					'modifiers' => $mods['modifiers'],
				);
			}
			$all  = array_map( 'intval', array_merge( wp_list_pluck( $sets['versions'], 'id' ), wp_list_pluck( $sets['modifiers'], 'id' ) ) );
			$uses = self::set_uses( $all );
			$rows = array();
			if ( $all ) {
				foreach ( (array) $wpdb->get_results( 'SELECT * FROM ec_option WHERE option_id IN ( ' . implode( ',', $all ) . ' )' ) as $one ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
					$rows[ (int) $one->option_id ] = $one;
				}
			}
			$names = function ( &$out, $id ) use ( $rows ) {
				if ( ! isset( $rows[ $id ] ) ) {
					return;
				}
				$out['label'] = self::text( $rows[ $id ]->option_label );
				if ( class_exists( 'wp_easycart_option_names' ) ) {
					$out['cart_name'] = self::text( wp_easycart_option_names::raw( $rows[ $id ] ) );
				}
				$hint = self::prompt_hint( $rows[ $id ] );
				if ( '' !== $hint ) {
					$out['prompt_hint'] = $hint;
				}
			};
			$var = array();
			$mod = array();
			if ( 'modifier' !== $kind ) {
				foreach ( $sets['versions'] as $set ) {
					$one = array(
						'id'       => (int) $set['id'],
						'name'     => self::text( $set['name'] ),
						'style'    => $set['style'],
						'choices'  => array_map( array( __CLASS__, 'text' ), wp_list_pluck( $set['vals'], 'n' ) ),
						'products' => isset( $uses[ (int) $set['id'] ] ) ? $uses[ (int) $set['id'] ] : 0,
					);
					$names( $one, (int) $set['id'] );
					$var[] = $one;
				}
			}
			if ( 'variation' !== $kind ) {
				foreach ( $sets['modifiers'] as $set ) {
					$choices = array();
					foreach ( $set['items'] as $item ) {
						$choices[] = self::choice_words( self::text( $item['n'] ), $item['p'], $item['o'] );
					}
					$one = array(
						'id'       => (int) $set['id'],
						'name'     => self::text( $set['name'] ),
						'kind'     => self::text( $set['kind'] ),
						'label'    => self::text( $set['label'] ),
						'required' => ! empty( $set['req'] ),
						'choices'  => $choices,
						'products' => isset( $uses[ (int) $set['id'] ] ) ? $uses[ (int) $set['id'] ] : 0,
					);
					$names( $one, (int) $set['id'] );
					$mod[] = $one;
				}
			}
			$plan = wp_easycart_admin_product_builder::plan();
			return wp_easycart_abilities::answer(
				/* translators: 1: variation sets, 2: modifiers */
				sprintf( __( '%1$d saved variation sets and %2$d saved modifiers.', 'wp-easycart' ), count( $var ), count( $mod ) ) . ( empty( $plan['pro'] ) ? ' ' . __( 'Modifiers need the Pro plan.', 'wp-easycart' ) : '' ),
				array(
					'variation_sets' => $var,
					'modifiers'      => $mod,
					'modifiers_need' => empty( $plan['pro'] ) ? self::text( $plan['plan'] ) : '',
				),
				array( __( 'Option sets', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-products&subpage=option' ) )
			);
		}

		/* ---- A product's setup ---- */

		/**
		 * An option set's choices, in order.
		 *
		 * @param int $option_id Option set.
		 * @return array list of objects ( optionitem_id, optionitem_name, optionitem_price, optionitem_price_onetime, optionitem_weight,
		 *               optionitem_model_number, optionitem_icon ).
		 */
		private static function items( $option_id ) {
			global $wpdb;
			return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT optionitem_id, optionitem_name, optionitem_price, optionitem_price_onetime, optionitem_weight, optionitem_model_number, optionitem_icon FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order ASC, optionitem_id ASC', (int) $option_id ) );
		}

		/**
		 * The product's option sets in slot order.
		 *
		 * @param object $row ec_product row.
		 * @return array list of array( slot, option_id, name, label, style, shared, items ( objects ) ).
		 */
		private static function slots( $row ) {
			global $wpdb;
			$out = array();
			for ( $slot = 1; $slot <= 5; $slot++ ) {
				$option_id = (int) $row->{'option_id_' . $slot};
				if ( $option_id <= 0 ) {
					continue;
				}
				$option = $wpdb->get_row( $wpdb->prepare( 'SELECT option_id, option_name, option_label, option_type, owner_product_id FROM ec_option WHERE option_id = %d', $option_id ) );
				if ( ! $option ) {
					continue;
				}
				$out[] = array(
					'slot'      => $slot,
					'option_id' => $option_id,
					'name'      => self::text( $option->option_name ),
					'label'     => wp_unslash( (string) $option->option_label ),
					'style'     => 'basic-swatch' === (string) $option->option_type ? 'swatches' : 'dropdown',
					'shared'    => (int) $option->owner_product_id !== (int) $row->product_id,
					'items'     => self::items( $option_id ),
				);
			}
			return $out;
		}

		/**
		 * The modifiers, add-ons and inputs on a product.
		 *
		 * @param object $row ec_product row.
		 * @return array list of objects ( option_id, option_name, option_label, option_type, option_required, owner_product_id ).
		 */
		private static function linked( $row ) {
			global $wpdb;
			return (array) $wpdb->get_results( $wpdb->prepare( "SELECT o.option_id, o.option_name, o.option_label, o.option_type, o.option_required, o.option_meta, o.owner_product_id FROM ec_option_to_product otp INNER JOIN ec_option o ON o.option_id = otp.option_id WHERE otp.product_id = %d AND o.option_type NOT IN ( 'basic-combo', 'basic-swatch' ) ORDER BY otp.option_order ASC, otp.option_to_product_id ASC", (int) $row->product_id ) );
		}

		/**
		 * A product's option sets in words.
		 *
		 * @param array $sets list of array( name, choices => list of array( name, price ) ).
		 * @return string
		 */
		private static function sets_words( $sets ) {
			if ( ! $sets ) {
				return __( 'None', 'wp-easycart' );
			}
			$out = array();
			foreach ( $sets as $set ) {
				$choices = array();
				foreach ( $set['choices'] as $choice ) {
					$choices[] = self::choice_words( $choice['name'], $choice['price'] );
				}
				$out[] = $set['name'] . ': ' . implode( ', ', $choices );
			}
			return implode( ' · ', $out );
		}

		/**
		 * The product's option sets as sets_words() reads them.
		 *
		 * @param array $slots slots().
		 * @return array
		 */
		private static function slot_words( $slots ) {
			$out = array();
			foreach ( $slots as $slot ) {
				$choices = array();
				foreach ( $slot['items'] as $item ) {
					$choices[] = array(
						'name'  => self::text( $item->optionitem_name ),
						'price' => (float) $item->optionitem_price,
					);
				}
				$out[] = array(
					'name'    => $slot['name'] . ( $slot['shared'] ? ' ' . __( '( saved set )', 'wp-easycart' ) : '' ),
					'choices' => $choices,
				);
			}
			return $out;
		}

		/**
		 * How the product counts stock.
		 *
		 * @param object $row ec_product row.
		 * @return string none | total | variation
		 */
		private static function stock_mode( $row ) {
			if ( ! empty( $row->use_optionitem_quantity_tracking ) ) {
				return 'variation';
			}
			return ! empty( $row->show_stock_quantity ) ? 'total' : 'none';
		}

		/**
		 * The product's variations now, keyed by their choices' names ( compared as key() does, in the option sets' order ).
		 *
		 * @param int   $product_id Product.
		 * @param array $slots      slots().
		 * @return array "choice|choice" => ec_optionitemquantity row.
		 */
		private static function variations_by_choices( $product_id, $slots ) {
			global $wpdb;
			$names = array();
			foreach ( $slots as $slot ) {
				foreach ( $slot['items'] as $item ) {
					$names[ (int) $item->optionitem_id ] = self::key( self::text( $item->optionitem_name ) );
				}
			}
			$out = array();
			if ( ! $names ) {
				return $out;
			}
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitemquantity WHERE product_id = %d', (int) $product_id ) ) as $v ) {
				$keys = array();
				for ( $slot = 1; $slot <= 5; $slot++ ) {
					$id = (int) $v->{'optionitem_id_' . $slot};
					if ( $id > 0 ) {
						$keys[] = isset( $names[ $id ] ) ? $names[ $id ] : '#' . $id;
					}
				}
				$out[ implode( '|', $keys ) ] = $v;
			}
			return $out;
		}

		/**
		 * A variation's details now, in words, for the fields a change gives ( the preview's before ).
		 *
		 * @param array $current variations_by_choices().
		 * @param array $names   The choices naming it.
		 * @param array $entry   The change ( sku, price, weight, q, on ).
		 * @return string
		 */
		private static function variation_now( $current, $names, $entry ) {
			$key = implode( '|', array_map( array( __CLASS__, 'key' ), $names ) );
			if ( ! isset( $current[ $key ] ) ) {
				return __( 'new', 'wp-easycart' );
			}
			$v    = $current[ $key ];
			$what = array();
			if ( isset( $entry['sku'] ) ) {
				/* translators: %s: SKU */
				$what[] = '' !== (string) $v->sku ? sprintf( __( 'SKU %s', 'wp-easycart' ), (string) $v->sku ) : __( 'the product’s SKU', 'wp-easycart' );
			}
			if ( isset( $entry['price'] ) ) {
				/* translators: %s: price */
				$what[] = (float) $v->price >= 0 ? sprintf( __( 'price %s', 'wp-easycart' ), wp_easycart_abilities::money( (float) $v->price ) ) : __( 'the product’s price', 'wp-easycart' );
			}
			if ( isset( $entry['weight'] ) ) {
				/* translators: %s: weight */
				$what[] = ( null !== $v->weight && (float) $v->weight > 0 ) ? sprintf( __( 'weight %s', 'wp-easycart' ), (string) (float) $v->weight ) : __( 'the product’s weight', 'wp-easycart' );
			}
			if ( isset( $entry['q'] ) ) {
				/* translators: %s: units */
				$what[] = sprintf( __( 'stock %s', 'wp-easycart' ), (int) $v->quantity );
			}
			if ( isset( $entry['on'] ) ) {
				$what[] = ! empty( $v->is_enabled ) ? __( 'on sale', 'wp-easycart' ) : __( 'switched off', 'wp-easycart' );
			}
			return implode( ', ', $what );
		}

		/**
		 * What one of the product costs, as the cart prices it: each variation on sale ( its own price, else the product's price and
		 * what its choices add ), then what modifiers can add ( a required one at least its cheapest choice; a dropdown, swatches or
		 * choices at most its dearest, checkboxes all of them, charged once or each ). Number boxes, sizes and grids are left out.
		 *
		 * @param int $product_id Product.
		 * @return array|null low, high ( variations ), low_with_modifiers, high_with_modifiers, words.
		 */
		public static function price_range( $product_id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', (int) $product_id ) );
			if ( ! $row ) {
				return null;
			}
			$base   = (float) $row->price;
			$prices = array();
			$slots  = self::slots( $row );
			if ( $slots ) {
				$adds = array();
				foreach ( $slots as $slot ) {
					foreach ( $slot['items'] as $item ) {
						$adds[ (int) $item->optionitem_id ] = (float) $item->optionitem_price;
					}
				}
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitemquantity WHERE product_id = %d AND is_enabled = 1', (int) $product_id ) ) as $v ) {
					if ( (float) $v->price >= 0 ) {
						$prices[] = (float) $v->price; /* a variation's own price replaces the product's and what its choices add */
						continue;
					}
					$price = $base;
					for ( $slot = 1; $slot <= 5; $slot++ ) {
						$id     = (int) $v->{'optionitem_id_' . $slot};
						$price += isset( $adds[ $id ] ) ? $adds[ $id ] : 0;
					}
					$prices[] = $price;
				}
				if ( ! $prices ) {
					/* No variation rows yet: the cheapest and the dearest choice of each set. */
					$low  = $base;
					$high = $base;
					foreach ( $slots as $slot ) {
						$each  = array_map(
							function ( $item ) {
								return (float) $item->optionitem_price;
							},
							$slot['items']
						);
						$low  += $each ? min( $each ) : 0;
						$high += $each ? max( $each ) : 0;
					}
					$prices = array( $low, $high );
				}
			}
			if ( ! $prices ) {
				$prices = array( $base );
			}
			$mod_low  = 0.0;
			$mod_high = 0.0;
			foreach ( self::linked( $row ) as $option ) {
				$type = (string) $option->option_type;
				if ( in_array( $type, array( 'number', 'grid', 'dimensions1', 'dimensions2' ), true ) ) {
					continue;
				}
				$each = array();
				foreach ( self::items( $option->option_id ) as $item ) {
					$each[] = (float) $item->optionitem_price + (float) $item->optionitem_price_onetime;
				}
				if ( ! $each ) {
					continue;
				}
				if ( 'checkbox' === $type ) {
					foreach ( $each as $add ) {
						$mod_high += max( 0, $add );
					}
					continue;
				}
				$mod_high += max( 0, max( $each ) );
				if ( ! empty( $option->option_required ) ) {
					$mod_low += max( 0, min( $each ) );
				}
			}
			$out   = array(
				'low'                 => round( min( $prices ), 2 ),
				'high'                => round( max( $prices ), 2 ),
				'low_with_modifiers'  => round( min( $prices ) + $mod_low, 2 ),
				'high_with_modifiers' => round( max( $prices ) + $mod_high, 2 ),
			);
			$range = function ( $low, $high ) {
				return $high > $low ? wp_easycart_abilities::money( $low ) . ' – ' . wp_easycart_abilities::money( $high ) : wp_easycart_abilities::money( $low );
			};
			$words = $range( $out['low'], $out['high'] );
			if ( $out['high_with_modifiers'] > $out['high'] || $out['low_with_modifiers'] > $out['low'] ) {
				/* translators: %s: the price range with modifiers */
				$words .= ' ' . sprintf( __( '( %s with modifiers )', 'wp-easycart' ), $range( $out['low_with_modifiers'], $out['high_with_modifiers'] ) );
			}
			$out['words'] = $words;
			return $out;
		}

		/**
		 * What kind of product it is: the product type ( the product editor's ), the kind it was made as, and how it reaches the
		 * customer, so an assistant keeps changes to what the product can use.
		 *
		 * @param object $row ec_product row.
		 * @return array type, type_name, made_as, ships, picked_up, download, subscription, gift_card, words.
		 */
		public static function kind_facts( $row ) {
			if ( ! class_exists( 'wp_easycart_admin_product_types' ) && defined( 'EC_PLUGIN_DIRECTORY' ) && file_exists( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_product_types.php' ) ) {
				include_once EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_product_types.php';
			}
			$type  = class_exists( 'wp_easycart_admin_product_types' ) ? wp_easycart_admin_product_types::key_for( $row ) : ( empty( $row->is_shippable ) ? 'service' : 'physical' );
			$types = class_exists( 'wp_easycart_admin_product_types' ) ? wp_easycart_admin_product_types::types() : array();
			$name  = isset( $types[ $type ]['label'] ) ? (string) $types[ $type ]['label'] : ( 'custom' === $type && class_exists( 'wp_easycart_admin_product_types' ) ? wp_easycart_admin_product_types::custom_label() : $type );
			$made  = self::text( wp_easycart_admin_product_builder::kind_label( $row ) );
			$out   = array(
				'type'         => $type,
				'type_name'    => self::text( $name ),
				'made_as'      => $made,
				'ships'        => ! empty( $row->is_shippable ),
				'picked_up'    => ! empty( $row->is_preorder_type ) || ! empty( $row->is_restaurant_type ),
				'download'     => ! empty( $row->is_download ),
				'subscription' => ! empty( $row->is_subscription_item ),
				'gift_card'    => ! empty( $row->is_giftcard ),
			);
			$how   = self::not_shipped_words( $row );
			/* translators: 1: what it was made as or its type, 2: how it reaches the customer */
			$out['words'] = '' !== $how ? sprintf( __( '%1$s that %2$s', 'wp-easycart' ), '' !== $made ? $made : $out['type_name'], $how ) : ( '' !== $made ? $made : $out['type_name'] );
			return $out;
		}

		/**
		 * One product's setup.
		 *
		 * @param array $in product_id or find_sku.
		 * @return array|WP_Error
		 */
		public static function get_setup( $in ) {
			global $wpdb;
			$row = self::find_product( $in );
			if ( is_wp_error( $row ) ) {
				return $row;
			}
			$product_id = (int) $row->product_id;
			$slots      = self::slots( $row );
			$names      = array();
			$options    = array();
			$uses       = self::set_uses( wp_list_pluck( $slots, 'option_id' ) );
			foreach ( $slots as $slot ) {
				$choices = array();
				foreach ( $slot['items'] as $item ) {
					$names[ (int) $item->optionitem_id ] = self::text( $item->optionitem_name );
					$choice                              = array(
						'name' => self::text( $item->optionitem_name ),
						'adds' => (float) $item->optionitem_price,
					);
					if ( (float) $item->optionitem_weight > 0 ) {
						$choice['weight_adds'] = (float) $item->optionitem_weight;
					}
					if ( '' !== (string) $item->optionitem_model_number ) {
						$choice['sku_ending'] = (string) $item->optionitem_model_number;
					}
					if ( '' !== (string) $item->optionitem_icon ) {
						$choice['swatch'] = (string) $item->optionitem_icon;
					}
					$choices[] = $choice;
				}
				$set = array(
					'id'      => (int) $slot['option_id'],
					'name'    => $slot['name'],
					'label'   => self::text( $slot['label'] ),
					'style'   => $slot['style'],
					'own'     => ! $slot['shared'],
					'choices' => $choices,
				);
				$hint = self::prompt_hint(
					(object) array(
						'option_id'    => (int) $slot['option_id'],
						'option_type'  => 'swatches' === $slot['style'] ? 'basic-swatch' : 'basic-combo',
						'option_name'  => $slot['name'],
						'option_label' => $slot['label'],
					)
				);
				if ( '' !== $hint ) {
					$set['prompt_hint'] = $hint;
				}
				if ( $slot['shared'] ) {
					$set['set']      = $slot['option_id'];
					$set['products'] = isset( $uses[ $slot['option_id'] ] ) ? $uses[ $slot['option_id'] ] : 0;
				}
				$options[] = $set;
			}
			$mode       = self::stock_mode( $row );
			$variations = array();
			$count      = 0;
			$off        = 0;
			if ( $slots ) {
				$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_optionitemquantity WHERE product_id = %d', $product_id ) );
				$off   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_optionitemquantity WHERE product_id = %d AND is_enabled = 0', $product_id ) );
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitemquantity WHERE product_id = %d ORDER BY optionitemquantity_id ASC LIMIT %d', $product_id, self::MAX_VARIATIONS ) ) as $v ) {
					$choices = array();
					for ( $slot = 1; $slot <= 5; $slot++ ) {
						$item_id = (int) $v->{'optionitem_id_' . $slot};
						if ( $item_id > 0 ) {
							$choices[] = isset( $names[ $item_id ] ) ? $names[ $item_id ] : '#' . $item_id;
						}
					}
					$out = array(
						'choices' => $choices,
						'sku'     => (string) $v->sku,
						'price'   => (float) $v->price >= 0 ? (float) $v->price : null,
						'weight'  => ( null !== $v->weight && (float) $v->weight > 0 ) ? (float) $v->weight : null,
						'active'  => ! empty( $v->is_enabled ),
					);
					if ( 'variation' === $mode ) {
						$out['stock'] = (int) $v->quantity;
					}
					$variations[] = $out;
				}
			}
			$addons = array();
			foreach ( self::linked( $row ) as $option ) {
				$typed = in_array( (string) $option->option_type, array( 'text', 'textarea', 'number', 'date', 'file', 'dimensions1', 'dimensions2' ), true );
				$addon = array(
					'id'       => (int) $option->option_id,
					'name'     => self::text( $option->option_name ),
					'label'    => self::text( $option->option_label ),
					'is'       => $typed ? 'question' : 'modifier',
					'type'     => (string) $option->option_type,
					'required' => ! empty( $option->option_required ),
					'own'      => (int) $option->owner_product_id === $product_id,
				);
				if ( ! $typed && class_exists( 'wp_easycart_option_names' ) ) {
					$addon['cart_name'] = self::text( wp_easycart_option_names::raw( (int) $option->option_id ) );
				}
				$hint = self::prompt_hint( $option );
				if ( '' !== $hint ) {
					$addon['prompt_hint'] = $hint;
				}
				$meta = $typed ? maybe_unserialize( (string) $option->option_meta ) : null;
				if ( is_array( $meta ) && ! empty( $meta['max_length'] ) ) {
					$addon['max_length'] = (int) $meta['max_length']; /* the most characters a text answer takes */
				}
				$choice = array();
				foreach ( $typed ? array() : self::items( $option->option_id ) as $item ) {
					$choice[] = self::choice_words( self::text( $item->optionitem_name ), $item->optionitem_price, $item->optionitem_price_onetime );
				}
				if ( $choice ) {
					$addon['choices'] = $choice;
				}
				$addons[] = $addon;
			}
			$categories = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT c.category_id, c.category_name FROM ec_categoryitem ci INNER JOIN ec_category c ON c.category_id = ci.category_id WHERE ci.product_id = %d ORDER BY c.category_name ASC', $product_id ) ) as $cat ) {
				$categories[] = array(
					'id'   => (int) $cat->category_id,
					'name' => self::text( $cat->category_name ),
				);
			}
			$brand  = (int) $row->manufacturer_id ? $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ec_manufacturer WHERE manufacturer_id = %d', (int) $row->manufacturer_id ) ) : null;
			$photos = array();
			foreach ( array_filter( explode( ',', (string) $row->product_images ) ) as $token ) {
				$token    = trim( $token );
				$photos[] = is_numeric( $token ) ? array(
					'id'  => (int) $token,
					'url' => (string) wp_get_attachment_url( (int) $token ),
				) : array( 'entry' => $token );
			}
			if ( ! $photos ) {
				for ( $i = 1; $i <= 5; $i++ ) {
					if ( '' !== (string) $row->{'image' . $i} ) {
						$photos[] = array( 'url' => (string) $row->{'image' . $i} );
					}
				}
			}
			$by_choice = array();
			if ( ! empty( $row->use_optionitem_images ) ) {
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT optionitem_id, product_images FROM ec_optionitemimage WHERE product_id = %d', $product_id ) ) as $image ) {
					$by_choice[] = array(
						'choice' => isset( $names[ (int) $image->optionitem_id ] ) ? $names[ (int) $image->optionitem_id ] : '#' . (int) $image->optionitem_id,
						'images' => array_values( array_filter( array_map( 'intval', explode( ',', (string) $image->product_images ) ) ) ),
					);
				}
			}
			$locked = class_exists( 'wp_easycart_product_lock' ) ? wp_easycart_product_lock::locked_fields( $row ) : array();
			$by     = $locked ? wp_easycart_product_lock::managed_by( $row ) : '';
			$plan   = wp_easycart_admin_product_builder::plan();
			$limit  = wp_easycart_admin_product_builder::image_limit();
			$data   = array(
				'product_id'     => $product_id,
				'title'          => self::text( $row->title ),
				'sku'            => (string) $row->model_number,
				'price'          => (float) $row->price,
				'price_range'    => self::price_range( $product_id ),
				'active'         => ! empty( $row->activate_in_store ),
				'kind'           => self::kind_facts( $row ),
				'options'        => $options,
				'variations'     => $variations,
				'variations_all' => $count,
				'variations_off' => $off,
				'stock_tracking' => $mode,
				'quantity'       => 'total' === $mode ? (int) $row->stock_quantity : null,
				'backorders'     => ! empty( $row->allow_backorders ),
				'modifiers'      => $addons,
				'categories'     => $categories,
				'brand'          => null !== $brand ? array(
					'id'   => (int) $row->manufacturer_id,
					'name' => self::text( $brand ),
				) : null,
				'photos'         => $photos,
				'option_photos'  => $by_choice,
				'locked'         => array_values( array_intersect( (array) $locked, array( 'options', 'variants', 'stock', 'images', 'categories' ) ) ),
				'managed_by'     => is_string( $by ) && '' !== $by ? self::text( wp_easycart_product_lock::label( $by ) ) : '',
				'plan'           => array(
					'pro'         => ! empty( $plan['pro'] ),
					'option_sets' => (int) $plan['limit'],
					'photos'      => $limit ? $limit : 'no limit',
				),
			);
			$summary = sprintf(
				/* translators: 1: product, 2: what kind of product, 3: option sets, 4: variations, 5: modifiers and questions */
				__( '%1$s ( %2$s ): %3$d option sets, %4$d variations, %5$d modifiers and questions for customers.', 'wp-easycart' ),
				$data['title'],
				$data['kind']['words'],
				count( $options ),
				$count,
				count( $addons )
			);
			if ( $off ) {
				/* translators: %d: variations switched off */
				$summary .= ' ' . sprintf( _n( '%d variation is switched off.', '%d variations are switched off.', $off, 'wp-easycart' ), $off );
			}
			return wp_easycart_abilities::answer(
				$summary,
				$data,
				array( __( 'Open the product', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-products&subpage=products&product_id=' . $product_id . '&ec_admin_form_action=edit' ) )
			);
		}

		/* ---- Setup changes ---- */

		/**
		 * Work out a setup change: what each part does, in words, and what is refused.
		 *
		 * @param array $in See the definition.
		 * @return array|WP_Error row, steps, shown, refused, fingerprint.
		 */
		private static function setup_plan( $in ) {
			global $wpdb;
			$row = self::find_product( $in );
			if ( is_wp_error( $row ) ) {
				return $row;
			}
			$product_id = (int) $row->product_id;
			$locked     = class_exists( 'wp_easycart_product_lock' ) ? (array) wp_easycart_product_lock::locked_fields( $row ) : array();
			$plan       = wp_easycart_admin_product_builder::plan();
			$text       = wp_easycart_admin_product_builder::text();
			$pro        = ! empty( $plan['pro'] );
			$steps      = array();
			$shown      = array();
			$refused    = array();
			$needs      = array();
			$is_locked  = function ( $field, $part ) use ( $locked, $row, &$refused ) {
				if ( in_array( $field, $locked, true ) ) {
					$refused[] = array(
						'part' => $part,
						'why'  => wp_strip_all_tags( wp_easycart_product_lock::message( $row ) ),
					);
					return true;
				}
				return false;
			};
			$refuse     = function ( $part, $why ) use ( &$refused ) {
				$refused[] = array(
					'part' => $part,
					'why'  => $why,
				);
			};
			$warnings   = array();
			/* A part with anything refused changes nothing: a mistyped id never takes photos, categories or option sets away. */
			$clean      = function ( $mark ) use ( &$refused ) {
				return count( $refused ) === $mark;
			};
			$slots      = self::slots( $row );
			$target     = $slots; /* the slots variations and photos per choice are checked against */
			$var_now    = $slots ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_optionitemquantity WHERE product_id = %d', $product_id ) ) : 0;
			$var_after  = null;
			$not_ships  = self::not_shipped_words( $row );

			/* Option sets: the whole list, or only what choices add. */
			if ( isset( $in['options'] ) && isset( $in['prices'] ) ) {
				$refuse( 'prices', __( 'Give options or prices, not both: with options, put each choice’s price in that option set’s prices; prices on its own changes only what choices add.', 'wp-easycart' ) );
			} elseif ( isset( $in['options'] ) || isset( $in['prices'] ) ) {
				$part = isset( $in['options'] ) ? 'options' : 'prices';
				$mark = count( $refused );
				if ( ! $is_locked( 'options', $part ) ) {
					$own = array();
					foreach ( $slots as $slot ) {
						if ( ! $slot['shared'] ) {
							$own[ self::key( $slot['name'] ) ] = $slot;
						}
					}
					$list = array();
					if ( isset( $in['options'] ) ) {
						$list = array_values( (array) $in['options'] );
					} else {
						/* Only prices: the product's sets as they are, with the prices given. */
						$prices = (array) $in['prices'];
						$named  = array();
						foreach ( $slots as $slot ) {
							$key = self::key( $slot['name'] );
							foreach ( $prices as $set_name => $set_prices ) {
								if ( self::key( $set_name ) === $key ) {
									$named[ $key ] = (array) $set_prices;
								}
							}
							if ( $slot['shared'] ) {
								if ( isset( $named[ $key ] ) ) {
									/* translators: %s: option set name */
									$refuse( 'prices', sprintf( __( '%s is a saved option set other products share; changing what its choices add would change them too. Restate it in options with its name and choices to make it this product’s own, or change it in Products › Option sets.', 'wp-easycart' ), $slot['name'] ) );
								}
								$list[] = array( 'set' => $slot['option_id'] );
								continue;
							}
							$list[] = array(
								'name'    => $slot['name'],
								'choices' => array_map(
									function ( $item ) {
										return wp_easycart_abilities_setup::text( $item->optionitem_name );
									},
									$slot['items']
								),
								'prices'  => isset( $named[ $key ] ) ? $named[ $key ] : array(),
								'style'   => $slot['style'],
							);
						}
						foreach ( array_keys( $prices ) as $set_name ) {
							$found = false;
							foreach ( $slots as $slot ) {
								$found = $found || self::key( $slot['name'] ) === self::key( $set_name );
							}
							if ( ! $found ) {
								/* translators: %s: option set name */
								$refuse( 'prices', sprintf( __( 'This product has no option set named %s.', 'wp-easycart' ), (string) $set_name ) );
							}
						}
					}
					$sets   = array();
					$words  = array();
					$target = array();
					$combos = 1;
					$ok     = true;
					foreach ( $list as $at => $option ) {
						$option = (array) $option;
						if ( ! empty( $option['set'] ) ) {
							$shared = wp_easycart_product_writer::shared_variation_set( (int) $option['set'] );
							if ( ! $shared ) {
								/* translators: %d: option set id */
								$refuse( $part, sprintf( __( 'Option set %d is not one of the store’s saved variation sets ( list-option-sets ).', 'wp-easycart' ), (int) $option['set'] ) );
								$ok = false;
								continue;
							}
							if ( ! empty( $option['prices'] ) ) {
								$uses = self::set_uses( array( (int) $shared['shared'] ) );
								$refuse(
									$part,
									sprintf(
										/* translators: 1: option set name, 2: number of products */
										_n( '%1$s is a saved option set: what its choices add is shared by the %2$d product using it, so prices can’t be given with set. Change them in Products › Option sets, or give the set’s name and choices ( with prices ) instead of set to make it this product’s own.', '%1$s is a saved option set: what its choices add is shared by the %2$d products using it, so prices can’t be given with set. Change them in Products › Option sets, or give the set’s name and choices ( with prices ) instead of set to make it this product’s own.', max( 1, (int) $uses[ (int) $shared['shared'] ] ), 'wp-easycart' ),
										self::text( $shared['name'] ),
										max( 1, (int) $uses[ (int) $shared['shared'] ] )
									)
								);
								$ok = false;
								continue;
							}
							$items   = self::items( (int) $shared['shared'] );
							$sets[]  = array( 'option_id' => (int) $shared['shared'] );
							$combos *= max( 1, count( $items ) );
							$choices = array();
							foreach ( $items as $item ) {
								$choices[] = array(
									'name'  => self::text( $item->optionitem_name ),
									'price' => (float) $item->optionitem_price,
								);
							}
							$words[]  = array(
								'name'    => self::text( $shared['name'] ) . ' ' . __( '( saved set )', 'wp-easycart' ),
								'choices' => $choices,
							);
							$target[] = array(
								'name'  => self::text( $shared['name'] ),
								'names' => wp_list_pluck( $choices, 'name' ),
							);
							continue;
						}
						$name    = isset( $option['name'] ) ? trim( sanitize_text_field( (string) $option['name'] ) ) : '';
						$choices = self::unique_choices( isset( $option['choices'] ) ? (array) $option['choices'] : array(), $name, $warnings );
						if ( '' === $name || ! $choices ) {
							/* translators: %d: position in the list */
							$refuse( $part, sprintf( __( 'Option set %d needs a name and at least one choice, or a saved set id.', 'wp-easycart' ), $at + 1 ) );
							$ok = false;
							continue;
						}
						$prices = self::choice_prices( $name, $choices, isset( $option['prices'] ) ? (array) $option['prices'] : array() );
						if ( is_wp_error( $prices ) ) {
							$refuse( $part, $prices->get_error_message() );
							$ok = false;
							continue;
						}

						// What the product's own set of that name has now: each choice that stays keeps its weight, SKU ending and
						// swatch, and what it adds unless a price is given.
						$kept  = array();
						$label = $name;
						if ( isset( $own[ self::key( $name ) ] ) ) {
							$label = '' !== trim( $own[ self::key( $name ) ]['label'] ) ? $own[ self::key( $name ) ]['label'] : $name;
							foreach ( $own[ self::key( $name ) ]['items'] as $item ) {
								$kept[ self::key( self::text( $item->optionitem_name ) ) ] = $item;
							}
						}
						$items  = array();
						$listed = array();
						foreach ( $choices as $choice ) {
							$was = isset( $kept[ self::key( $choice ) ] ) ? $kept[ self::key( $choice ) ] : null;
							if ( isset( $prices[ $choice ] ) ) {
								$add = $prices[ $choice ];
							} else {
								$add = $was ? (float) $was->optionitem_price : 0;
							}
							$items[]  = array(
								'key'          => $was ? self::text( $was->optionitem_name ) : $choice,
								'name'         => $was ? wp_unslash( (string) $was->optionitem_name ) : $choice,
								'price'        => round( (float) $add, 2 ),
								'weight'       => $was ? (float) $was->optionitem_weight : 0,
								'model_number' => $was ? (string) $was->optionitem_model_number : '',
							);
							$listed[] = array(
								'name'  => $choice,
								'price' => round( (float) $add, 2 ),
							);
						}
						$style    = isset( $option['style'] ) ? ( 'swatches' === $option['style'] ? 'swatches' : 'dropdown' ) : ( isset( $own[ self::key( $name ) ] ) ? $own[ self::key( $name ) ]['style'] : 'dropdown' );
						$sets[]   = array(
							'name'  => $name,
							'label' => $label,
							'type'  => 'swatches' === $style ? 'basic-swatch' : 'basic-combo',
							'items' => $items,
						);
						$combos  *= count( $items );
						$words[]  = array(
							'name'    => $name,
							'choices' => $listed,
						);
						$target[] = array(
							'name'  => $name,
							'names' => $choices,
						);
					}
					if ( count( $sets ) > 5 ) {
						$refuse( $part, __( 'A product can have at most 5 option sets.', 'wp-easycart' ) );
						$ok = false;
					} elseif ( count( $sets ) > (int) $plan['limit'] ) {
						$needs[] = $text['opt_third'];
					}
					if ( class_exists( 'wp_easycart_variants' ) && $sets && $combos > wp_easycart_variants::limit() ) {
						/* translators: 1: variations, 2: the limit */
						$refuse( $part, sprintf( __( 'These option sets would make %1$s variations, more than the %2$s this store allows.', 'wp-easycart' ), $combos, wp_easycart_variants::limit() ) );
						$ok = false;
					}
					$before = self::sets_words( self::slot_words( $slots ) );
					$after  = self::sets_words( $words );
					$ok     = $ok && $clean( $mark );
					if ( $ok && $before !== $after ) {
						$steps['options'] = $sets;
						$shown[]          = array(
							'part' => __( 'Option sets', 'wp-easycart' ),
							'from' => $before,
							'to'   => $after,
						);
						$var_after = $sets ? $combos : 0;
						if ( ! $sets && $slots ) {
							/* translators: %d: variations */
							$warnings[] = sprintf( _n( 'Every option set comes off this product, with its %d variation and its SKU, price and stock.', 'Every option set comes off this product, with its %d variations and their SKUs, prices and stock.', $var_now, 'wp-easycart' ), $var_now );
						}
					} elseif ( ! $ok ) {
						$target = array();
						foreach ( $slots as $slot ) {
							$target[] = array(
								'name'  => $slot['name'],
								'names' => array_map(
									function ( $item ) {
										return wp_easycart_abilities_setup::text( $item->optionitem_name );
									},
									$slot['items']
								),
							);
						}
					}
				}
			}
			if ( $target === $slots ) {
				$target = array();
				foreach ( $slots as $slot ) {
					$target[] = array(
						'name'  => $slot['name'],
						'names' => array_map(
							function ( $item ) {
								return wp_easycart_abilities_setup::text( $item->optionitem_name );
							},
							$slot['items']
						),
					);
				}
			}

			if ( null !== $var_after && $var_after > self::MANY_VARIATIONS ) {
				/* translators: %d: variations */
				$warnings[] = sprintf( __( 'These option sets make %d variations. Shoppers pick from long lists, and the product editor’s variation table gets slow: choices that need no SKU, stock or price of their own work better as a modifier.', 'wp-easycart' ), $var_after );
			}

			/* Stock tracking. */
			$mode = self::stock_mode( $row );
			$part = isset( $in['stock_tracking'] ) ? 'stock_tracking' : 'quantity';
			if ( ( isset( $in['stock_tracking'] ) || isset( $in['quantity'] ) ) && ! $is_locked( 'stock', $part ) ) {
				$want = isset( $in['stock_tracking'] ) ? ( in_array( $in['stock_tracking'], array( 'none', 'total', 'variation' ), true ) ? (string) $in['stock_tracking'] : '' ) : $mode;
				$qty  = isset( $in['quantity'] ) ? max( 0, (int) $in['quantity'] ) : null;
				if ( 'total' === $want && 'total' !== $mode && null === $qty ) {
					/* Counting starts from the stock the product holds now, which is often none: say so rather than show it sold out. */
					$qty = (int) $row->stock_quantity > 0 ? (int) $row->stock_quantity : null;
				}
				if ( '' === $want ) {
					$refuse( 'stock_tracking', __( 'Stock tracking is none, total or variation.', 'wp-easycart' ) );
				} elseif ( 'variation' === $want && ! $target ) {
					$refuse( 'stock_tracking', __( 'Counting stock per variation needs option sets.', 'wp-easycart' ) );
				} elseif ( 'total' === $want && null === $qty ) {
					$refuse( $part, __( 'Give quantity too: counting stock with nothing in stock shows the product sold out.', 'wp-easycart' ) );
				} elseif ( ! isset( $in['stock_tracking'] ) && 'none' === $mode ) {
					$refuse( 'quantity', __( 'This product doesn’t count its stock: give stock_tracking total with the quantity to start counting it.', 'wp-easycart' ) );
				} elseif ( ! isset( $in['stock_tracking'] ) && 'variation' === $mode ) {
					$refuse( 'quantity', __( 'This product counts stock for each variation: give each variation’s stock in variations.', 'wp-easycart' ) );
				} elseif ( null !== $qty && 'total' !== $want ) {
					$refuse( 'quantity', __( 'quantity goes with stock_tracking total; for a count per variation, give each variation’s stock in variations.', 'wp-easycart' ) );
				} elseif ( $want !== $mode || ( 'total' === $want && null !== $qty && (int) $row->stock_quantity !== $qty ) ) {
					if ( 'total' === $want && 0 === $qty ) {
						$warnings[] = __( 'Stock is set to 0, so shoppers see the product sold out.', 'wp-easycart' );
					}
					if ( 'variation' === $want ) {
						$needs[] = $text['vt_lock'];
					}
					$steps['stock'] = array(
						'mode'     => $want,
						'quantity' => $qty,
					);
					$names          = array(
						'none'      => __( 'Not counted', 'wp-easycart' ),
						'total'     => __( 'One count for the product', 'wp-easycart' ),
						'variation' => __( 'A count for each variation', 'wp-easycart' ),
					);
					$shown[]        = array(
						'part' => __( 'Stock', 'wp-easycart' ),
						'from' => $names[ $mode ] . ( 'total' === $mode ? ' ( ' . (int) $row->stock_quantity . ' )' : '' ),
						'to'   => $names[ $want ] . ( 'total' === $want && null !== $qty ? ' ( ' . $qty . ' )' : '' ),
					);
					$mode           = $want;
				}
			}

			/* Variations' own details. */
			if ( isset( $in['variations'] ) && ! $is_locked( 'variants', 'variations' ) ) {
				$mark     = count( $refused );
				$rows     = self::variation_rows( $in['variations'] );
				$good     = array();
				$lines    = array();
				$now_rows = array();
				$current  = self::variations_by_choices( $product_id, $slots );
				foreach ( $rows as $at => $entry ) {
					$names = $entry['v'];
					$ok    = count( $names ) === count( $target ) && $target;
					foreach ( $ok ? $names : array() as $slot => $choice ) {
						if ( ! in_array( self::key( $choice ), array_map( array( __CLASS__, 'key' ), $target[ $slot ]['names'] ), true ) ) {
							$ok = false;
						}
					}
					if ( ! $ok ) {
						/* translators: 1: position in the list, 2: option set names */
						$refuse( 'variations', sprintf( __( 'Variation %1$d needs one choice of each option set, in order: %2$s.', 'wp-easycart' ), $at + 1, implode( ', ', wp_list_pluck( $target, 'name' ) ) ) );
						continue;
					}
					foreach ( array( 'price', 'weight' ) as $field ) {
						if ( isset( $entry[ $field ] ) ) {
							$value = self::amount( $entry[ $field ] );
							if ( null === $value || $value < 0 ) {
								/* translators: 1: position in the list, 2: field */
								$refuse( 'variations', sprintf( __( 'Variation %1$d: its %2$s must be a number of 0 or more.', 'wp-easycart' ), $at + 1, $field ) );
								continue 2;
							}
							$entry[ $field ] = (string) round( $value, 'price' === $field ? 2 : 3 );
						}
					}
					if ( isset( $entry['q'] ) && 'variation' !== $mode ) {
						unset( $entry['q'] );
					}
					$what = array();
					if ( isset( $entry['sku'] ) ) {
						/* translators: %s: SKU */
						$what[] = sprintf( __( 'SKU %s', 'wp-easycart' ), $entry['sku'] );
					}
					if ( isset( $entry['price'] ) ) {
						/* translators: %s: price */
						$what[] = sprintf( __( 'price %s', 'wp-easycart' ), wp_easycart_abilities::money( (float) $entry['price'] ) );
					}
					if ( isset( $entry['weight'] ) ) {
						/* translators: %s: weight */
						$what[] = sprintf( __( 'weight %s', 'wp-easycart' ), $entry['weight'] );
					}
					if ( isset( $entry['q'] ) ) {
						/* translators: %s: units */
						$what[] = sprintf( __( 'stock %s', 'wp-easycart' ), $entry['q'] );
					}
					if ( isset( $entry['on'] ) ) {
						$what[] = $entry['on'] ? __( 'on sale', 'wp-easycart' ) : __( 'switched off', 'wp-easycart' );
					}
					if ( ! $what ) {
						continue;
					}
					$good[]     = $entry;
					$lines[]    = implode( ' / ', $names ) . ': ' . implode( ', ', $what );
					$now        = self::variation_now( $current, $names, $entry );
					$now_rows[] = implode( ' / ', $names ) . ': ' . $now;
				}
				if ( $good && $clean( $mark ) ) {
					if ( wp_easycart_admin_product_builder::variant_rows_used( $good ) || isset( $good[0]['q'] ) ) {
						$needs[] = $text['vt_lock'];
					}
					$steps['variations'] = $good;
					$shown[]             = array(
						'part' => __( 'Variations', 'wp-easycart' ),
						'from' => implode( '; ', $now_rows ),
						'to'   => implode( '; ', $lines ),
					);
				}
			}

			/* Modifiers and questions for customers. */
			$on_product = array();
			foreach ( self::linked( $row ) as $option ) {
				$on_product[ (int) $option->option_id ] = $option;
			}
			if ( ! empty( $in['add_modifiers'] ) ) {
				$mark = count( $refused );
				$ids  = array_values( array_unique( array_filter( array_map( 'intval', (array) $in['add_modifiers'] ) ) ) );
				$good = wp_easycart_admin_product_builder::clean_modifiers( $ids );
				foreach ( array_diff( $ids, $good ) as $bad ) {
					/* translators: %d: option set id */
					$refuse( 'add_modifiers', sprintf( __( 'Option set %d is not one of the store’s saved modifiers ( list-option-sets ).', 'wp-easycart' ), $bad ) );
				}
				$good = array_values( array_diff( $good, array_keys( $on_product ) ) );
				if ( $good && $clean( $mark ) ) {
					$needs[]                = $text['mods_lock'];
					$steps['add_modifiers'] = $good;
					$saved                  = wp_easycart_admin_product_builder::saved_sets( $good );
					$shown[]                = array(
						'part' => __( 'Add saved modifiers', 'wp-easycart' ),
						'from' => '',
						'to'   => implode( ', ', array_map( array( __CLASS__, 'text' ), wp_list_pluck( $saved['modifiers'], 'name' ) ) ),
					);
				}
			}
			if ( ! empty( $in['new_modifiers'] ) ) {
				$mark  = count( $refused );
				$sets  = array();
				$words = array();
				foreach ( array_slice( (array) $in['new_modifiers'], 0, 10 ) as $raw ) {
					$set = self::addon_set( $raw );
					if ( is_wp_error( $set ) ) {
						$refuse( 'new_modifiers', $set->get_error_message() );
						continue;
					}
					$warnings = array_merge( $warnings, $set['merged'], self::reuse_hints( $set, $product_id ) );
					unset( $set['merged'] );
					if ( '' !== $not_ships && self::sounds_like_delivery( $set ) ) {
						/* translators: 1: modifier name, 2: product, 3: how it reaches the customer */
						$warnings[] = sprintf( __( '%1$s reads like delivery, but %2$s %3$s: shoppers would pay for something the store doesn’t do. Leave it out, or switch shipping on for the product first.', 'wp-easycart' ), $set['name'], self::text( $row->title ), $not_ships );
					}
					$sets[]  = $set;
					$words[] = self::addon_words( $set ) . ( $set['share'] ? ' ' . __( '( saved to the store’s modifiers )', 'wp-easycart' ) : '' );
				}
				if ( $sets && $clean( $mark ) ) {
					$needs[]                = $text['mods_lock'];
					$steps['new_modifiers'] = $sets;
					$shown[]                = array(
						'part' => __( 'Add modifiers', 'wp-easycart' ),
						'from' => '',
						'to'   => implode( ' · ', $words ),
					);
				}
			}
			if ( ! empty( $in['inputs'] ) ) {
				$mark   = count( $refused );
				$inputs = self::input_sets( $in['inputs'] );
				if ( count( $inputs ) < count( (array) $in['inputs'] ) ) {
					$refuse( 'inputs', __( 'A question needs a type ( text, textarea, date or file ) and a label.', 'wp-easycart' ) );
				}
				if ( $inputs && $clean( $mark ) ) {
					$needs[]         = $text['inputs_lock'];
					$steps['inputs'] = $inputs;
					$words           = array();
					foreach ( $inputs as $input ) {
						$words[] = $input['label'] . ' ( ' . $input['type'] . ( $input['required'] ? ', ' . __( 'required', 'wp-easycart' ) : '' ) . ' )';
					}
					$shown[] = array(
						'part' => __( 'Questions for customers', 'wp-easycart' ),
						'from' => '',
						'to'   => implode( ', ', $words ),
					);
				}
			}
			if ( ! empty( $in['remove'] ) ) {
				$mark = count( $refused );
				$gone = array();
				foreach ( array_values( array_unique( array_filter( array_map( 'intval', (array) $in['remove'] ) ) ) ) as $id ) {
					if ( ! isset( $on_product[ $id ] ) ) {
						/* translators: %d: option set id */
						$refuse( 'remove', sprintf( __( 'Option set %d is not a modifier or question on this product ( get-product-setup lists their ids ).', 'wp-easycart' ), $id ) );
						continue;
					}
					$gone[] = $id;
				}
				if ( $gone && $clean( $mark ) ) {
					$steps['remove'] = $gone;
					$words           = array();
					foreach ( $gone as $id ) {
						$words[] = self::text( $on_product[ $id ]->option_name ) . ( (int) $on_product[ $id ]->owner_product_id === $product_id ? '' : ' ' . __( '( stays in the store )', 'wp-easycart' ) );
					}
					$shown[] = array(
						'part' => __( 'Take off', 'wp-easycart' ),
						'from' => implode( ', ', $words ),
						'to'   => '',
					);
				}
			}

			/* Categories and brand. */
			if ( ( isset( $in['categories'] ) || ! empty( $in['new_categories'] ) ) && ! $is_locked( 'categories', 'categories' ) ) {
				$mark = count( $refused );
				$now  = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT category_id FROM ec_categoryitem WHERE product_id = %d', $product_id ) ) );
				$want = $now;
				if ( isset( $in['categories'] ) ) {
					$ids  = array_values( array_unique( array_filter( array_map( 'intval', (array) $in['categories'] ) ) ) );
					$want = $ids ? array_map( 'intval', (array) $wpdb->get_col( 'SELECT category_id FROM ec_category WHERE category_id IN ( ' . implode( ',', $ids ) . ' )' ) ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
					foreach ( array_diff( $ids, $want ) as $bad ) {
						/* translators: %d: category id */
						$refuse( 'categories', sprintf( __( 'No category has the id %d.', 'wp-easycart' ), $bad ) );
					}
				}
				$new = array();
				foreach ( array_slice( isset( $in['new_categories'] ) ? (array) $in['new_categories'] : array(), 0, 10 ) as $name ) {
					$name = trim( sanitize_text_field( (string) $name ) );
					if ( '' === $name ) {
						continue;
					}
					$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT category_id FROM ec_category WHERE LOWER( category_name ) = %s AND parent_id = 0 ORDER BY category_id ASC LIMIT 1', self::key( $name ) ) );
					if ( $found ) {
						$want[] = $found;
					} else {
						$new[] = $name;
					}
				}
				sort( $now );
				$want = array_values( array_unique( $want ) );
				sort( $want );
				if ( ( $want !== $now || $new ) && $clean( $mark ) ) {
					$steps['categories'] = array(
						'ids' => $want,
						'new' => $new,
					);
					$cat_names           = function ( $ids ) use ( $wpdb ) {
						return $ids ? array_map( array( 'wp_easycart_abilities_setup', 'text' ), (array) $wpdb->get_col( 'SELECT category_name FROM ec_category WHERE category_id IN ( ' . implode( ',', array_map( 'intval', $ids ) ) . ' ) ORDER BY category_name' ) ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
					};
					$to                  = $cat_names( $want );
					foreach ( $new as $name ) {
						$to[] = $name . ' ' . __( '( new )', 'wp-easycart' );
					}
					$shown[] = array(
						'part' => __( 'Categories', 'wp-easycart' ),
						'from' => $now ? implode( ', ', $cat_names( $now ) ) : __( 'None', 'wp-easycart' ),
						'to'   => $to ? implode( ', ', $to ) : __( 'None', 'wp-easycart' ),
					);
				}
			}
			if ( isset( $in['brand_id'] ) || ( isset( $in['brand'] ) && '' !== trim( (string) $in['brand'] ) ) ) {
				$now_brand = (int) $row->manufacturer_id;
				$want      = null;
				$new_name  = '';
				if ( isset( $in['brand_id'] ) ) {
					$want = (int) $in['brand_id'];
					if ( $want > 0 && ! $wpdb->get_var( $wpdb->prepare( 'SELECT manufacturer_id FROM ec_manufacturer WHERE manufacturer_id = %d', $want ) ) ) {
						/* translators: %d: brand id */
						$refuse( 'brand', sprintf( __( 'No brand has the id %d.', 'wp-easycart' ), $want ) );
						$want = null;
					}
				} else {
					$new_name = trim( sanitize_text_field( (string) $in['brand'] ) );
					$want     = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT manufacturer_id FROM ec_manufacturer WHERE LOWER( `name` ) = %s ORDER BY manufacturer_id ASC LIMIT 1', self::key( $new_name ) ) );
					$new_name = $want ? '' : $new_name;
				}
				if ( null !== $want && ( $want !== $now_brand || '' !== $new_name ) ) {
					$steps['brand'] = array(
						'id'   => $want,
						'name' => $new_name,
					);
					$brand_name     = function ( $id ) use ( $wpdb ) {
						return $id ? wp_easycart_abilities_setup::text( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ec_manufacturer WHERE manufacturer_id = %d', $id ) ) ) : __( 'None', 'wp-easycart' );
					};
					$shown[]        = array(
						'part' => __( 'Brand', 'wp-easycart' ),
						'from' => $brand_name( $now_brand ),
						'to'   => '' !== $new_name ? $new_name . ' ' . __( '( new )', 'wp-easycart' ) : $brand_name( $want ),
					);
				}
			}

			/* Photos. */
			$limit = wp_easycart_admin_product_builder::image_limit();
			if ( ( isset( $in['images'] ) || ! empty( $in['option_photos'] ) ) && ! $is_locked( 'images', 'images' ) ) {
				if ( isset( $in['images'] ) ) {
					$mark = count( $refused );
					$ids  = self::image_ids( $in['images'] );
					foreach ( $ids['bad'] as $bad ) {
						/* translators: %d: attachment id */
						$refuse( 'images', sprintf( __( 'Media library item %d is not an image ( find-media lists them ).', 'wp-easycart' ), $bad ) );
					}
					$now_photos = self::photos_now( $row );
					if ( $clean( $mark ) && self::photo_words( $now_photos ) !== self::photo_words( $ids['good'] ) ) {
						if ( $limit && count( $ids['good'] ) > $limit ) {
							$needs[] = sprintf( $text['photo_more_than'], $limit );
						}
						if ( $limit && '' !== trim( (string) $row->product_images ) ) {
							$needs[] = __( 'A photo gallery', 'wp-easycart' ); /* the product's photos are a gallery ( product_images ), which wins over the free plan's photo slots */
						}
						if ( ! $ids['good'] && $now_photos ) {
							$warnings[] = __( 'Every photo comes off this product; the store shows a stand-in picture.', 'wp-easycart' );
						}
						$steps['images'] = $ids['good'];
						$shown[]         = array(
							'part' => __( 'Photos', 'wp-easycart' ),
							'from' => self::photo_words( $now_photos ),
							'to'   => self::photo_words( $ids['good'] ),
						);
					}
				}
				if ( ! empty( $in['option_photos'] ) ) {
					$mark  = count( $refused );
					$first = $target ? array_map( array( __CLASS__, 'key' ), $target[0]['names'] ) : array();
					$rows  = array();
					$words = array();
					foreach ( self::option_photo_rows( $in['option_photos'] ) as $entry ) {
						$ids = self::image_ids( $entry['images'] );
						if ( ! in_array( self::key( $entry['n'] ), $first, true ) ) {
							/* translators: %s: choice */
							$refuse( 'option_photos', sprintf( __( '“%s” is not a choice of the first option set.', 'wp-easycart' ), $entry['n'] ) );
							continue;
						}
						if ( $ids['bad'] || ! $ids['good'] ) {
							/* translators: %s: choice */
							$refuse( 'option_photos', sprintf( __( 'The photos for “%s” must be media library images.', 'wp-easycart' ), $entry['n'] ) );
							continue;
						}
						$rows[]  = array(
							'n'      => $entry['n'],
							'images' => $ids['good'],
						);
						$words[] = $entry['n'] . ': ' . self::photo_words( $ids['good'], false );
					}
					if ( $rows && $clean( $mark ) ) {
						$needs[]                = $text['photo_each_lock'];
						$steps['option_photos'] = $rows;
						$shown[]                = array(
							'part' => __( 'Photos for each choice', 'wp-easycart' ),
							'from' => '',
							'to'   => implode( ' · ', $words ),
						);
						$gallery = isset( $steps['images'] ) ? $steps['images'] : self::photos_now( $row );
						$picked  = array();
						foreach ( $rows as $entry ) {
							$picked = array_merge( $picked, $entry['images'] );
						}
						$others = array_values( array_diff( $gallery, $picked ) );
						if ( $others ) {
							/* translators: %s: photos */
							$warnings[] = sprintf( __( 'With photos for each choice, the product page shows only the picked choice’s photos ( the first choice’s at first ), so these gallery photos don’t show there: %s. Add them to a choice’s photos to keep them.', 'wp-easycart' ), self::photo_words( $others, false ) );
						}
					}
				}
			}

			$needs = array_values( array_filter( $needs ) );
			if ( $needs && ! $pro ) {
				return self::needs_pro( $needs );
			}
			$snapshot = wp_easycart_product_writer::setup_snapshot( $product_id );
			return array(
				'row'         => $row,
				'steps'       => $steps,
				'shown'       => $shown,
				'refused'     => $refused,
				'warnings'    => array_values( array_unique( $warnings ) ),
				'variations'  => null === $var_after ? null : array(
					'now'   => $var_now,
					'after' => $var_after,
				),
				'fingerprint' => wp_easycart_abilities::fingerprint(
					array(
						'steps' => $steps,
						'now'   => wp_easycart_product_writer::setup_signature( $snapshot ),
					)
				),
			);
		}

		/**
		 * Preview a setup change.
		 *
		 * @param array $in See the definition.
		 * @return array|WP_Error
		 */
		public static function preview_setup( $in ) {
			$plan = self::setup_plan( $in );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
			$data = array(
				'product_id' => (int) $plan['row']->product_id,
				'changes'    => $plan['shown'],
				'refused'    => $plan['refused'],
				'warnings'   => $plan['warnings'],
			);
			if ( null !== $plan['variations'] ) {
				$data['variations'] = $plan['variations'];
			}
			$notes = '';
			if ( $plan['refused'] ) {
				$notes .= ' ' . __( 'Parts with anything refused are left as they are: fix them and preview again.', 'wp-easycart' );
			}
			if ( $plan['warnings'] ) {
				$notes .= ' ' . __( 'Show the store owner the warnings too.', 'wp-easycart' );
			}
			if ( ! $plan['steps'] ) {
				return wp_easycart_abilities::answer( ( $plan['refused'] ? __( 'Nothing would change: see refused.', 'wp-easycart' ) : __( 'Nothing would change.', 'wp-easycart' ) ) . $notes, $data );
			}
			$args = $in;
			unset( $args['find_sku'] );
			$args['product_id'] = (int) $plan['row']->product_id;
			$data['plan_id']    = wp_easycart_abilities::plan_save( 'setup', $args, $plan['fingerprint'] );
			$summary            = sprintf(
				/* translators: 1: changes, 2: product */
				_n( '%1$d change to %2$s. Show it to the store owner, then call update-product-setup with the plan_id.', '%1$d changes to %2$s. Show them to the store owner, then call update-product-setup with the plan_id.', count( $plan['shown'] ), 'wp-easycart' ),
				count( $plan['shown'] ),
				self::text( $plan['row']->title )
			);
			if ( null !== $plan['variations'] ) {
				/* translators: 1: variations now, 2: variations after */
				$summary .= ' ' . sprintf( __( 'Variations: %1$d now, %2$d after.', 'wp-easycart' ), $plan['variations']['now'], $plan['variations']['after'] );
			}
			return wp_easycart_abilities::answer( $summary . $notes, $data );
		}

		/**
		 * Make a previewed setup change.
		 *
		 * @param array $in plan_id.
		 * @return array|WP_Error
		 */
		public static function update_setup( $in ) {
			global $wpdb;
			$saved = wp_easycart_abilities::plan_get( isset( $in['plan_id'] ) ? $in['plan_id'] : '', 'setup' );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$plan = self::setup_plan( $saved['args'] );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
			if ( $plan['fingerprint'] !== $saved['fingerprint'] ) {
				return new WP_Error( 'wp_easycart_plan_moved', __( 'This product changed since the preview. Run preview-product-setup again.', 'wp-easycart' ) );
			}
			$product_id = (int) $plan['row']->product_id;
			$steps      = $plan['steps'];
			$before     = wp_easycart_product_writer::setup_snapshot( $product_id );
			$problems   = array();
			$keep       = function ( $result ) use ( &$problems ) {
				if ( is_wp_error( $result ) ) {
					$problems[] = self::text( $result->get_error_message() );
				}
				return $result;
			};
			if ( isset( $steps['options'] ) ) {
				$keep( wp_easycart_product_writer::save_options( $product_id, $steps['options'] ) );
				if ( $wpdb->get_var( $wpdb->prepare( 'SELECT option_id FROM ec_option_to_product WHERE product_id = %d LIMIT 1', $product_id ) ) ) {
					wp_easycart_product_writer::show_modifiers( $product_id ); /* save_options() switches modifiers-only off */
				}
			}
			if ( isset( $steps['stock'] ) ) {
				$data = array(
					'product_id'                       => $product_id,
					'show_stock_quantity'              => 'none' === $steps['stock']['mode'] ? 0 : 1,
					'use_optionitem_quantity_tracking' => 'variation' === $steps['stock']['mode'] ? 1 : 0,
				);
				if ( 'total' === $steps['stock']['mode'] && null !== $steps['stock']['quantity'] ) {
					$data['stock_quantity'] = (int) $steps['stock']['quantity'];
				}
				$keep( wp_easycart_product_writer::save( $data ) );
				if ( 'variation' === $steps['stock']['mode'] ) {
					wp_easycart_product_writer::rollup_stock( $product_id );
				}
			}
			if ( isset( $steps['variations'] ) ) {
				$mode = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT use_optionitem_quantity_tracking FROM ec_product WHERE product_id = %d', $product_id ) ) ? 'variant' : 'total';
				wp_easycart_admin_product_builder::variant_rows( $product_id, $steps['variations'], $mode );
			}
			foreach ( isset( $steps['add_modifiers'] ) ? $steps['add_modifiers'] : array() as $option_id ) {
				$keep( wp_easycart_product_writer::attach_modifier( $product_id, $option_id ) );
			}
			$made_saved = array(); /* modifiers made and saved to the store's, which Undo deletes once nothing uses them */
			foreach ( isset( $steps['new_modifiers'] ) ? $steps['new_modifiers'] : array() as $set ) {
				$made = $keep( wp_easycart_product_writer::add_owned_modifier( $product_id, $set ) );
				if ( ! is_wp_error( $made ) && ! empty( $set['share'] ) && true === wp_easycart_product_writer::share_set( $made, $product_id ) ) {
					$made_saved[ (int) $made ] = $set['name'];
				}
			}
			foreach ( isset( $steps['inputs'] ) ? $steps['inputs'] : array() as $input ) {
				$keep( wp_easycart_product_writer::add_owned_input( $product_id, $input ) );
			}
			foreach ( isset( $steps['remove'] ) ? $steps['remove'] : array() as $option_id ) {
				$keep( wp_easycart_product_writer::detach_modifier( $product_id, $option_id ) );
			}
			if ( isset( $steps['categories'] ) ) {
				$ids = $steps['categories']['ids'];
				foreach ( $steps['categories']['new'] as $name ) {
					$made = $keep( wp_easycart_product_writer::category( $name ) );
					if ( ! is_wp_error( $made ) && $made ) {
						$ids[] = (int) $made;
					}
				}
				wp_easycart_product_writer::set_categories( $product_id, $ids );
			}
			if ( isset( $steps['brand'] ) ) {
				$brand = '' !== $steps['brand']['name'] ? $keep( wp_easycart_product_writer::manufacturer( $steps['brand']['name'] ) ) : $steps['brand']['id'];
				if ( ! is_wp_error( $brand ) ) {
					$keep(
						wp_easycart_product_writer::save(
							array(
								'product_id'      => $product_id,
								'manufacturer_id' => (int) $brand,
							)
						)
					);
				}
			}
			if ( isset( $steps['images'] ) || isset( $steps['option_photos'] ) ) {
				$limit = wp_easycart_admin_product_builder::image_limit();
				if ( $limit && isset( $steps['images'] ) ) {
					/* The free plan's photo slots hold addresses, as the product editor's Media panel saves them. */
					$extra = array();
					for ( $i = 1; $i <= 5; $i++ ) {
						$extra[ 'image' . $i ] = ( $i <= $limit && isset( $steps['images'][ $i - 1 ] ) ) ? esc_url_raw( (string) wp_get_attachment_url( $steps['images'][ $i - 1 ] ) ) : '';
					}
					$keep(
						wp_easycart_product_writer::save(
							array(
								'product_id' => $product_id,
								'extra'      => $extra,
							)
						)
					);
				} elseif ( ! $limit ) {
					$gallery = isset( $steps['images'] ) ? $steps['images'] : array_values( array_filter( array_map( 'intval', explode( ',', (string) $wpdb->get_var( $wpdb->prepare( 'SELECT product_images FROM ec_product WHERE product_id = %d', $product_id ) ) ) ) ) );
					$by_item = null;
					if ( isset( $steps['option_photos'] ) ) {
						$option_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT option_id_1 FROM ec_product WHERE product_id = %d', $product_id ) );
						$ids       = array();
						foreach ( self::items( $option_id ) as $item ) {
							$ids[ self::key( self::text( $item->optionitem_name ) ) ] = (int) $item->optionitem_id;
						}
						$by_item = array();
						foreach ( $steps['option_photos'] as $entry ) {
							if ( isset( $ids[ self::key( $entry['n'] ) ] ) ) {
								$by_item[ $ids[ self::key( $entry['n'] ) ] ] = $entry['images'];
							}
						}
					}
					if ( $gallery || null !== $by_item ) {
						$keep( wp_easycart_product_writer::set_images( $product_id, $gallery, $by_item ) );
					} else {
						$wpdb->query( $wpdb->prepare( "UPDATE ec_product SET product_images = '' WHERE product_id = %d", $product_id ) );
						wp_easycart_product_writer::flush_cache( $product_id );
					}
				}
			}
			wp_easycart_product_writer::updated( $product_id );
			$after = wp_easycart_product_writer::setup_snapshot( $product_id );
			$title = self::text( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT title FROM ec_product WHERE product_id = %d', $product_id ) ) );
			$parts = implode( ', ', wp_list_pluck( $plan['shown'], 'part' ) );
			foreach ( $made_saved as $option_id => $name ) {
				wp_easycart_abilities_option_sets::note_made( $option_id, $name );
			}
			if ( wp_easycart_product_writer::setup_signature( $before ) !== wp_easycart_product_writer::setup_signature( $after ) ) {
				wp_easycart_settings_history::note(
					array(
						'kind'     => 'product_setup',
						'key'      => 'product:' . $product_id . ':setup',
						/* translators: %s: product title */
						'label'    => sprintf( __( '%s: product setup', 'wp-easycart' ), $title ),
						'old'      => $before,
						'new'      => wp_easycart_product_writer::setup_signature( $after ),
						'old_text' => __( 'As it was', 'wp-easycart' ),
						'new_text' => $parts,
					)
				);
			}
			$batch = wp_easycart_abilities::commit();
			wp_easycart_abilities::plan_drop( $saved['id'] );
			$setup = self::get_setup( array( 'product_id' => $product_id ) );
			return wp_easycart_abilities::answer(
				/* translators: 1: product, 2: what changed */
				sprintf( __( 'Changed %1$s: %2$s. Recent changes lists it with Undo.', 'wp-easycart' ), $title, $parts ) . ( $problems ? ' ' . __( 'Some parts could not be made; see problems.', 'wp-easycart' ) : '' ),
				array(
					'product_id' => $product_id,
					'changed'    => $plan['shown'],
					'refused'    => $plan['refused'],
					'warnings'   => $plan['warnings'],
					'problems'   => $problems,
					'batch'      => $batch,
					'setup'      => is_wp_error( $setup ) ? null : array_diff_key( $setup, array_flip( array( 'summary', 'links' ) ) ),
				),
				array(
					__( 'Open the product', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-products&subpage=products&product_id=' . $product_id . '&ec_admin_form_action=edit' ),
					__( 'Recent changes', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-settings&subpage=home#ecsu_history' ),
				)
			);
		}

		/**
		 * Put a product's setup back ( filter wp_easycart_settings_history_undo_product_setup ): only while nothing changed it since and
		 * no service manages its option sets now.
		 *
		 * @param true|WP_Error $result Result so far.
		 * @param object        $row    History row.
		 * @return true|WP_Error
		 */
		public static function undo_setup( $result, $row ) {
			global $wpdb;
			if ( ! preg_match( '/^product:(\d+):setup$/', (string) $row->setting_key, $m ) ) {
				return $result;
			}
			$product_id = (int) $m[1];
			$product    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', $product_id ) );
			if ( ! $product ) {
				return new WP_Error( 'gone', __( 'The product was deleted.', 'wp-easycart' ) );
			}
			if ( class_exists( 'wp_easycart_product_lock' ) && wp_easycart_product_lock::is_locked( $product, array( 'options', 'variants' ) ) ) {
				return new WP_Error( 'locked', __( 'A service manages it now.', 'wp-easycart' ) );
			}
			$old = json_decode( (string) $row->old_value, true );
			$new = json_decode( (string) $row->new_value, true );
			$old = is_array( $old ) && isset( $old['v'] ) ? $old['v'] : null;
			$new = is_array( $new ) && isset( $new['v'] ) ? (string) $new['v'] : '';
			if ( ! is_array( $old ) ) {
				return new WP_Error( 'none', __( 'Nothing was kept to put back.', 'wp-easycart' ) );
			}
			if ( wp_easycart_product_writer::setup_signature( wp_easycart_product_writer::setup_snapshot( $product_id ) ) !== $new ) {
				return new WP_Error( 'changed', __( 'It was changed again since.', 'wp-easycart' ) );
			}
			return wp_easycart_product_writer::restore_setup( $product_id, $old );
		}
	}

endif;
