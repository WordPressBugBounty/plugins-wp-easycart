<?php
/**
 * WP EasyCart — changing an option set with an AI assistant ( 6.0.7, Batch 5 of the AI store makeover plan: the café run made Milk
 * seven times, one copy per drink, and nothing could rename a modifier or give a dropdown a prompt ).
 *
 * preview-option-set-changes answers what would change and a plan_id; update-option-set makes it after the store owner says yes. It
 * renames a set, its product page label ( a dropdown's first line: "Choose your milk" ) and the name the cart prints with the
 * choice ( "Milk: Oat" ), renames choices, adds choices, changes what choices add to the price, saves a product's own set to the
 * store's option sets ( share ) and puts that saved modifier in place of other products' own copies of it ( merge_copies: same name,
 * type, choices and prices ). Choices are never deleted ( orders and carts name them ). Square's option sets are refused ( its sync
 * would put them back ). Undo ( Recent changes, undo-change ) puts the set back while nothing changed it since, and each merged
 * product's own copy back through its product_setup row.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_abilities_option_sets' ) ) :

	/**
	 * The option set abilities.
	 */
	class wp_easycart_abilities_option_sets {

		/** Products whose copies one call merges. */
		const MAX_COPIES = 50;

		/** Choices a set may have after a change. */
		const MAX_CHOICES = 100;

		/** Option types with no choices to edit ( what customers type, pick or upload ). */
		const TYPED = array( 'text', 'textarea', 'number', 'date', 'file', 'dimensions1', 'dimensions2' );

		/** Option types drawn as a dropdown, whose first line is the label. */
		const DROPDOWNS = array( 'basic-combo', 'combo' );

		/**
		 * Hook Undo ( Recent changes, undo-change ).
		 */
		public static function init() {
			add_filter( 'wp_easycart_settings_history_undo_option_set', array( __CLASS__, 'undo_set' ), 10, 2 );
			add_filter( 'wp_easycart_settings_history_undo_option_set_made', array( __CLASS__, 'undo_made' ), 10, 2 );
		}

		/**
		 * The abilities.
		 *
		 * @return array
		 */
		public static function definitions() {
			$products = array( 'wpec_products' );
			return array(
				'preview-option-set-changes' => array(
					'label'       => __( 'Preview option set changes', 'wp-easycart' ),
					'description' => 'Check changes to one option set before making them: its name, the label shoppers read on the product page ( a dropdown\'s first line, so a prompt such as "Choose your milk" reads better than "Milk" ), the name the cart, emails and orders print with the choice ( "Milk: Oat" ), choices renamed or added, what choices add to the price, saving a product\'s own set to the store\'s option sets ( share ) and using that saved modifier in place of other products\' own copies of it ( merge_copies: made with the same name, type, choices and prices ). Answers each change as before → after, the products it reaches, the copies it would merge and the ones it leaves and why, warnings to show the store owner, anything refused, and a plan_id for update-option-set. Choices are never deleted. Find ids with list-option-sets ( saved sets ) or get-product-setup ( a product\'s own ).',
					'category'    => 'wp-easycart-catalog',
					'kind'        => 'preview',
					'caps'        => $products,
					'input'       => array(
						'id'           => array(
							'type'        => 'integer',
							'description' => 'The option set: a saved one ( list-option-sets ) or a product\'s own ( get-product-setup ).',
						),
						'name'         => array(
							'type'        => 'string',
							'description' => 'Its name in the admin\'s lists.',
						),
						'label'        => array(
							'type'        => 'string',
							'description' => 'What the product page shows above the choices, and a dropdown\'s first line.',
						),
						'cart_name'    => array(
							'type'        => 'string',
							'description' => 'The name printed with the choice in the cart, emails and orders. An empty string works it out from the label ( "Choose your milk" prints "milk" ).',
						),
						'required'     => array(
							'type'        => 'boolean',
							'description' => 'Modifiers: shoppers must choose one before adding to the cart.',
						),
						'rename'       => array(
							'type'                 => 'object',
							'description'          => 'Choices to rename, old name => new name, such as {"Oat": "Oat milk"}. Orders placed keep the name they had.',
							'additionalProperties' => array( 'type' => 'string' ),
						),
						'add'          => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'Choices to add, after the others.',
						),
						'prices'       => array(
							'type'                 => 'object',
							'description'          => 'What each choice adds to the price, by its name ( after rename ), such as {"Oat milk": 0.75}. A saved variation set\'s prices reach every product that uses it, except variations with a price of their own.',
							'additionalProperties' => array( 'type' => array( 'number', 'string' ) ),
						),
						'share'        => array(
							'type'        => 'boolean',
							'description' => 'Save a product\'s own option set to the store\'s option sets, so other products can add it ( add_modifiers, or options [ { "set": id } ] ) instead of each making a copy.',
						),
						'merge_copies' => array(
							'type'        => 'boolean',
							'description' => 'Modifiers: every other product with its own modifier of the same name, type, choices and prices uses this one instead and its copy is deleted ( this one is saved to the store\'s modifiers ). Shoppers\' carts keep their choices. Undo puts the copies back.',
						),
					),
					'required'    => array( 'id' ),
					'callback'    => array( __CLASS__, 'preview' ),
				),
				'update-option-set'          => array(
					'label'       => __( 'Update an option set', 'wp-easycart' ),
					'description' => 'Make the option set changes a preview-option-set-changes plan_id holds; show the store owner the preview\'s changes, products and warnings first. Recent changes lists them with Undo ( undo-change with the batch this answers ), which puts the set back while nothing changed it since, and each merged product\'s own copy back.',
					'category'    => 'wp-easycart-catalog',
					'kind'        => 'change',
					'ask'         => true,
					'caps'        => $products,
					'input'       => array(
						'plan_id' => array( 'type' => 'string' ),
					),
					'required'    => array( 'plan_id' ),
					'callback'    => array( __CLASS__, 'update' ),
				),
			);
		}

		/* ---- Helpers ---- */

		/**
		 * Plain text, as stored text reads.
		 *
		 * @param string $value Text.
		 * @return string
		 */
		private static function text( $value ) {
			return trim( html_entity_decode( wp_strip_all_tags( wp_unslash( (string) $value ) ), ENT_QUOTES, 'UTF-8' ) );
		}

		/**
		 * A name compared as the editor compares them ( any case, spaces at the ends ignored ).
		 *
		 * @param string $value Name.
		 * @return string
		 */
		private static function key( $value ) {
			$value = self::text( $value );
			return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value ) : strtolower( $value );
		}

		/**
		 * What kind of option set a row is.
		 *
		 * @param object $row ec_option row.
		 * @return string variation | modifier | question
		 */
		public static function kind( $row ) {
			$type = (string) $row->option_type;
			if ( in_array( $type, array( 'basic-combo', 'basic-swatch' ), true ) ) {
				return 'variation';
			}
			return in_array( $type, self::TYPED, true ) ? 'question' : 'modifier';
		}

		/**
		 * A set's choices, in order.
		 *
		 * @param int $option_id Option set.
		 * @return array list of objects.
		 */
		private static function items( $option_id ) {
			global $wpdb;
			return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT optionitem_id, optionitem_name, optionitem_price, optionitem_price_onetime, optionitem_order FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order ASC, optionitem_id ASC', (int) $option_id ) );
		}

		/**
		 * Everything update-option-set changes on a set, for Undo and the plan's fingerprint.
		 *
		 * @param int $option_id Option set.
		 * @return array|null
		 */
		public static function state( $option_id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_option WHERE option_id = %d', (int) $option_id ), ARRAY_A );
			if ( ! $row ) {
				return null;
			}
			$keep = array( 'option_id', 'option_name', 'option_label', 'option_type', 'option_required', 'owner_product_id' );
			if ( array_key_exists( 'option_cart_label', $row ) ) {
				$keep[] = 'option_cart_label';
			}
			return array(
				'option' => array_intersect_key( $row, array_flip( $keep ) ),
				'items'  => (array) $wpdb->get_results( $wpdb->prepare( 'SELECT optionitem_id, optionitem_name, optionitem_price, optionitem_price_onetime, optionitem_order FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_id ASC', (int) $option_id ), ARRAY_A ),
			);
		}

		/**
		 * What a state() says, as one string.
		 *
		 * @param array|null $state State.
		 * @return string
		 */
		public static function signature( $state ) {
			return md5( (string) wp_json_encode( $state ) );
		}

		/**
		 * A choice with what it adds.
		 *
		 * @param object|array $item ec_optionitem row.
		 * @return string
		 */
		private static function choice_words( $item ) {
			$item = (object) $item;
			$name = self::text( $item->optionitem_name );
			if ( (float) $item->optionitem_price > 0 ) {
				return sprintf( '%s ( + %s )', $name, wp_easycart_abilities::money( $item->optionitem_price ) );
			}
			if ( (float) $item->optionitem_price_onetime > 0 ) {
				/* translators: 1: choice, 2: amount */
				return sprintf( __( '%1$s ( + %2$s once )', 'wp-easycart' ), $name, wp_easycart_abilities::money( $item->optionitem_price_onetime ) );
			}
			return $name;
		}

		/**
		 * The name the cart prints with a set's choice.
		 *
		 * @param object $row ec_option row.
		 * @return string
		 */
		private static function cart_name( $row ) {
			if ( class_exists( 'wp_easycart_option_names' ) ) {
				return self::text( wp_easycart_option_names::raw( $row ) );
			}
			return self::text( $row->option_label );
		}

		/**
		 * A suggestion for a dropdown whose label is a bare name ( "Milk" as the list's first line, L43 of the café run ): a prompt reads
		 * as something to do, and the cart keeps the name.
		 *
		 * @param object $row ec_option row ( option_type, option_label, option_name; option_cart_label when there ).
		 * @return string '' when the label already asks, or the set is not a dropdown.
		 */
		public static function prompt_hint( $row ) {
			if ( ! in_array( (string) $row->option_type, self::DROPDOWNS, true ) ) {
				return '';
			}
			$label = self::text( '' !== trim( (string) $row->option_label ) ? $row->option_label : $row->option_name );
			if ( '' === $label || ! class_exists( 'wp_easycart_option_names' ) || preg_match( '/\[[a-zA-Z]{2}\]/', (string) $row->option_label ) ) {
				return '';
			}
			if ( wp_easycart_option_names::strip( $label ) !== $label ) {
				return ''; /* it starts with a prompt already */
			}
			$lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $label ) : strtolower( $label );
			/* translators: %s: the option set's name in lower case */
			$prompt = sprintf( __( 'Choose your %s', 'wp-easycart' ), $lower );
			/* translators: 1: the label, 2: a prompt, 3: the name the cart prints */
			return sprintf( __( 'The dropdown’s first line reads “%1$s”. A label such as “%2$s” tells shoppers to choose ( preview-option-set-changes with label ); the cart still prints “%3$s”.', 'wp-easycart' ), $label, $prompt, self::cart_name( $row ) );
		}

		/**
		 * A price as typed: a number of 0 or more ( a comma decimal allowed ), else null.
		 *
		 * @param mixed $value Amount.
		 * @return float|null
		 */
		private static function amount( $value ) {
			if ( is_int( $value ) || is_float( $value ) ) {
				return (float) $value >= 0 ? round( (float) $value, 2 ) : null;
			}
			$value = str_replace( ',', '.', preg_replace( '/[^0-9.,\-]/', '', (string) $value ) );
			if ( '' === $value || ! is_numeric( $value ) || (float) $value < 0 ) {
				return null;
			}
			return round( (float) $value, 2 );
		}

		/**
		 * Products using a set: in a slot, or linked as a modifier.
		 *
		 * @param int $option_id Option set.
		 * @return array product_id => title
		 */
		private static function products_using( $option_id ) {
			global $wpdb;
			$option_id = (int) $option_id;
			$ids       = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE option_id_1 = %d OR option_id_2 = %d OR option_id_3 = %d OR option_id_4 = %d OR option_id_5 = %d', $option_id, $option_id, $option_id, $option_id, $option_id ) ) );
			$ids       = array_merge( $ids, array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT product_id FROM ec_option_to_product WHERE option_id = %d', $option_id ) ) ) );
			$ids       = array_values( array_unique( array_filter( $ids ) ) );
			$out       = array();
			if ( $ids ) {
				foreach ( (array) $wpdb->get_results( 'SELECT product_id, title FROM ec_product WHERE product_id IN ( ' . implode( ',', $ids ) . ' ) ORDER BY title ASC' ) as $product ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
					$out[ (int) $product->product_id ] = self::text( $product->title );
				}
			}
			return $out;
		}

		/**
		 * Other products' own copies of a modifier: the same name ( any case ) and type. Each with whether it matches ( the same choices,
		 * what they add and whether they must be chosen ) and why not.
		 *
		 * @param object $row   The modifier.
		 * @param array  $items Its choices.
		 * @return array list of array( option_id, product_id, title, match, why ).
		 */
		public static function copies( $row, $items ) {
			global $wpdb;
			$out = array();
			if ( ! wp_easycart_product_writer::ready() ) {
				return $out;
			}
			$name   = self::key( $row->option_name );
			$owner  = (int) $row->owner_product_id;
			$wanted = array();
			foreach ( $items as $item ) {
				$wanted[ self::key( $item->optionitem_name ) ] = array( round( (float) $item->optionitem_price, 2 ), round( (float) $item->optionitem_price_onetime, 2 ) );
			}
			ksort( $wanted );
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT o.option_id, o.option_name, o.option_type, o.option_required, o.owner_product_id, p.title, p.product_id FROM ec_option o INNER JOIN ec_product p ON p.product_id = o.owner_product_id WHERE o.owner_product_id > 0 AND o.owner_product_id <> %d AND o.option_id <> %d AND o.option_type = %s ORDER BY p.title ASC', $owner, (int) $row->option_id, (string) $row->option_type ) );
			foreach ( $rows as $copy ) {
				if ( self::key( $copy->option_name ) !== $name ) {
					continue;
				}
				if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT option_to_product_id FROM ec_option_to_product WHERE product_id = %d AND option_id = %d', (int) $copy->product_id, (int) $copy->option_id ) ) ) {
					continue; /* not on its product: nothing shows it */
				}
				$have = array();
				foreach ( self::items( $copy->option_id ) as $item ) {
					$have[ self::key( $item->optionitem_name ) ] = array( round( (float) $item->optionitem_price, 2 ), round( (float) $item->optionitem_price_onetime, 2 ) );
				}
				ksort( $have );
				$why = '';
				if ( array_keys( $have ) !== array_keys( $wanted ) ) {
					$why = __( 'Its choices are different.', 'wp-easycart' );
				} elseif ( $have !== $wanted ) {
					$why = __( 'Its choices add different amounts.', 'wp-easycart' );
				} elseif ( (int) $copy->option_required !== (int) $row->option_required ) {
					$why = (int) $copy->option_required ? __( 'Shoppers must choose one there.', 'wp-easycart' ) : __( 'Shoppers may leave it there.', 'wp-easycart' );
				} else {
					$product = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', (int) $copy->product_id ) );
					if ( $product && class_exists( 'wp_easycart_product_lock' ) && wp_easycart_product_lock::is_locked( $product, array( 'options' ) ) ) {
						/* translators: %s: the service */
						$why = sprintf( __( '%s manages its options.', 'wp-easycart' ), self::text( wp_easycart_product_lock::managed_by( $product ) ) );
					}
				}
				$out[] = array(
					'option_id'  => (int) $copy->option_id,
					'product_id' => (int) $copy->product_id,
					'title'      => self::text( $copy->title ),
					'match'      => '' === $why,
					'why'        => $why,
				);
			}
			return $out;
		}

		/* ---- Preview and update ---- */

		/**
		 * Work out a change: what it does, what it refuses, what it warns about.
		 *
		 * @param array $in Input.
		 * @return array|WP_Error
		 */
		private static function plan( $in ) {
			global $wpdb;
			$option_id = isset( $in['id'] ) ? (int) $in['id'] : 0;
			$row       = $option_id > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_option WHERE option_id = %d', $option_id ) ) : null;
			if ( ! $row ) {
				return new WP_Error( 'wp_easycart_option_set', __( 'There is no option set with that id ( list-option-sets, get-product-setup ).', 'wp-easycart' ) );
			}
			if ( '' !== trim( (string) $row->square_id ) ) {
				return new WP_Error( 'wp_easycart_option_square', __( 'Square manages this option set: its next sync would put Square’s names back. Change it in Square.', 'wp-easycart' ) );
			}
			$kind = self::kind( $row );
			$plan = wp_easycart_admin_product_builder::plan();
			if ( 'variation' !== $kind && empty( $plan['pro'] ) ) {
				return wp_easycart_abilities_products::needs_pro( array( wp_easycart_admin_product_builder::text()['mods_lock'] ) );
			}
			$owner    = (int) $row->owner_product_id;
			$items    = 'question' === $kind ? array() : self::items( $option_id );
			$steps    = array();
			$shown    = array();
			$refused  = array();
			$warnings = array();
			$refuse   = function ( $part, $why ) use ( &$refused ) {
				$refused[] = array(
					'part' => $part,
					'why'  => $why,
				);
			};
			if ( isset( $in['name'] ) ) {
				$name = trim( sanitize_text_field( (string) $in['name'] ) );
				if ( '' === $name || strlen( $name ) > 128 ) {
					$refuse( 'name', __( 'A name needs 1 to 128 characters.', 'wp-easycart' ) );
				} elseif ( self::text( $row->option_name ) !== $name ) {
					$steps['option_name'] = $name;
					$shown[]              = array(
						'part' => __( 'Name', 'wp-easycart' ),
						'from' => self::text( $row->option_name ),
						'to'   => $name,
					);
				}
			}
			$names_ready = class_exists( 'wp_easycart_option_names' ) && wp_easycart_option_names::ready() && property_exists( $row, 'option_cart_label' );
			if ( isset( $in['label'] ) ) {
				$label = trim( sanitize_text_field( (string) $in['label'] ) );
				if ( '' === $label ) {
					$refuse( 'label', __( 'The label is what shoppers read above the choices: give one.', 'wp-easycart' ) );
				} elseif ( self::text( $row->option_label ) !== $label ) {
					$steps['option_label'] = $label;
					$shown[]               = array(
						'part' => __( 'Label on the product page', 'wp-easycart' ),
						'from' => self::text( $row->option_label ),
						'to'   => $label,
					);
					/* The cart keeps the name it prints now unless asked otherwise: "Choose your milk" alone would print "milk". */
					if ( $names_ready && ! array_key_exists( 'cart_name', $in ) && '' === trim( (string) $row->option_cart_label ) ) {
						$now = self::cart_name( $row );
						if ( '' !== $now && self::text( wp_easycart_option_names::from_label( $label ) ) !== $now ) {
							$steps['option_cart_label'] = $now;
							$shown[]                    = array(
								'part' => __( 'Name in the cart and on orders', 'wp-easycart' ),
								'from' => $now,
								/* translators: %s: name */
								'to'   => sprintf( __( '%s ( kept )', 'wp-easycart' ), $now ),
							);
						}
					}
				}
			}
			if ( array_key_exists( 'cart_name', $in ) ) {
				$cart = trim( sanitize_text_field( (string) $in['cart_name'] ) );
				if ( ! $names_ready ) {
					$refuse( 'cart_name', __( 'The WP EasyCart database update that adds cart names has not run yet.', 'wp-easycart' ) );
				} elseif ( trim( (string) $row->option_cart_label ) !== $cart ) {
					$steps['option_cart_label'] = $cart;
					$label                      = isset( $steps['option_label'] ) ? $steps['option_label'] : (string) $row->option_label;
					$shown[]                    = array(
						'part' => __( 'Name in the cart and on orders', 'wp-easycart' ),
						'from' => self::cart_name( $row ),
						'to'   => '' !== $cart ? $cart : self::text( wp_easycart_option_names::from_label( $label ) ),
					);
				}
			}
			if ( isset( $in['required'] ) ) {
				$required = $in['required'] ? 1 : 0;
				if ( 'variation' === $kind ) {
					$refuse( 'required', __( 'Shoppers always choose a variation set’s choice.', 'wp-easycart' ) );
				} elseif ( $required !== (int) $row->option_required ) {
					$steps['option_required'] = $required;
					$shown[]                  = array(
						'part' => __( 'Must be chosen', 'wp-easycart' ),
						'from' => $row->option_required ? __( 'Yes', 'wp-easycart' ) : __( 'No', 'wp-easycart' ),
						'to'   => $required ? __( 'Yes', 'wp-easycart' ) : __( 'No', 'wp-easycart' ),
					);
				}
			}

			/* Choices: renamed, added, priced. */
			$by_key = array();
			foreach ( $items as $item ) {
				$by_key[ self::key( $item->optionitem_name ) ] = $item;
			}
			$final = array(); /* key of the name after the change => optionitem_id ( 0 for a new choice ) */
			foreach ( $items as $item ) {
				$final[ self::key( $item->optionitem_name ) ] = (int) $item->optionitem_id;
			}
			$want_choices = ! empty( $in['rename'] ) || ! empty( $in['add'] ) || ! empty( $in['prices'] );
			if ( $want_choices && 'question' === $kind ) {
				$refuse( 'choices', __( 'A question customers answer has no choices to change.', 'wp-easycart' ) );
				$want_choices = false;
			}
			if ( $want_choices ) {
				$mark    = count( $refused );
				$renames = array();
				foreach ( (array) ( isset( $in['rename'] ) ? $in['rename'] : array() ) as $old => $new ) {
					$old_key = self::key( $old );
					$new     = trim( sanitize_text_field( (string) $new ) );
					if ( ! isset( $by_key[ $old_key ] ) ) {
						/* translators: %s: choice */
						$refuse( 'rename', sprintf( __( 'There is no choice called %s.', 'wp-easycart' ), self::text( $old ) ) );
						continue;
					}
					if ( '' === $new ) {
						$refuse( 'rename', __( 'A choice needs a name.', 'wp-easycart' ) );
						continue;
					}
					if ( self::text( $by_key[ $old_key ]->optionitem_name ) === $new ) {
						continue;
					}
					$renames[ (int) $by_key[ $old_key ]->optionitem_id ] = $new;
					unset( $final[ $old_key ] );
				}
				foreach ( $renames as $id => $new ) {
					$new_key = self::key( $new );
					if ( isset( $final[ $new_key ] ) ) {
						/* translators: %s: choice */
						$refuse( 'rename', sprintf( __( 'The set already has a choice called %s.', 'wp-easycart' ), $new ) );
						continue;
					}
					$final[ $new_key ] = $id;
				}
				$adds  = array();
				$added = array(); /* key => name, for the price words */
				foreach ( (array) ( isset( $in['add'] ) ? $in['add'] : array() ) as $new ) {
					$new = trim( sanitize_text_field( (string) $new ) );
					if ( '' === $new ) {
						continue;
					}
					if ( isset( $final[ self::key( $new ) ] ) ) {
						/* translators: %s: choice */
						$warnings[] = sprintf( __( 'The set already has a choice called %s, so it is not added again.', 'wp-easycart' ), $new );
						continue;
					}
					$final[ self::key( $new ) ] = 0;
					$added[ self::key( $new ) ] = $new;
					$adds[]                     = $new;
				}
				if ( count( $final ) > self::MAX_CHOICES ) {
					/* translators: %d: most choices */
					$refuse( 'add', sprintf( __( 'An option set has at most %d choices.', 'wp-easycart' ), self::MAX_CHOICES ) );
				}
				$once = false; /* a modifier charged once per line keeps its prices there */
				foreach ( $items as $item ) {
					if ( (float) $item->optionitem_price_onetime > 0 && (float) $item->optionitem_price <= 0 ) {
						$once = true;
					}
				}
				$prices = array(); /* key => amount */
				foreach ( (array) ( isset( $in['prices'] ) ? $in['prices'] : array() ) as $choice => $value ) {
					$choice_key = self::key( $choice );
					$amount     = self::amount( $value );
					if ( ! array_key_exists( $choice_key, $final ) ) {
						/* translators: %s: choice */
						$refuse( 'prices', sprintf( __( 'There is no choice called %s ( give the name after any rename ).', 'wp-easycart' ), self::text( $choice ) ) );
						continue;
					}
					if ( null === $amount ) {
						/* translators: %s: choice */
						$refuse( 'prices', sprintf( __( 'What %s adds must be a number of 0 or more.', 'wp-easycart' ), self::text( $choice ) ) );
						continue;
					}
					$prices[ $choice_key ] = $amount;
				}
				if ( count( $refused ) === $mark ) {
					$names = array();
					foreach ( $renames as $id => $new ) {
						foreach ( $items as $item ) {
							if ( (int) $item->optionitem_id === $id ) {
								$names[] = self::text( $item->optionitem_name ) . ' → ' . $new;
							}
						}
					}
					if ( $names ) {
						$steps['rename'] = $renames;
						$shown[]         = array(
							'part' => __( 'Rename choices', 'wp-easycart' ),
							'from' => '',
							'to'   => implode( ', ', $names ),
						);
					}
					if ( $adds ) {
						$steps['add'] = $adds;
						$shown[]      = array(
							'part' => __( 'Add choices', 'wp-easycart' ),
							'from' => '',
							'to'   => implode( ', ', $adds ),
						);
					}
					$changed = array();
					foreach ( $prices as $choice_key => $amount ) {
						$id   = $final[ $choice_key ];
						$item = null;
						foreach ( $items as $one ) {
							if ( (int) $one->optionitem_id === $id ) {
								$item = $one;
							}
						}
						$now = $item ? ( $once ? (float) $item->optionitem_price_onetime : (float) $item->optionitem_price ) : 0.0;
						if ( $item && abs( $now - $amount ) < 0.005 ) {
							continue;
						}
						$changed[ $choice_key ] = $amount;
					}
					if ( $changed ) {
						$steps['prices'] = array(
							'by'   => $changed,
							'once' => $once,
						);
						$words           = array();
						$labels          = array();
						foreach ( $items as $item ) {
							$labels[ (int) $item->optionitem_id ] = self::text( $item->optionitem_name );
						}
						foreach ( $changed as $choice_key => $amount ) {
							$id      = $final[ $choice_key ];
							$label   = isset( $renames[ $id ] ) ? $renames[ $id ] : ( $id && isset( $labels[ $id ] ) ? $labels[ $id ] : '' );
							$label   = '' !== $label ? $label : ( isset( $added[ $choice_key ] ) ? $added[ $choice_key ] : $choice_key );
							$words[] = $amount > 0 ? sprintf( '%s + %s', $label, wp_easycart_abilities::money( $amount ) ) . ( $once ? ' ' . __( 'once', 'wp-easycart' ) : '' ) : sprintf( '%s + %s', $label, wp_easycart_abilities::money( 0 ) );
						}
						$shown[] = array(
							'part' => __( 'What choices add', 'wp-easycart' ),
							'from' => implode( ', ', array_map( array( __CLASS__, 'choice_words' ), $items ) ),
							'to'   => implode( ', ', $words ),
						);
					}
				}
			}

			/* Saving it for other products, and merging the copies. */
			$share = ! empty( $in['share'] ) || ! empty( $in['merge_copies'] );
			if ( $share && $owner > 0 ) {
				if ( ! wp_easycart_product_writer::ready() ) {
					$refuse( 'share', __( 'The WP EasyCart database update has not run yet.', 'wp-easycart' ) );
				} else {
					$steps['share'] = $owner;
					$shown[]        = array(
						'part' => __( 'Save to the store’s option sets', 'wp-easycart' ),
						/* translators: %s: product title */
						'from' => sprintf( __( 'Only on %s', 'wp-easycart' ), self::text( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT title FROM ec_product WHERE product_id = %d', $owner ) ) ) ),
						'to'   => 'variation' === $kind ? __( 'Any product can use it ( options [ { "set": id } ] )', 'wp-easycart' ) : __( 'Any product can add it ( add_modifiers )', 'wp-easycart' ),
					);
				}
			}
			$copies = array();
			$left   = array();
			if ( ! empty( $in['merge_copies'] ) ) {
				if ( 'variation' === $kind ) {
					$refuse( 'merge_copies', __( 'Only modifiers and questions are merged: a variation set’s choices make each product’s variations.', 'wp-easycart' ) );
				} else {
					foreach ( self::copies( $row, $items ) as $copy ) {
						if ( $copy['match'] && count( $copies ) < self::MAX_COPIES ) {
							$copies[] = $copy;
						} else {
							$left[] = array(
								'product_id' => $copy['product_id'],
								'title'      => $copy['title'],
								'why'        => $copy['match'] ? __( 'More than one call merges; run it again.', 'wp-easycart' ) : $copy['why'],
							);
						}
					}
					if ( $copies ) {
						$steps['merge'] = wp_list_pluck( $copies, 'option_id', 'product_id' );
						$shown[]        = array(
							'part' => __( 'Use it in place of these products’ own copies', 'wp-easycart' ),
							'from' => '',
							'to'   => implode( ', ', wp_list_pluck( $copies, 'title' ) ),
						);

						$carts = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_tempcart_optionitem WHERE option_id IN ( ' . implode( ',', array_map( 'intval', wp_list_pluck( $copies, 'option_id' ) ) ) . ' )' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
						if ( $carts ) {
							/* translators: %d: carts */
							$warnings[] = sprintf( _n( '%d choice in a shopper’s cart moves to the saved modifier.', '%d choices in shoppers’ carts move to the saved modifier.', $carts, 'wp-easycart' ), $carts );
						}
					} elseif ( ! $left ) {
						$warnings[] = __( 'No other product has its own copy of it.', 'wp-easycart' );
					}
				}
			}
			$using = self::products_using( $option_id );
			if ( ( isset( $steps['rename'] ) || isset( $steps['prices'] ) || isset( $steps['add'] ) ) && count( $using ) > 1 ) {
				/* translators: %d: products */
				$warnings[] = sprintf( __( '%d products use this option set: each shows the new choices and prices.', 'wp-easycart' ), count( $using ) );
			}
			if ( 'variation' === $kind && isset( $steps['prices'] ) ) {
				$warnings[] = __( 'A variation with a price of its own keeps it: choices’ prices are added only to variations without one.', 'wp-easycart' );
			}
			if ( 'variation' === $kind && isset( $steps['add'] ) ) {
				$warnings[] = __( 'Each product using the set gets a variation for every new choice, with no stock of its own.', 'wp-easycart' );
			}
			return array(
				'row'         => $row,
				'kind'        => $kind,
				'steps'       => $steps,
				'shown'       => $shown,
				'refused'     => $refused,
				'warnings'    => $warnings,
				'copies'      => $copies,
				'left'        => $left,
				'using'       => $using,
				'fingerprint' => md5( self::signature( self::state( $option_id ) ) . wp_json_encode( $steps ) ),
			);
		}

		/**
		 * Preview-option-set-changes.
		 *
		 * @param array $in Input.
		 * @return array|WP_Error
		 */
		public static function preview( $in ) {
			$plan = self::plan( $in );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
			$data = array(
				'id'        => (int) $plan['row']->option_id,
				'name'      => self::text( $plan['row']->option_name ),
				'kind'      => $plan['kind'],
				'saved'     => 0 === (int) $plan['row']->owner_product_id,
				'changes'   => $plan['shown'],
				'products'  => array_slice( array_values( $plan['using'] ), 0, 20 ),
				'product_n' => count( $plan['using'] ),
				'merges'    => wp_list_pluck( $plan['copies'], 'title' ),
				'left'      => $plan['left'],
				'warnings'  => $plan['warnings'],
				'refused'   => $plan['refused'],
			);
			if ( ! $plan['steps'] ) {
				return wp_easycart_abilities::answer( $plan['refused'] ? __( 'Nothing can change as asked; see refused.', 'wp-easycart' ) : __( 'Nothing to change.', 'wp-easycart' ), $data );
			}
			$data['plan_id'] = wp_easycart_abilities::plan_save( 'option-set', $in, $plan['fingerprint'] );
			return wp_easycart_abilities::answer(
				/* translators: 1: option set, 2: changes */
				sprintf( __( '%1$s: %2$s. Show the store owner the changes, then call update-option-set with the plan_id.', 'wp-easycart' ), $data['name'], implode( ', ', wp_list_pluck( $plan['shown'], 'part' ) ) ),
				$data
			);
		}

		/**
		 * Update-option-set.
		 *
		 * @param array $in Input.
		 * @return array|WP_Error
		 */
		public static function update( $in ) {
			global $wpdb;
			$saved = wp_easycart_abilities::plan_get( isset( $in['plan_id'] ) ? $in['plan_id'] : '', 'option-set' );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$plan = self::plan( $saved['args'] );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
			if ( $plan['fingerprint'] !== $saved['fingerprint'] ) {
				return new WP_Error( 'wp_easycart_plan_moved', __( 'The option set changed since the preview. Run preview-option-set-changes again.', 'wp-easycart' ) );
			}
			$option_id = (int) $plan['row']->option_id;
			$steps     = $plan['steps'];
			$before    = self::state( $option_id );
			$problems  = array();

			/* Copies first, while the names still match theirs; each product's setup is kept for Undo. */
			$merged = array();
			$setups = array();
			if ( isset( $steps['share'] ) ) {
				$shared = wp_easycart_product_writer::share_set( $option_id, $steps['share'] );
				if ( is_wp_error( $shared ) ) {
					return $shared;
				}
			}
			foreach ( isset( $steps['merge'] ) ? $steps['merge'] : array() as $product_id => $copy_id ) {
				$snapshot = wp_easycart_product_writer::setup_snapshot( $product_id );
				$done     = wp_easycart_product_writer::replace_modifier( $product_id, $copy_id, $option_id );
				if ( is_wp_error( $done ) ) {
					$problems[] = self::text( $plan['using'][ $product_id ] ?? '' ) . ': ' . $done->get_error_message();
					continue;
				}
				$setups[ $product_id ] = $snapshot;
				$merged[]              = $product_id;
			}

			/* The set itself. */
			$fields = array_intersect_key( $steps, array_flip( array( 'option_name', 'option_label', 'option_cart_label', 'option_required' ) ) );
			if ( $fields ) {
				$wpdb->update( 'ec_option', $fields, array( 'option_id' => $option_id ) );
			}
			foreach ( isset( $steps['rename'] ) ? $steps['rename'] : array() as $item_id => $name ) {
				$wpdb->update( 'ec_optionitem', array( 'optionitem_name' => $name ), array( 'optionitem_id' => (int) $item_id ) );
			}
			$order = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX( optionitem_order ) FROM ec_optionitem WHERE option_id = %d', $option_id ) );
			$made  = array();
			foreach ( isset( $steps['add'] ) ? $steps['add'] : array() as $name ) {
				$wpdb->insert(
					'ec_optionitem',
					array(
						'option_id'                => $option_id,
						'optionitem_name'          => $name,
						'optionitem_order'         => ++$order,
						'optionitem_price'         => 0,
						'optionitem_price_onetime' => 0,
					)
				);
				if ( $wpdb->insert_id ) {
					$made[ self::key( $name ) ] = (int) $wpdb->insert_id;
					do_action( 'wp_easycart_optionitem_created', (int) $wpdb->insert_id, $option_id );
				}
			}
			if ( isset( $steps['prices'] ) ) {
				$ids = array();
				foreach ( self::items( $option_id ) as $item ) {
					$ids[ self::key( $item->optionitem_name ) ] = (int) $item->optionitem_id;
				}
				foreach ( $steps['prices']['by'] as $choice_key => $amount ) {
					if ( isset( $ids[ $choice_key ] ) ) {
						$column = $steps['prices']['once'] ? 'optionitem_price_onetime' : 'optionitem_price';
						$wpdb->update( 'ec_optionitem', array( $column => $amount ), array( 'optionitem_id' => $ids[ $choice_key ] ) );
					}
				}
			}
			wp_cache_delete( 'wpeasycart-option-' . $option_id, 'wpeasycart-options' );
			wp_cache_delete( 'wpeasycart-optionset-' . $option_id, 'wpeasycart-options' );
			wp_cache_delete( 'wpeasycart-optionset-optionitems-' . $option_id, 'wpeasycart-options' );
			if ( 'variation' === $plan['kind'] && $made && class_exists( 'wp_easycart_variants' ) ) {
				wp_easycart_variants::rebuild_for_options( array( $option_id ) );
			}
			do_action( 'wp_easycart_optionset_updated', $option_id );
			foreach ( array_keys( self::products_using( $option_id ) ) as $product_id ) {
				wp_easycart_product_writer::flush_cache( $product_id );
			}
			if ( class_exists( 'ec_db' ) && method_exists( 'ec_db', 'product_cache_changed' ) ) {
				ec_db::product_cache_changed();
			}

			/* Recent changes: the set first, then each merged product, so an Undo puts the products back before the set. */
			$after = self::state( $option_id );
			$name  = self::text( isset( $steps['option_name'] ) ? $steps['option_name'] : $plan['row']->option_name );
			$parts = implode( ', ', wp_list_pluck( $plan['shown'], 'part' ) );
			if ( self::signature( $before ) !== self::signature( $after ) ) {
				wp_easycart_settings_history::note(
					array(
						'kind'     => 'option_set',
						'key'      => 'option:' . $option_id,
						/* translators: %s: option set */
						'label'    => sprintf( __( '%s: option set', 'wp-easycart' ), $name ),
						'old'      => $before,
						'new'      => self::signature( $after ),
						'old_text' => __( 'As it was', 'wp-easycart' ),
						'new_text' => $parts,
					)
				);
			}
			foreach ( $setups as $product_id => $snapshot ) {
				wp_easycart_settings_history::note(
					array(
						'kind'     => 'product_setup',
						'key'      => 'product:' . $product_id . ':setup',
						/* translators: 1: product title, 2: option set */
						'label'    => sprintf( __( '%1$s: uses the saved %2$s', 'wp-easycart' ), self::text( $plan['using'][ $product_id ] ?? (string) $wpdb->get_var( $wpdb->prepare( 'SELECT title FROM ec_product WHERE product_id = %d', $product_id ) ) ), $name ),
						'old'      => $snapshot,
						'new'      => wp_easycart_product_writer::setup_signature( wp_easycart_product_writer::setup_snapshot( $product_id ) ),
						'old_text' => __( 'Its own copy', 'wp-easycart' ),
						'new_text' => $name,
					)
				);
			}
			$batch = wp_easycart_abilities::commit();
			wp_easycart_abilities::plan_drop( $saved['id'] );
			return wp_easycart_abilities::answer(
				/* translators: 1: option set, 2: what changed */
				sprintf( __( 'Changed %1$s: %2$s. Recent changes lists it with Undo.', 'wp-easycart' ), $name, $parts ) . ( $problems ? ' ' . __( 'Some products were left as they were; see problems.', 'wp-easycart' ) : '' ),
				array(
					'id'       => $option_id,
					'changed'  => $plan['shown'],
					'merged'   => count( $merged ),
					'warnings' => $plan['warnings'],
					'problems' => $problems,
					'batch'    => $batch,
				),
				array(
					__( 'Option sets', 'wp-easycart' )    => admin_url( 'admin.php?page=wp-easycart-products&subpage=option' ),
					__( 'Recent changes', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-settings&subpage=home#ecsu_history' ),
				)
			);
		}

		/* ---- Undo ---- */

		/**
		 * Put an option set back ( filter wp_easycart_settings_history_undo_option_set ): its names, label, cart name, must-choose, owner
		 * and choices' names and prices; choices added since are deleted ( a variation set's products drop their variations ). Only while
		 * nothing changed it since.
		 *
		 * @param true|WP_Error $result Result so far.
		 * @param object        $row    History row.
		 * @return true|WP_Error
		 */
		public static function undo_set( $result, $row ) {
			global $wpdb;
			if ( ! preg_match( '/^option:(\d+)$/', (string) $row->setting_key, $m ) ) {
				return $result;
			}
			$option_id = (int) $m[1];
			$old       = json_decode( (string) $row->old_value, true );
			$new       = json_decode( (string) $row->new_value, true );
			$old       = is_array( $old ) && isset( $old['v'] ) ? $old['v'] : null;
			$new       = is_array( $new ) && isset( $new['v'] ) ? (string) $new['v'] : '';
			$now       = self::state( $option_id );
			if ( ! $now ) {
				return new WP_Error( 'gone', __( 'The option set was deleted.', 'wp-easycart' ) );
			}
			if ( ! is_array( $old ) || empty( $old['option'] ) ) {
				return new WP_Error( 'none', __( 'Nothing was kept to put back.', 'wp-easycart' ) );
			}
			if ( self::signature( $now ) !== $new ) {
				return new WP_Error( 'changed', __( 'It was changed again since.', 'wp-easycart' ) );
			}
			$fields = array_diff_key( $old['option'], array_flip( array( 'option_id', 'option_type' ) ) );
			$wpdb->update( 'ec_option', $fields, array( 'option_id' => $option_id ) );
			$kept = array();
			foreach ( (array) $old['items'] as $item ) {
				$kept[ (int) $item['optionitem_id'] ] = true;
				$wpdb->update( 'ec_optionitem', array_diff_key( $item, array( 'optionitem_id' => 1 ) ), array( 'optionitem_id' => (int) $item['optionitem_id'] ) );
			}
			$gone = array();
			foreach ( (array) $now['items'] as $item ) {
				if ( ! isset( $kept[ (int) $item['optionitem_id'] ] ) ) {
					$gone[] = (int) $item['optionitem_id'];
				}
			}
			if ( $gone ) {
				$wpdb->query( 'DELETE FROM ec_optionitemimage WHERE optionitem_id IN ( ' . implode( ',', $gone ) . ' )' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
				$wpdb->query( 'DELETE FROM ec_optionitem WHERE optionitem_id IN ( ' . implode( ',', $gone ) . ' )' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
				if ( 'variation' === self::kind( (object) $old['option'] ) && class_exists( 'wp_easycart_variants' ) ) {
					wp_easycart_variants::rebuild_for_options( array( $option_id ) );
				}
			}
			wp_cache_delete( 'wpeasycart-option-' . $option_id, 'wpeasycart-options' );
			wp_cache_delete( 'wpeasycart-optionset-' . $option_id, 'wpeasycart-options' );
			wp_cache_delete( 'wpeasycart-optionset-optionitems-' . $option_id, 'wpeasycart-options' );
			do_action( 'wp_easycart_optionset_updated', $option_id );
			foreach ( array_keys( self::products_using( $option_id ) ) as $product_id ) {
				wp_easycart_product_writer::flush_cache( $product_id );
			}
			return true;
		}

		/**
		 * Note a modifier preview-product-setup made and saved to the store's option sets ( share ), so Undo deletes it once no product
		 * uses it ( noted before the product's setup row: its Undo runs after the product let go of it ).
		 *
		 * @param int    $option_id The saved modifier.
		 * @param string $name      Its name.
		 */
		public static function note_made( $option_id, $name ) {
			wp_easycart_settings_history::note(
				array(
					'kind'     => 'option_set_made',
					'key'      => 'option:' . (int) $option_id . ':made',
					/* translators: %s: modifier */
					'label'    => sprintf( __( '%s: saved modifier', 'wp-easycart' ), self::text( $name ) ),
					'old'      => null,
					'new'      => (int) $option_id,
					'old_text' => __( 'None', 'wp-easycart' ),
					'new_text' => self::text( $name ),
				)
			);
		}

		/**
		 * Delete a saved modifier a change made ( filter wp_easycart_settings_history_undo_option_set_made ), only while no product uses it.
		 *
		 * @param true|WP_Error $result Result so far.
		 * @param object        $row    History row.
		 * @return true|WP_Error
		 */
		public static function undo_made( $result, $row ) {
			global $wpdb;
			if ( ! preg_match( '/^option:(\d+):made$/', (string) $row->setting_key, $m ) ) {
				return $result;
			}
			$option_id = (int) $m[1];
			if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT option_id FROM ec_option WHERE option_id = %d', $option_id ) ) ) {
				return true;
			}
			if ( self::products_using( $option_id ) ) {
				return new WP_Error( 'used', __( 'A product uses it now.', 'wp-easycart' ) );
			}
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitem WHERE option_id = %d', $option_id ) );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_option WHERE option_id = %d', $option_id ) );
			wp_cache_delete( 'wpeasycart-option-' . $option_id, 'wpeasycart-options' );
			wp_cache_delete( 'wpeasycart-optionset-' . $option_id, 'wpeasycart-options' );
			return true;
		}
	}

endif;
