<?php
/**
 * Product forms ( 6.0.8 ): a product can carry a form from a form plugin, Gravity Forms first. The shopper fills it in on the
 * product page with the product's own options; one Add to cart sends both. Its answers and any price it adds travel with the cart
 * line to the order line, and show to the customer and to staff wherever the order shows.
 *
 * This class is the part every store has ( FREE ): the product's form ( ec_product.product_form "<provider>:<form id>",
 * product_form_settings ), the cart line's answers ( ec_tempcart_form ), the order line's form and entry ( ec_order_form ) and its
 * answers ( ec_order_field rows with orderdetail_id set, beside the checkout answers ), and the read-only display of saved answers
 * on every page, email and document, so an order keeps showing them without WP EasyCart PRO or the form plugin. Taking answers
 * is a provider's work ( wp_easycart_product_form_provider, registered through wp_easycart_product_form_providers by WP EasyCart
 * PRO ): drawing the form, checking a submission, working out its price, saving the form plugin's own entry.
 *
 * An answer, as a provider's check() gives it:
 *   rows:   list of { id, label, value ( text ), type, places ( cart | customer | packing_slip | staff ), price ( optional ),
 *           file ( "<folder>/<file>" under the customer uploads folder, optional ), personal ( 0 | 1 ) }
 *   price:  the form's total ( charged each item, once per line or not at all, by the product's settings )
 *   input:  what was posted ( the provider's own keys ), kept to save the entry and to fill the form again
 *   files:  list of "<folder>/<file>" the answer keeps
 *   title:  the form's title as the shopper saw it; hash: the form's version, for checks later
 *
 * Plan and decisions: https://claude.ai/artifact/88JknAZeS9D6Cc4dYWxZY1
 *
 * @package WP EasyCart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_product_form_provider' ) ) :

	/**
	 * A form plugin products can use ( one per plugin ). WP EasyCart PRO registers them; the methods here say "not ready", so a
	 * provider only needs what it supports.
	 *
	 * @since 6.0.8
	 */
	abstract class wp_easycart_product_form_provider {

		/**
		 * The provider's key, as kept in ec_product.product_form ( "gravityforms" ).
		 *
		 * @return string
		 */
		abstract public function slug();

		/**
		 * The form plugin's name, for the admin ( "Gravity Forms" ).
		 *
		 * @return string
		 */
		abstract public function label();

		/**
		 * Whether the form plugin is installed and active.
		 *
		 * @return bool
		 */
		public function plugin_active() {
			return false;
		}

		/**
		 * Whether products can take orders with its forms now ( the form plugin and its version, WP EasyCart PRO and its licence ).
		 *
		 * @return bool
		 */
		public function ready() {
			return false;
		}

		/**
		 * The forms a product can use: form id => title.
		 *
		 * @return array
		 */
		public function forms() {
			return array();
		}

		/**
		 * Draw the form's fields inside the product's Add to cart form ( never a form tag or submit button of its own ).
		 *
		 * @param object $product  Product row ( product_id, title, price … ).
		 * @param string $form_id  Form.
		 * @param array  $settings wp_easycart_product_forms::settings().
		 * @param string $rand     The product form's instance on the page ( '' when the template does not pass it ).
		 */
		public function render( $product, $form_id, $settings, $rand ) {
		}

		/**
		 * Check the posted answers of a product page add.
		 *
		 * @param object $product    Product row.
		 * @param string $form_id    Form.
		 * @param array  $settings   wp_easycart_product_forms::settings().
		 * @param string $session_id The shopper's cart session ( the folder its files go to ).
		 * @return array|WP_Error The answer ( see the file comment ), or why not: a WP_Error whose data may hold fields
		 *                        ( field id => message ) and html ( the fields drawn again with their errors ).
		 */
		public function check( $product, $form_id, $settings, $session_id ) {
			return new WP_Error( 'product_form_unavailable', wp_easycart_product_forms::text( 'product_form_unavailable' ) );
		}

		/**
		 * An order line was saved with a form's answers ( the provider saves its own entry here, or later ).
		 *
		 * @param object $order_form The ec_order_form row.
		 * @param int    $order_id   Order.
		 */
		public function order_line_saved( $order_form, $order_id ) {
		}

		/**
		 * The admin address of a line's entry in the form plugin, or ''.
		 *
		 * @param object $order_form The ec_order_form row.
		 * @return string
		 */
		public function entry_url( $order_form ) {
			return '';
		}

		/**
		 * Whether the provider does more than the basics ( 6.0.8, the plan's Phase 2 ): edit ( a cart line's answers changed from the
		 * product page, wp_easycart_product_forms::editing() ), staff_edit ( staff change an order line's answers ).
		 *
		 * @param string $feature Feature.
		 * @return bool
		 */
		public function supports( $feature ) {
			return false;
		}

		/**
		 * The answer fields of a form, for staff who fill an order line's answers in ( a line made without them, New order ): field
		 * id => array( label, type, places, locked ( its answer sets a price or holds a file, so staff can't type it ) ).
		 *
		 * @param string $form_id Form.
		 * @return array
		 */
		public function answer_fields( $form_id ) {
			return array();
		}
	}

endif;

if ( ! class_exists( 'wp_easycart_product_forms' ) ) :

	/**
	 * Product forms: the product's form, its answers on cart and order lines, and where they show.
	 *
	 * @since 6.0.8
	 */
	final class wp_easycart_product_forms {

		/** EC_UPGRADE_DB that brought the columns and tables. */
		const DB = 144;

		/** Where an answer can show, as the product's settings name them. */
		const PLACES = array( 'cart', 'customer', 'packing_slip', 'staff' );

		/** The surfaces ( ec_order_field.show_on keys ) each place covers on an order. The order screen shows every answer. */
		const SURFACES = array(
			'customer'     => array( 'thank_you', 'receipt', 'shipped', 'account', 'invoice' ),
			'packing_slip' => array( 'packing_slip' ),
			'staff'        => array( 'receipt_admin' ),
		);

		/** Option: whether any product has a form ( '1' | '0' ), so a store without them reads nothing more. */
		const IN_USE = 'wp_easycart_product_forms_in_use';

		/** Option: '1' once an order line kept a form's answers, so order pages of a store that never had them read nothing more. */
		const ORDERS = 'wp_easycart_product_forms_orders';

		/** WP-Cron: answers of cart lines that are gone, form rows of orders that are gone. */
		const SWEEP = 'wp_easycart_product_forms_sweep';

		/**
		 * Form plugins WP EasyCart knows ( for the admin's offer while no provider is registered ): slug => array( label, check ).
		 */
		const KNOWN = array(
			'gravityforms' => array( 'Gravity Forms', 'class:GFForms' ),
			'wpforms'      => array( 'WPForms', 'function:wpforms' ),
			'formidable'   => array( 'Formidable Forms', 'class:FrmAppHelper' ),
			'ninjaforms'   => array( 'Ninja Forms', 'class:Ninja_Forms' ),
			'fluentforms'  => array( 'Fluent Forms', 'const:FLUENTFORM' ),
			'forminator'   => array( 'Forminator', 'class:Forminator' ),
		);

		/** @var wp_easycart_product_form_provider[]|null slug => provider, read once a request. */
		private static $providers = null;

		/** @var array product_id => answer, while a product page add with answers is made. */
		private static $pending = array();

		/** @var array session id => tempcart_id => ec_tempcart_form row ( decoded ). */
		private static $cart = array();

		/** @var array tempcart_id => row, read one by one ( another session, a wallet ). */
		private static $cart_single = array();

		/** @var array order_id => orderdetail_id => ec_order_field rows of its lines. */
		private static $order_rows = array();

		/** @var array order_id => orderdetail_id => ec_order_form row. */
		private static $order_forms = array();

		/** @var array order_id => rows to add to ec_order_field ( written once the order is in, after the checkout answers ). */
		private static $queued = array();

		/** @var array product_id => array( form, settings ) or false. */
		private static $products = array();

		/** @var bool|null Whether the columns and tables are there. */
		private static $ready = null;

		/**
		 * Hooks.
		 */
		public static function init() {
			add_filter( 'wp_easycart_add_to_cart_check', array( __CLASS__, 'check_add' ), 10, 3 );
			add_filter( 'wp_easycart_add_to_cart_handled', array( __CLASS__, 'handle_edit' ), 10, 3 );
			add_filter( 'wp_easycart_cart_line_matches', array( __CLASS__, 'line_matches' ), 10, 3 );
			add_action( 'wp_easycart_cart_line_saved', array( __CLASS__, 'line_saved' ), 10, 3 );
			add_filter( 'wp_easycart_cart_item_price_adds', array( __CLASS__, 'price_adds' ), 10, 2 );
			add_action( 'wp_easycart_cartitem_post_optionitems', array( __CLASS__, 'print_cart_rows' ), 5, 1 );
			add_action( 'wp_easycart_product_details_pre_add_to_cart', array( __CLASS__, 'print_add_refusal' ), 5, 2 );
			add_action( 'wp_easycart_product_details_pre_add_to_cart', array( __CLASS__, 'print_form' ), 10, 2 );

			add_action( 'wp_easycart_order_detail_inserted', array( __CLASS__, 'order_line_inserted' ), 10, 2 );
			add_action( 'wpeasycart_order_inserted', array( __CLASS__, 'order_inserted' ), 20, 1 );
			add_action( 'shutdown', array( __CLASS__, 'flush_queued' ), 1 );

			add_filter( 'wp_easycart_success_page_lines', array( __CLASS__, 'confirmation_lines' ), 10, 2 );
			add_action( 'wp_easycart_email_receipt_optionitems', array( __CLASS__, 'print_email_rows_hook' ), 10, 2 );
			add_action( 'wp_easycart_order_detail_item_optionitems', array( __CLASS__, 'print_account_rows' ), 10, 1 );
			add_action( 'wp_easycart_print_receipt_optionitems', array( __CLASS__, 'print_document_rows' ), 10, 1 );
			add_action( 'wp_easycart_invoice_email_line_item', array( __CLASS__, 'print_invoice_email_rows' ), 10, 2 );
			add_action( 'wp_easycart_packing_slip_line_item', array( __CLASS__, 'print_packing_rows' ), 10, 2 );
			add_action( 'wp_easycart_admin_order_details_item', array( __CLASS__, 'print_admin_rows' ), 5, 1 );

			add_action( 'wp_easycart_cartitem_deleted', array( __CLASS__, 'cart_line_deleted' ), 10, 1 );
			add_action( 'wpeasycart_cartitem_deleted', array( __CLASS__, 'cart_line_deleted' ), 10, 1 );
			add_action( 'wpeasycart_session_rotated', array( __CLASS__, 'session_rotated' ), 10, 2 );
			add_action( self::SWEEP, array( __CLASS__, 'sweep' ) );
			add_action( 'admin_init', array( __CLASS__, 'schedule' ) );

			foreach ( array( 'wpeasycart_product_added', 'wpeasycart_product_updated', 'wpeasycart_product_deleted', 'wpeasycart_product_duplicated' ) as $hook ) {
				add_action( $hook, array( __CLASS__, 'forget_use' ) );
			}

			add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
			add_filter( 'wp_easycart_admin_order_history_entry', array( __CLASS__, 'history_entry' ), 5, 3 );
			add_filter( 'wp_easycart_admin_order_timeline_labels', array( __CLASS__, 'timeline_labels' ), 5, 1 );
		}

		/*
		------------------------------------------------------------------ */
		/*
		The product's form                                                 */
		/* ------------------------------------------------------------------ */

		/**
		 * Whether the 6.0.8 database upgrade ( EC_UPGRADE_DB 144 ) has run.
		 *
		 * @return bool
		 */
		public static function ready() {
			if ( null === self::$ready ) {
				self::$ready = ( (int) get_option( 'ec_option_db_new_version' ) >= self::DB );
			}
			return self::$ready;
		}

		/**
		 * Whether any product has a form ( kept in an autoloaded option, so a store without them reads nothing more ).
		 *
		 * @return bool
		 */
		public static function in_use() {
			if ( ! self::ready() ) {
				return false;
			}
			$in_use = get_option( self::IN_USE, null );
			if ( null === $in_use || false === $in_use ) {
				global $wpdb;
				$in_use = $wpdb->get_var( "SELECT product_id FROM ec_product WHERE product_form != '' LIMIT 1" ) ? '1' : '0';
				update_option( self::IN_USE, $in_use, true );
			}
			return '1' === (string) $in_use;
		}

		/**
		 * Read whether any product has a form again ( a product's form changed ). Called by the product hooks and by the
		 * providers' save.
		 */
		public static function forget_use() {
			delete_option( self::IN_USE );
			self::$products = array();
		}

		/**
		 * Whether an order line ever kept a form's answers ( an autoloaded option ): order pages, emails and exports of a store
		 * that never had them read nothing more. Products may have lost their forms since, so this is not in_use().
		 *
		 * @return bool
		 */
		public static function has_orders() {
			if ( ! self::ready() ) {
				return false;
			}
			$has = get_option( self::ORDERS, null );
			if ( null === $has || false === $has ) {
				global $wpdb;
				$has = $wpdb->get_var( 'SELECT order_form_id FROM ec_order_form LIMIT 1' ) ? '1' : '0';
				update_option( self::ORDERS, $has, true );
			}
			return '1' === (string) $has;
		}

		/**
		 * The registered providers ( filter wp_easycart_product_form_providers: slug => wp_easycart_product_form_provider ).
		 *
		 * @return wp_easycart_product_form_provider[]
		 */
		public static function providers() {
			if ( null === self::$providers ) {
				$found = array();
				/**
				 * Form plugins products can use: slug => an object extending wp_easycart_product_form_provider.
				 *
				 * @since 6.0.8
				 *
				 * @param array $providers slug => provider.
				 */
				foreach ( (array) apply_filters( 'wp_easycart_product_form_providers', array() ) as $slug => $provider ) {
					if ( $provider instanceof wp_easycart_product_form_provider && sanitize_key( $provider->slug() ) === $slug ) {
						$found[ $slug ] = $provider;
					}
				}
				self::$providers = $found;
			}
			return self::$providers;
		}

		/**
		 * One provider, or null.
		 *
		 * @param string $slug Provider key.
		 * @return wp_easycart_product_form_provider|null
		 */
		public static function provider( $slug ) {
			$providers = self::providers();
			return isset( $providers[ $slug ] ) ? $providers[ $slug ] : null;
		}

		/**
		 * Forget the registered providers ( tests, a plugin switched on in this request ).
		 */
		public static function forget_providers() {
			self::$providers = null;
		}

		/**
		 * The form plugins that are active on this site, whether or not a provider takes their forms: slug => label.
		 *
		 * @return array
		 */
		public static function active_plugins() {
			$active = array();
			foreach ( self::providers() as $slug => $provider ) {
				if ( $provider->plugin_active() ) {
					$active[ $slug ] = $provider->label();
				}
			}
			foreach ( self::KNOWN as $slug => $known ) {
				if ( isset( $active[ $slug ] ) ) {
					continue;
				}
				list( $kind, $name ) = explode( ':', $known[1], 2 );
				if ( ( 'class' === $kind && class_exists( $name, false ) ) || ( 'function' === $kind && function_exists( $name ) ) || ( 'const' === $kind && defined( $name ) ) ) {
					$active[ $slug ] = $known[0];
				}
			}
			/**
			 * The form plugins active on this site that products could use: slug => label.
			 *
			 * @since 6.0.8
			 *
			 * @param array $active slug => label.
			 */
			return (array) apply_filters( 'wp_easycart_product_form_plugins_active', $active );
		}

		/**
		 * The form plugins WP EasyCart PRO takes forms from ( the admin offers product forms only while one is active ).
		 *
		 * @return string[] Provider keys.
		 */
		public static function offered() {
			/**
			 * The form plugins WP EasyCart PRO takes forms from, for the locked Product form card.
			 *
			 * @since 6.0.8
			 *
			 * @param string[] $offered Provider keys.
			 */
			return array_values( array_unique( (array) apply_filters( 'wp_easycart_product_form_offered', array_merge( array( 'gravityforms' ), array_keys( self::providers() ) ) ) ) );
		}

		/**
		 * Split a stored product_form value into provider and form id.
		 *
		 * @param string $value "<provider>:<form id>".
		 * @return array|null array( provider, form_id ), or null for none.
		 */
		public static function parse( $value ) {
			$value = trim( (string) $value );
			if ( '' === $value || false === strpos( $value, ':' ) ) {
				return null;
			}
			list( $provider, $form_id ) = explode( ':', $value, 2 );
			$provider                   = sanitize_key( $provider );
			$form_id                    = preg_replace( '/[^A-Za-z0-9_\-]/', '', $form_id );
			return ( '' === $provider || '' === $form_id ) ? null : array( $provider, $form_id );
		}

		/**
		 * The settings a product keeps for its form, cleaned.
		 *
		 * @param string|array $raw product_form_settings ( JSON ) or an array.
		 * @return array charge each | once | none; entry placed | paid | never; notify ( bool ); fields: field id => places.
		 */
		public static function settings( $raw ) {
			$data = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
			$data = is_array( $data ) ? $data : array();
			$out  = array(
				'charge' => ( isset( $data['charge'] ) && in_array( $data['charge'], array( 'each', 'once', 'none' ), true ) ) ? $data['charge'] : 'each',
				'entry'  => ( isset( $data['entry'] ) && in_array( $data['entry'], array( 'placed', 'paid', 'never' ), true ) ) ? $data['entry'] : 'placed',
				'notify' => ! isset( $data['notify'] ) || ! empty( $data['notify'] ),
				'fields' => array(),
			);
			if ( isset( $data['fields'] ) && is_array( $data['fields'] ) ) {
				foreach ( $data['fields'] as $field_id => $places ) {
					$out['fields'][ preg_replace( '/[^A-Za-z0-9_.\-]/', '', (string) $field_id ) ] = array_values( array_intersect( self::PLACES, (array) $places ) );
				}
			}
			/**
			 * A product's product form settings, cleaned.
			 *
			 * @since 6.0.8
			 *
			 * @param array $out  The settings.
			 * @param array $data As stored.
			 */
			return (array) apply_filters( 'wp_easycart_product_form_settings', $out, $data );
		}

		/**
		 * A product's form: array( provider, form_id, settings ), or null for none. Read once per product and request.
		 *
		 * @param object|int $product Product row or object with product_form ( and product_form_settings ), or its id.
		 * @return array|null
		 */
		public static function product_form( $product ) {
			if ( ! self::ready() ) {
				return null;
			}
			$product_id = is_object( $product ) ? ( isset( $product->product_id ) ? (int) $product->product_id : 0 ) : (int) $product;
			if ( $product_id <= 0 ) {
				return null;
			}
			if ( ! array_key_exists( $product_id, self::$products ) ) {
				if ( is_object( $product ) && isset( $product->product_form ) && property_exists( $product, 'product_form_settings' ) ) {
					$value    = (string) $product->product_form;
					$settings = (string) $product->product_form_settings;
				} elseif ( ! self::in_use() ) {
					$value    = '';
					$settings = '';
				} else {
					global $wpdb;
					$row      = $wpdb->get_row( $wpdb->prepare( 'SELECT product_form, product_form_settings FROM ec_product WHERE product_id = %d', $product_id ) );
					$value    = $row ? (string) $row->product_form : '';
					$settings = $row ? (string) $row->product_form_settings : '';
				}
				$parsed                        = self::parse( $value );
				self::$products[ $product_id ] = $parsed ? array(
					'provider' => $parsed[0],
					'form_id'  => $parsed[1],
					'settings' => self::settings( $settings ),
				) : false;
			}
			return self::$products[ $product_id ] ? self::$products[ $product_id ] : null;
		}

		/**
		 * A storefront word ( language section ec_errors, or product_forms for the 6.0.8 editing words ), with its English when the
		 * store's wording has none yet.
		 *
		 * @param string $key Phrase key.
		 * @return string
		 */
		public static function text( $key ) {
			$english = array(
				'product_form_unavailable' => 'This product can\'t be ordered right now.',
				'add_to_cart_refused'      => 'This product could not be added to your cart. Please check your choices.',
				'edit_answers'             => 'Edit answers',
				'update_cart'              => 'Update cart',
				'editing_notice'           => 'You\'re changing your answers for this item in your cart. Its choices and quantity stay the same.',
				'back_to_cart'             => 'Back to cart',
				'line_gone'                => 'That item is no longer in your cart.',
				'answers_updated'          => 'Your answers were updated.',
			);
			$section = in_array( $key, array( 'product_form_unavailable', 'add_to_cart_refused' ), true ) ? 'ec_errors' : 'product_forms';
			$text    = function_exists( 'wp_easycart_language' ) ? (string) wp_easycart_language()->get_text( $section, $key ) : '';
			if ( '' === trim( wp_strip_all_tags( $text ) ) && isset( $english[ $key ] ) ) {
				$text = $english[ $key ];
			}
			return $text;
		}

		/*
		------------------------------------------------------------------ */
		/*
		The product page                                                   */
		/* ------------------------------------------------------------------ */

		/**
		 * Draw the product's form inside its Add to cart form ( wp_easycart_product_details_pre_add_to_cart ). Without a provider
		 * that takes it, the product says it can't be ordered now ( its add is refused with the same words ).
		 *
		 * @param int    $product_id Product.
		 * @param string $rand       The form's instance on the page ( 6.0.8 templates pass it ).
		 */
		public static function print_form( $product_id, $rand = '' ) {
			if ( ! self::in_use() ) {
				return;
			}
			$form = self::product_form( (int) $product_id );
			if ( ! $form ) {
				return;
			}
			$provider = self::provider( $form['provider'] );
			if ( ! $provider || ! $provider->ready() ) {
				echo '<div class="ec_details_product_form_unavailable ec_cart_error_message" style="display:block;">' . esc_html( self::text( 'product_form_unavailable' ) ) . '</div>';
				return;
			}
			global $wpdb;
			$product = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', (int) $product_id ) );
			if ( ! $product ) {
				return;
			}
			$editing = $provider->supports( 'edit' ) ? self::editing( (int) $product_id ) : null;
			echo '<div class="ec_details_product_form" data-wpec-product-form="' . esc_attr( $form['provider'] ) . '" data-product-id="' . esc_attr( (int) $product_id ) . '" data-rand-id="' . esc_attr( (string) $rand ) . '"' . ( $editing ? ' data-wpec-form-edit="' . esc_attr( (int) $editing->tempcart_id ) . '" data-wpec-form-update="' . esc_attr( self::text( 'update_cart' ) ) . '"' : '' ) . '>';
			if ( $editing ) {
				/* 6.0.8: changing a cart line's answers. The store's options, quantity and price are hidden ( ec-store.js marks the
				 * form wpec-form-editing ); the save changes the answers only ( handle_edit() ). */
				$cart_url = function_exists( 'wpeasycart_links' ) ? wpeasycart_links()->get_cart_page() : '';
				echo '<div class="ec_details_product_form_editing" role="status">' . esc_html( self::text( 'editing_notice' ) );
				if ( '' !== (string) $cart_url ) {
					echo ' <a href="' . esc_url( $cart_url ) . '">' . esc_html( self::text( 'back_to_cart' ) ) . '</a>';
				}
				echo '</div>';
				echo '<input type="hidden" name="wpec_form_line" value="' . esc_attr( (int) $editing->tempcart_id ) . '" />';
			}
			$provider->render( $product, $form['form_id'], $form['settings'], sanitize_key( (string) $rand ) );
			echo '</div>';
		}

		/**
		 * A page post refused by wp_easycart_add_to_cart_check came back here ( ?ec_add_refused=<product> ): say why, once.
		 *
		 * @param int    $product_id Product.
		 * @param string $rand       Unused.
		 */
		public static function print_add_refusal( $product_id, $rand = '' ) {
			if ( ! isset( $_GET['ec_add_refused'] ) || (int) $_GET['ec_add_refused'] !== (int) $product_id || ! isset( $GLOBALS['ec_cart_data'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which product's refusal to show.
				return;
			}
			$key     = 'wpec_add_refused_' . md5( $GLOBALS['ec_cart_data']->ec_cart_id . '|' . (int) $product_id );
			$refusal = get_transient( $key );
			if ( ! is_array( $refusal ) || empty( $refusal['message'] ) ) {
				return;
			}
			delete_transient( $key );
			echo '<div class="ec_details_add_to_cart_refused ec_cart_error_message" role="alert" style="display:block;">' . esc_html( (string) $refusal['message'] ) . '</div>';
		}

		/*
		------------------------------------------------------------------ */
		/*
		Add to cart                                                        */
		/* ------------------------------------------------------------------ */

		/**
		 * Filter wp_easycart_add_to_cart_check: a product with a form is added only with answers its provider accepts.
		 *
		 * @param true|WP_Error $answer     The answer so far.
		 * @param object        $product    Product ( ec_db::get_product() ).
		 * @param string        $session_id Cart session.
		 * @return true|WP_Error
		 */
		public static function check_add( $answer, $product, $session_id ) {
			if ( true !== $answer || ! is_object( $product ) || ! self::in_use() ) {
				return $answer;
			}
			$product_id = isset( $product->product_id ) ? (int) $product->product_id : 0;
			unset( self::$pending[ $product_id ] );
			$form = self::product_form( $product_id );
			if ( ! $form ) {
				return $answer;
			}
			$provider = self::provider( $form['provider'] );
			if ( ! $provider || ! $provider->ready() ) {
				return new WP_Error( 'product_form_unavailable', self::text( 'product_form_unavailable' ) );
			}
			$checked = $provider->check( $product, $form['form_id'], $form['settings'], (string) $session_id );
			if ( is_wp_error( $checked ) ) {
				return $checked;
			}
			if ( ! is_array( $checked ) ) {
				return new WP_Error( 'product_form_unavailable', self::text( 'product_form_unavailable' ) );
			}
			self::$pending[ $product_id ] = self::clean_answer( $checked, $form );
			return true;
		}

		/**
		 * Whether a product page add with this product's form answers is being made in this request ( ec_db::add_to_cart() lets a
		 * product with a form in only then ).
		 *
		 * @param int $product_id Product.
		 * @return bool
		 */
		public static function adding( $product_id ) {
			return isset( self::$pending[ (int) $product_id ] );
		}

		/*
		------------------------------------------------------------------ */
		/*
		Changing a cart line's answers ( 6.0.8, the plan's Phase 2 )        */
		/* ------------------------------------------------------------------ */

		/**
		 * The cart line whose answers the shopper is changing on this product's page ( ?wpec_form_line=<line>, or posted as the page
		 * saves ), or null: only a line of this cart session, of this product, whose form is still the product's form.
		 *
		 * @param int $product_id Product.
		 * @return object|null The cart line's answers ( cart_line() ).
		 */
		public static function editing( $product_id ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing -- read only here: the line must be this session's; the save checks the add to cart nonce.
			$id = 0;
			if ( isset( $_POST['wpec_form_line'] ) ) {
				$id = (int) $_POST['wpec_form_line'];
			} elseif ( isset( $_GET['wpec_form_line'] ) ) {
				$id = (int) $_GET['wpec_form_line'];
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing
			if ( $id <= 0 || (int) $product_id <= 0 ) {
				return null;
			}
			$line = self::session_line( $id );
			if ( ! $line || (int) $line->product_id !== (int) $product_id ) {
				return null;
			}
			$form = self::product_form( (int) $product_id );
			if ( ! $form || $form['provider'] !== (string) $line->provider || (string) $form['form_id'] !== (string) $line->form_id ) {
				return null;
			}
			return $line;
		}

		/**
		 * A line of the shopper's own cart ( its answers ), or null.
		 *
		 * @param int $tempcart_id Line.
		 * @return object|null
		 */
		private static function session_line( $tempcart_id ) {
			global $wpdb;
			$session_id = isset( $GLOBALS['ec_cart_data'] ) ? (string) $GLOBALS['ec_cart_data']->ec_cart_id : '';
			if ( '' === $session_id || (int) $tempcart_id <= 0 ) {
				return null;
			}
			$line = self::cart_line( (int) $tempcart_id );
			if ( ! $line || ! hash_equals( (string) $line->session_id, $session_id ) ) {
				return null;
			}
			$in_cart = $wpdb->get_var( $wpdb->prepare( 'SELECT tempcart_id FROM ec_tempcart WHERE tempcart_id = %d AND session_id = %s', (int) $tempcart_id, $session_id ) );
			return $in_cart ? $line : null;
		}

		/**
		 * Whether a cart line's answers can be changed from the product page: its provider is ready and supports it, and the product
		 * still uses that form.
		 *
		 * @param object $line Cart line ( cart_line() ).
		 * @return bool
		 */
		public static function can_edit( $line ) {
			if ( ! is_object( $line ) || empty( $line->product_id ) ) {
				return false;
			}
			$form = self::product_form( (int) $line->product_id );
			if ( ! $form || $form['provider'] !== (string) $line->provider || (string) $form['form_id'] !== (string) $line->form_id ) {
				return false;
			}
			$provider = self::provider( (string) $line->provider );
			return $provider && $provider->ready() && $provider->supports( 'edit' );
		}

		/**
		 * The product page that changes a cart line's answers.
		 *
		 * @param object $line Cart line.
		 * @return string
		 */
		public static function edit_url( $line ) {
			if ( ! is_object( $line ) || ! class_exists( 'wp_easycart_storefront_access' ) ) {
				return '';
			}
			/**
			 * The page that changes a cart line's product form answers.
			 *
			 * @since 6.0.8
			 *
			 * @param string $url  Product page with ?wpec_form_line=<line>.
			 * @param object $line The cart line's answers.
			 */
			return (string) apply_filters( 'wp_easycart_product_form_edit_url', add_query_arg( 'wpec_form_line', (int) $line->tempcart_id, wp_easycart_storefront_access::product_url( (int) $line->product_id ) ), $line );
		}

		/**
		 * Filter wp_easycart_add_to_cart_handled ( ec_cartpage::process_add_to_cart_v3(), before the store's options are read ): a
		 * product page saved while it changed a cart line's answers changes that line's answers, never its options or quantity.
		 *
		 * @param mixed  $handled    false, or what handled it.
		 * @param object $product    Product.
		 * @param string $session_id Cart session.
		 * @return mixed false ( not an edit ), the line id, or WP_Error.
		 */
		public static function handle_edit( $handled, $product, $session_id ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- process_add_to_cart_v3() verified the add to cart nonce.
			if ( false !== $handled || ! isset( $_POST['wpec_form_line'] ) || ! is_object( $product ) || ! self::in_use() ) {
				return $handled;
			}
			$product_id = isset( $product->product_id ) ? (int) $product->product_id : 0;
			$line       = self::editing( $product_id );
			if ( ! $line ) {
				return new WP_Error( 'product_form_line_gone', self::text( 'line_gone' ) );
			}
			$form     = self::product_form( $product_id );
			$provider = self::provider( $form['provider'] );
			if ( ! $provider || ! $provider->ready() || ! $provider->supports( 'edit' ) ) {
				return new WP_Error( 'product_form_unavailable', self::text( 'product_form_unavailable' ) );
			}
			$checked = $provider->check( $product, $form['form_id'], $form['settings'], (string) $session_id );
			if ( is_wp_error( $checked ) ) {
				return $checked;
			}
			if ( ! is_array( $checked ) ) {
				return new WP_Error( 'product_form_unavailable', self::text( 'product_form_unavailable' ) );
			}
			self::update_line( $line, self::clean_answer( $checked, $form ) );
			return (int) $line->tempcart_id;
		}

		/**
		 * Give a cart line new answers ( its price follows ); files the old answers kept and the new ones don't are removed.
		 *
		 * @param object $line   Cart line ( cart_line() ).
		 * @param array  $answer clean_answer().
		 */
		public static function update_line( $line, $answer ) {
			global $wpdb;
			$wpdb->update(
				'ec_tempcart_form',
				array(
					'form_title'   => $answer['title'],
					'input_values' => wp_json_encode( $answer['input'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
					'form_rows'    => wp_json_encode( $answer['rows'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
					'files'        => wp_json_encode( $answer['files'], JSON_UNESCAPED_SLASHES ),
					'price_each'   => $answer['price_each'],
					'price_once'   => $answer['price_once'],
					'signature'    => $answer['signature'],
					'form_hash'    => $answer['hash'],
				),
				array( 'tempcart_form_id' => (int) $line->tempcart_form_id ),
				array( '%s', '%s', '%s', '%s', '%f', '%f', '%s', '%s' ),
				array( '%d' )
			);
			foreach ( array_diff( (array) $line->file_list, (array) $answer['files'] ) as $file ) {
				self::delete_cart_file( (string) $file );
			}
			self::forget_cart();
			if ( class_exists( 'wp_easycart_cache' ) && method_exists( 'wp_easycart_cache', 'cart_changed' ) ) {
				wp_easycart_cache::cart_changed();
			}
			/**
			 * A cart line's product form answers changed ( the shopper changed them on the product page ).
			 *
			 * @since 6.0.8
			 *
			 * @param int    $tempcart_id Line.
			 * @param array  $answer      The new answer ( clean_answer() ).
			 * @param object $line        The line's answers before.
			 */
			do_action( 'wp_easycart_product_form_line_updated', (int) $line->tempcart_id, $answer, $line );
		}

		/**
		 * Remove a file a cart line kept, unless an order line keeps it.
		 *
		 * @param string $file "<folder>/<file>".
		 * @return bool Removed.
		 */
		private static function delete_cart_file( $file ) {
			global $wpdb;
			$file = self::clean_file( $file );
			if ( '' === $file || ! class_exists( 'wp_easycart_customer_uploads' ) || ! method_exists( 'wp_easycart_customer_uploads', 'base_dir' ) ) {
				return false;
			}
			if ( self::ready() && $wpdb->get_var( $wpdb->prepare( "SELECT order_field_id FROM ec_order_field WHERE field_type = 'file' AND field_value = %s LIMIT 1", $file ) ) ) {
				return false;
			}
			$path = trailingslashit( wp_easycart_customer_uploads::base_dir() ) . $file;
			if ( is_file( $path ) ) {
				wp_delete_file( $path );
			}
			return ! is_file( $path );
		}

		/**
		 * The answer a provider gave, cleaned and charged by the product's settings.
		 *
		 * @param array $answer Provider's answer.
		 * @param array $form   product_form().
		 * @return array
		 */
		public static function clean_answer( $answer, $form ) {
			$rows      = array();
			$has_files = false;
			foreach ( ( isset( $answer['rows'] ) && is_array( $answer['rows'] ) ) ? $answer['rows'] : array() as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$label = isset( $row['label'] ) ? wp_strip_all_tags( (string) $row['label'] ) : '';
				$value = isset( $row['value'] ) ? sanitize_textarea_field( (string) $row['value'] ) : '';
				$file  = isset( $row['file'] ) ? self::clean_file( $row['file'] ) : '';
				if ( '' === trim( $value ) && '' === $file ) {
					continue;
				}
				$id     = isset( $row['id'] ) ? preg_replace( '/[^A-Za-z0-9_.\-]/', '', (string) $row['id'] ) : (string) count( $rows );
				$places = isset( $row['places'] ) ? array_values( array_intersect( self::PLACES, (array) $row['places'] ) ) : self::PLACES;
				if ( isset( $form['settings']['fields'][ $id ] ) ) {
					$places = $form['settings']['fields'][ $id ];
				}
				if ( ! in_array( 'staff', $places, true ) ) {
					$places[] = 'staff';
				}
				$clean = array(
					'id'       => $id,
					'label'    => $label,
					'value'    => $value,
					'type'     => isset( $row['type'] ) ? sanitize_key( (string) $row['type'] ) : 'text',
					'places'   => $places,
					'personal' => empty( $row['personal'] ) ? 0 : 1,
				);
				if ( isset( $row['price'] ) && is_numeric( $row['price'] ) && 0.0 !== (float) $row['price'] && 'none' !== $form['settings']['charge'] ) {
					$clean['price'] = round( (float) $row['price'], 3 );
				}
				if ( '' !== $file ) {
					$clean['file'] = $file;
					$has_files     = true;
				}
				$rows[] = $clean;
			}
			$price = ( isset( $answer['price'] ) && is_numeric( $answer['price'] ) ) ? round( (float) $answer['price'], 3 ) : 0.0;
			$files = array();
			foreach ( ( isset( $answer['files'] ) && is_array( $answer['files'] ) ) ? $answer['files'] : array() as $file ) {
				$file = self::clean_file( $file );
				if ( '' !== $file ) {
					$files[]   = $file;
					$has_files = true;
				}
			}
			$signature = '';
			if ( ! $has_files ) {
				$values = array();
				foreach ( $rows as $row ) {
					$values[] = $row['id'] . '=' . $row['value'];
				}
				$signature = md5( $form['provider'] . ':' . $form['form_id'] . '|' . implode( "\n", $values ) . '|' . $price );
			}
			return array(
				'provider'   => $form['provider'],
				'form_id'    => $form['form_id'],
				'title'      => isset( $answer['title'] ) ? wp_strip_all_tags( (string) $answer['title'] ) : '',
				'hash'       => isset( $answer['hash'] ) ? preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $answer['hash'] ) ) : '',
				'rows'       => $rows,
				'input'      => ( isset( $answer['input'] ) && is_array( $answer['input'] ) ) ? $answer['input'] : array(),
				'files'      => array_values( array_unique( $files ) ),
				'price_each' => ( 'each' === $form['settings']['charge'] ) ? $price : 0.0,
				'price_once' => ( 'once' === $form['settings']['charge'] ) ? $price : 0.0,
				'signature'  => $signature,
			);
		}

		/**
		 * A file kept with an answer: "<folder>/<file>" under the customer uploads folder, nothing that climbs out of it.
		 *
		 * @param string $file As given.
		 * @return string '' when unusable.
		 */
		private static function clean_file( $file ) {
			$file = str_replace( '\\', '/', trim( (string) $file ) );
			if ( '' === $file || false !== strpos( $file, '..' ) || 0 === strpos( $file, '/' ) || ! preg_match( '#^[A-Za-z0-9_\-]+/[^/]+$#', $file ) ) {
				return '';
			}
			return $file;
		}

		/**
		 * Filter wp_easycart_cart_line_matches: an add with a form's answers goes into a line only with the same answers, and an
		 * answer with a file never into another line ( the store's modifier rule ).
		 *
		 * @param bool $matches     The options match.
		 * @param int  $tempcart_id A line in the cart.
		 * @param int  $product_id  Product being added.
		 * @return bool
		 */
		public static function line_matches( $matches, $tempcart_id, $product_id ) {
			if ( ! $matches || ! isset( self::$pending[ (int) $product_id ] ) ) {
				return $matches;
			}
			$pending = self::$pending[ (int) $product_id ];
			if ( '' === $pending['signature'] ) {
				return false;
			}
			$line = self::cart_line( (int) $tempcart_id );
			return $line && hash_equals( (string) $line->signature, (string) $pending['signature'] );
		}

		/**
		 * Action wp_easycart_cart_line_saved: keep the answers with the new line.
		 *
		 * @param int  $tempcart_id Line.
		 * @param int  $product_id  Product.
		 * @param bool $was_merged  The add went into a line with the same answers.
		 */
		public static function line_saved( $tempcart_id, $product_id, $was_merged ) {
			global $wpdb;
			if ( ! isset( self::$pending[ (int) $product_id ] ) ) {
				return;
			}
			$answer = self::$pending[ (int) $product_id ];
			unset( self::$pending[ (int) $product_id ] );
			if ( $was_merged || $tempcart_id <= 0 ) {
				return;
			}
			$session_id = isset( $GLOBALS['ec_cart_data'] ) ? (string) $GLOBALS['ec_cart_data']->ec_cart_id : '';
			$wpdb->replace(
				'ec_tempcart_form',
				array(
					'tempcart_id'  => (int) $tempcart_id,
					'session_id'   => $session_id,
					'product_id'   => (int) $product_id,
					'provider'     => $answer['provider'],
					'form_id'      => $answer['form_id'],
					'form_title'   => $answer['title'],
					'input_values' => wp_json_encode( $answer['input'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
					'form_rows'    => wp_json_encode( $answer['rows'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
					'files'        => wp_json_encode( $answer['files'], JSON_UNESCAPED_SLASHES ),
					'price_each'   => $answer['price_each'],
					'price_once'   => $answer['price_once'],
					'signature'    => $answer['signature'],
					'form_hash'    => $answer['hash'],
					'created_at'   => current_time( 'mysql', true ),
				),
				array( '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%f', '%f', '%s', '%s', '%s' )
			);
			unset( self::$cart[ $session_id ], self::$cart_single[ (int) $tempcart_id ] );
			/**
			 * A cart line keeps a product form's answers.
			 *
			 * @since 6.0.8
			 *
			 * @param int   $tempcart_id Line.
			 * @param array $answer      The answer ( wp_easycart_product_forms::clean_answer() ).
			 */
			do_action( 'wp_easycart_product_form_line_saved', (int) $tempcart_id, $answer );
		}

		/*
		------------------------------------------------------------------ */
		/*
		The cart                                                           */
		/* ------------------------------------------------------------------ */

		/**
		 * A cart line's answers ( an ec_tempcart_form row, rows / input / files decoded ), or null. The session's lines are read
		 * in one query.
		 *
		 * @param int $tempcart_id Line.
		 * @return object|null
		 */
		public static function cart_line( $tempcart_id ) {
			global $wpdb;
			$tempcart_id = (int) $tempcart_id;
			if ( $tempcart_id <= 0 || ! self::in_use() ) {
				return null;
			}
			$session_id = isset( $GLOBALS['ec_cart_data'] ) ? (string) $GLOBALS['ec_cart_data']->ec_cart_id : '';
			if ( '' !== $session_id && ! isset( self::$cart[ $session_id ] ) ) {
				self::$cart[ $session_id ] = array();
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_tempcart_form WHERE session_id = %s', $session_id ) ) as $row ) {
					self::$cart[ $session_id ][ (int) $row->tempcart_id ] = self::decode( $row );
				}
			}
			if ( '' !== $session_id && isset( self::$cart[ $session_id ][ $tempcart_id ] ) ) {
				return self::$cart[ $session_id ][ $tempcart_id ];
			}
			if ( ! array_key_exists( $tempcart_id, self::$cart_single ) ) {
				$row                               = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_tempcart_form WHERE tempcart_id = %d', $tempcart_id ) );
				self::$cart_single[ $tempcart_id ] = $row ? self::decode( $row ) : null;
			}
			return self::$cart_single[ $tempcart_id ];
		}

		/**
		 * Decode a stored row's JSON columns.
		 *
		 * @param object $row ec_tempcart_form or ec_order_form row.
		 * @return object
		 */
		private static function decode( $row ) {
			foreach ( array(
				'form_rows'    => 'rows',
				'input_values' => 'input',
				'files'        => 'file_list',
			) as $column => $property ) {
				$value          = isset( $row->$column ) ? json_decode( (string) $row->$column, true ) : null;
				$row->$property = is_array( $value ) ? $value : array();
			}
			return $row;
		}

		/**
		 * Forget what this request read of the cart ( tests, a line changed ).
		 */
		public static function forget_cart() {
			self::$cart        = array();
			self::$cart_single = array();
		}

		/**
		 * Filter wp_easycart_cart_item_price_adds: the line's form price.
		 *
		 * @param array  $adds     each, once.
		 * @param object $cartitem ec_cartitem.
		 * @return array
		 */
		public static function price_adds( $adds, $cartitem ) {
			if ( ! is_array( $adds ) || ! is_object( $cartitem ) || empty( $cartitem->cartitem_id ) || ! self::in_use() ) {
				return $adds;
			}
			$line = self::cart_line( (int) $cartitem->cartitem_id );
			if ( $line ) {
				$adds['each'] = ( isset( $adds['each'] ) ? (float) $adds['each'] : 0 ) + (float) $line->price_each;
				$adds['once'] = ( isset( $adds['once'] ) ? (float) $adds['once'] : 0 ) + (float) $line->price_once;
			}
			return $adds;
		}

		/**
		 * A cart line's answers shown in the cart and the checkout summary ( wp_easycart_cartitem_post_optionitems ).
		 *
		 * @param object $cartitem ec_cartitem.
		 */
		public static function print_cart_rows( $cartitem ) {
			if ( ! is_object( $cartitem ) || empty( $cartitem->cartitem_id ) || ! self::in_use() ) {
				return;
			}
			$line = self::cart_line( (int) $cartitem->cartitem_id );
			if ( ! $line ) {
				return;
			}
			$rows = array();
			foreach ( $line->rows as $row ) {
				if ( in_array( 'cart', (array) $row['places'], true ) ) {
					$rows[] = $row;
				}
			}
			/**
			 * The form answers a cart line shows in the cart and the checkout summary.
			 *
			 * @since 6.0.8
			 *
			 * @param array  $rows     Answer rows.
			 * @param object $line     The cart line's answers ( ec_tempcart_form ).
			 * @param object $cartitem ec_cartitem.
			 */
			$rows = (array) apply_filters( 'wp_easycart_product_form_cart_rows', $rows, $line, $cartitem );
			$edit = self::can_edit( $line ) ? self::edit_url( $line ) : '';
			if ( ! $rows && '' === $edit ) {
				return;
			}
			echo '<dl class="ec_cart_line_form" data-wpec-product-form="' . esc_attr( (string) $line->provider ) . '">';
			if ( '' !== $edit ) {
				/* 6.0.8: the product page with the answers filled in; Update cart changes this line's answers only. */
				$product_title = isset( $cartitem->title ) ? wp_strip_all_tags( (string) $cartitem->title ) : '';
				echo '<dd class="ec_cart_line_form_edit"><a href="' . esc_url( $edit ) . '"' . ( '' !== $product_title ? ' aria-label="' . esc_attr( self::text( 'edit_answers' ) . ': ' . $product_title ) . '"' : '' ) . '>' . esc_html( self::text( 'edit_answers' ) ) . '</a></dd>';
			}
			foreach ( $rows as $row ) {
				$value = ( isset( $row['file'] ) && '' === (string) $row['value'] ) ? wp_basename( (string) $row['file'] ) : (string) $row['value'];
				echo '<dt>' . esc_html( (string) $row['label'] ) . ': ' . esc_html( $value );
				if ( isset( $row['price'] ) && isset( $GLOBALS['currency'] ) ) {
					echo '<span class="ec_cart_line_optionitem_pricing"> (' . ( $row['price'] > 0 ? '+' : '' ) . esc_html( $GLOBALS['currency']->get_currency_display( (float) $row['price'] ) ) . ')</span>';
				}
				echo '</dt>';
			}
			echo '</dl>';
		}

		/*
		------------------------------------------------------------------ */
		/*
		Orders                                                             */
		/* ------------------------------------------------------------------ */

		/**
		 * Action wp_easycart_order_detail_inserted: the cart line's form moves to the order line. Its answers wait until the order is
		 * in ( order_inserted() ), after the checkout answers are saved.
		 *
		 * @param int    $orderdetail_id Order line.
		 * @param object $cart_item      ec_cartitem ( cartitem_id = the cart line ).
		 */
		public static function order_line_inserted( $orderdetail_id, $cart_item ) {
			global $wpdb;
			if ( ! is_object( $cart_item ) || empty( $cart_item->cartitem_id ) || ! ( $cart_item instanceof ec_cartitem ) || ! self::in_use() ) {
				return;
			}
			$line = self::cart_line( (int) $cart_item->cartitem_id );
			if ( ! $line ) {
				return;
			}
			$order_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT order_id FROM ec_orderdetail WHERE orderdetail_id = %d', (int) $orderdetail_id ) );
			if ( $order_id <= 0 ) {
				return;
			}
			$form     = self::product_form( (int) $line->product_id );
			$settings = $form ? $form['settings'] : self::settings( '' );
			$now      = current_time( 'mysql', true );
			$wpdb->insert(
				'ec_order_form',
				array(
					'order_id'       => $order_id,
					'orderdetail_id' => (int) $orderdetail_id,
					'product_id'     => (int) $line->product_id,
					'provider'       => (string) $line->provider,
					'form_id'        => (string) $line->form_id,
					'form_title'     => (string) $line->form_title,
					'entry_state'    => ( 'never' === $settings['entry'] ) ? 'none' : 'waiting',
					'input_values'   => (string) $line->input_values,
					'files'          => (string) $line->files,
					'price_each'     => (float) $line->price_each,
					'price_once'     => (float) $line->price_once,
					'created_at'     => $now,
					'modified_at'    => $now,
				),
				array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%f', '%f', '%s', '%s' )
			);
			if ( '1' !== (string) get_option( self::ORDERS ) ) {
				update_option( self::ORDERS, '1', true );
			}
			$sort = 0;
			foreach ( $line->rows as $row ) {
				$show_on = array();
				foreach ( (array) $row['places'] as $place ) {
					if ( isset( self::SURFACES[ $place ] ) ) {
						$show_on = array_merge( $show_on, self::SURFACES[ $place ] );
					}
				}
				$display = ( isset( $row['file'] ) && '' === (string) $row['value'] ) ? wp_basename( (string) $row['file'] ) : (string) $row['value'];
				if ( isset( $row['price'] ) && isset( $GLOBALS['currency'] ) ) {
					$display .= ' (' . ( $row['price'] > 0 ? '+' : '' ) . $GLOBALS['currency']->get_currency_display( (float) $row['price'] ) . ')';
				}
				self::$queued[ $order_id ][] = array(
					'order_id'          => $order_id,
					'orderdetail_id'    => (int) $orderdetail_id,
					'repeat_index'      => 0,
					'checkout_field_id' => 0,
					'field_key'         => substr( 'form:' . $line->form_id . ':' . $row['id'], 0, 64 ),
					'field_type'        => isset( $row['file'] ) ? 'file' : substr( (string) $row['type'], 0, 32 ),
					'field_label'       => (string) $row['label'],
					'field_value'       => isset( $row['file'] ) ? (string) $row['file'] : (string) $row['value'],
					'display_value'     => $display,
					'show_on'           => implode( ',', array_unique( $show_on ) ),
					'field_status'      => '',
					'is_personal'       => empty( $row['personal'] ) ? 0 : 1,
					'sort_order'        => $sort++,
					'created_date'      => $now,
					'modified_date'     => $now,
				);
			}
			unset( self::$order_rows[ $order_id ], self::$order_forms[ $order_id ] );
			$order_form = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_order_form WHERE orderdetail_id = %d', (int) $orderdetail_id ) );
			$provider   = self::provider( (string) $line->provider );
			if ( $order_form && $provider ) {
				$provider->order_line_saved( $order_form, $order_id );
			}
			/**
			 * An order line keeps a product form's answers.
			 *
			 * @since 6.0.8
			 *
			 * @param int    $orderdetail_id Order line.
			 * @param int    $order_id       Order.
			 * @param object $line           The cart line's answers ( ec_tempcart_form, decoded ).
			 */
			do_action( 'wp_easycart_product_form_order_line', (int) $orderdetail_id, $order_id, $line );
		}

		/**
		 * Action wpeasycart_order_inserted ( priority 20, after WP EasyCart PRO's checkout answers at 6 ): the order lines' answers.
		 *
		 * @param int $order_id Order.
		 */
		public static function order_inserted( $order_id ) {
			self::flush_queued( (int) $order_id );
		}

		/**
		 * Whether an order's answers are still waiting to be written ( a paid hook fired before the order's insert ended ). A provider
		 * that reads them waits too.
		 *
		 * @param int $order_id Order.
		 * @return bool
		 */
		public static function waiting( $order_id ) {
			return ! empty( self::$queued[ (int) $order_id ] );
		}

		/**
		 * Write the answers waiting for an order, or for every order this request made ( shutdown: a path that never fires
		 * wpeasycart_order_inserted ).
		 *
		 * @param int $order_id Order, or 0 for all.
		 */
		public static function flush_queued( $order_id = 0 ) {
			global $wpdb;
			$order_ids = ( (int) $order_id > 0 ) ? array( (int) $order_id ) : array_keys( self::$queued );
			foreach ( $order_ids as $id ) {
				if ( empty( self::$queued[ $id ] ) ) {
					continue;
				}
				foreach ( self::$queued[ $id ] as $row ) {
					$wpdb->insert( 'ec_order_field', $row, array( '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s' ) );
				}
				unset( self::$queued[ $id ], self::$order_rows[ $id ] );
			}
		}

		/**
		 * The answers of an order's lines: orderdetail_id => ec_order_field rows ( one query an order ).
		 *
		 * @param int $order_id Order.
		 * @return array
		 */
		public static function order_rows( $order_id ) {
			global $wpdb;
			$order_id = (int) $order_id;
			if ( $order_id <= 0 || ! self::has_orders() ) {
				return array();
			}
			if ( ! isset( self::$order_rows[ $order_id ] ) ) {
				self::$order_rows[ $order_id ] = array();
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_order_field WHERE order_id = %d AND orderdetail_id > 0 ORDER BY orderdetail_id ASC, sort_order ASC, order_field_id ASC', $order_id ) ) as $row ) {
					self::$order_rows[ $order_id ][ (int) $row->orderdetail_id ][] = $row;
				}
			}
			return self::$order_rows[ $order_id ];
		}

		/**
		 * The forms of an order's lines: orderdetail_id => ec_order_form row ( one query an order ).
		 *
		 * @param int $order_id Order.
		 * @return array
		 */
		public static function order_forms( $order_id ) {
			global $wpdb;
			$order_id = (int) $order_id;
			if ( $order_id <= 0 || ! self::has_orders() ) {
				return array();
			}
			if ( ! isset( self::$order_forms[ $order_id ] ) ) {
				self::$order_forms[ $order_id ] = array();
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_order_form WHERE order_id = %d', $order_id ) ) as $row ) {
					self::$order_forms[ $order_id ][ (int) $row->orderdetail_id ] = $row;
				}
			}
			return self::$order_forms[ $order_id ];
		}

		/**
		 * Forget what this request read of orders ( a line's answers changed ).
		 *
		 * @param int $order_id Order, or 0 for all.
		 */
		public static function forget_order( $order_id = 0 ) {
			if ( $order_id > 0 ) {
				unset( self::$order_rows[ (int) $order_id ], self::$order_forms[ (int) $order_id ] );
			} else {
				self::$order_rows  = array();
				self::$order_forms = array();
			}
		}

		/**
		 * The answers an order line shows on a surface.
		 *
		 * @param object|array $line    An order line ( orderdetail_id, order_id ).
		 * @param string       $surface thank_you | receipt | receipt_admin | shipped | account | invoice | packing_slip | admin ( every answer ).
		 * @return array List of array( label, value, type, file, staff_only ).
		 */
		public static function line_rows( $line, $surface ) {
			$line           = is_array( $line ) ? (object) $line : $line;
			$orderdetail_id = ( is_object( $line ) && isset( $line->orderdetail_id ) ) ? (int) $line->orderdetail_id : 0;
			$order_id       = ( is_object( $line ) && isset( $line->order_id ) ) ? (int) $line->order_id : 0;
			if ( $orderdetail_id <= 0 || ! self::ready() ) {
				return array();
			}
			if ( $order_id <= 0 ) {
				global $wpdb;
				$order_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT order_id FROM ec_orderdetail WHERE orderdetail_id = %d', $orderdetail_id ) );
			}
			$all  = self::order_rows( $order_id );
			$rows = array();
			foreach ( isset( $all[ $orderdetail_id ] ) ? $all[ $orderdetail_id ] : array() as $row ) {
				$show_on = array_filter( explode( ',', (string) $row->show_on ) );
				if ( 'admin' !== $surface && ! in_array( $surface, $show_on, true ) ) {
					continue;
				}
				$rows[] = array(
					'label'      => (string) $row->field_label,
					'value'      => (string) $row->display_value,
					'type'       => (string) $row->field_type,
					'file'       => ( 'file' === $row->field_type ) ? (string) $row->field_value : '',
					'staff_only' => ! array_intersect( self::SURFACES['customer'], $show_on ),
				);
			}
			/**
			 * The form answers an order line shows on a page, email or document.
			 *
			 * @since 6.0.8
			 *
			 * @param array  $rows    Answer rows ( label, value, type, file, staff_only ).
			 * @param object $line    The order line.
			 * @param string $surface Where.
			 */
			return (array) apply_filters( 'wp_easycart_product_form_rows', $rows, $line, $surface );
		}

		/**
		 * Every answer of these order lines as "Label: answer", for the orders CSV's advanced_product_options ( one query ).
		 *
		 * @param int[] $orderdetail_ids Order lines.
		 * @return array orderdetail_id => list of text.
		 */
		public static function export_options( $orderdetail_ids ) {
			global $wpdb;
			$ids = array_values( array_filter( array_map( 'intval', (array) $orderdetail_ids ) ) );
			if ( ! $ids || ! self::has_orders() ) {
				return array();
			}
			$out  = array();
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT orderdetail_id, field_label, display_value FROM ec_order_field WHERE orderdetail_id IN ( ' . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ' ) ORDER BY orderdetail_id ASC, sort_order ASC, order_field_id ASC', $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- one %d placeholder per order line.
			foreach ( (array) $rows as $row ) {
				$out[ (int) $row->orderdetail_id ][] = (string) $row->field_label . ': ' . (string) $row->display_value;
			}
			return $out;
		}

		/**
		 * The stored value of a file an order line's form took, when it is that line's ( wp_easycart_admin_order_uploads ).
		 *
		 * @param int    $orderdetail_id Order line.
		 * @param string $value          "<folder>/<file>".
		 * @return string|null
		 */
		public static function line_file( $orderdetail_id, $value ) {
			global $wpdb;
			if ( ! self::has_orders() || '' === (string) $value ) {
				return null;
			}
			$found = $wpdb->get_var( $wpdb->prepare( "SELECT field_value FROM ec_order_field WHERE orderdetail_id = %d AND field_type = 'file' AND field_value = %s LIMIT 1", (int) $orderdetail_id, (string) $value ) );
			return ( null === $found || '' === $found ) ? null : (string) $found;
		}

		/*
		------------------------------------------------------------------ */
		/*
		Changing an order line's answers ( 6.0.8, the plan's Phase 2 )      */
		/* ------------------------------------------------------------------ */

		/**
		 * Change an order line's answers as text: staff on the order screen, an edit made to the form plugin's entry, a line made
		 * without answers ( New order ). Files and answers the line has that aren't named stay as they are; '' removes an answer.
		 * A line with no form row yet gets one ( its product's form, or args form ). Written to the timeline
		 * ( order-form-answers-edited ); action wp_easycart_product_form_answers_edited lets the provider copy the change to its entry.
		 *
		 * @param int   $orderdetail_id Order line.
		 * @param array $answers        field id => text.
		 * @param array $args           source ( admin | the provider's slug | api … ), author ( name ), fields ( field id =>
		 *                              array( label, type, places ): answers the line has no row for ), form ( provider, form_id,
		 *                              title: a line without its form row ).
		 * @return array|WP_Error What changed: list of array( id, label, from, to ).
		 */
		public static function set_line_answers( $orderdetail_id, $answers, $args = array() ) {
			global $wpdb;
			if ( ! self::ready() ) {
				return new WP_Error( 'product_form_not_ready', __( 'Product forms need the WP EasyCart database update.', 'wp-easycart' ) );
			}
			$line = $wpdb->get_row( $wpdb->prepare( 'SELECT orderdetail_id, order_id, product_id FROM ec_orderdetail WHERE orderdetail_id = %d', (int) $orderdetail_id ) );
			if ( ! $line ) {
				return new WP_Error( 'product_form_no_line', __( 'That order line is not in the store.', 'wp-easycart' ) );
			}
			$order_id = (int) $line->order_id;
			$source   = isset( $args['source'] ) ? sanitize_key( (string) $args['source'] ) : 'admin';
			$forms    = self::order_forms( $order_id );
			$form_row = isset( $forms[ (int) $orderdetail_id ] ) ? $forms[ (int) $orderdetail_id ] : null;
			if ( ! $form_row ) {
				$form_row = self::add_line_form( $line, isset( $args['form'] ) && is_array( $args['form'] ) ? $args['form'] : array() );
				if ( is_wp_error( $form_row ) ) {
					return $form_row;
				}
			}
			$form_id  = (string) $form_row->form_id;
			$existing = array();
			$sort     = 0;
			$all      = self::order_rows( $order_id );
			foreach ( isset( $all[ (int) $orderdetail_id ] ) ? $all[ (int) $orderdetail_id ] : array() as $row ) {
				$prefix = 'form:' . $form_id . ':';
				if ( 0 === strpos( (string) $row->field_key, $prefix ) ) {
					$existing[ substr( (string) $row->field_key, strlen( $prefix ) ) ] = $row;
				}
				$sort = max( $sort, (int) $row->sort_order + 1 );
			}
			$fields  = ( isset( $args['fields'] ) && is_array( $args['fields'] ) ) ? $args['fields'] : array();
			$now     = current_time( 'mysql', true );
			$changes = array();
			foreach ( (array) $answers as $field_id => $value ) {
				$field_id = preg_replace( '/[^A-Za-z0-9_.\-]/', '', (string) $field_id );
				$value    = trim( sanitize_textarea_field( (string) $value ) );
				if ( '' === $field_id ) {
					continue;
				}
				$row = isset( $existing[ $field_id ] ) ? $existing[ $field_id ] : null;
				if ( $row ) {
					if ( 'file' === (string) $row->field_type || (string) $row->display_value === $value ) {
						continue;
					}
					if ( '' === $value ) {
						$wpdb->delete( 'ec_order_field', array( 'order_field_id' => (int) $row->order_field_id ), array( '%d' ) );
					} else {
						$wpdb->update(
							'ec_order_field',
							array(
								'field_value'   => $value,
								'display_value' => $value,
								'modified_date' => $now,
							),
							array( 'order_field_id' => (int) $row->order_field_id ),
							array( '%s', '%s', '%s' ),
							array( '%d' )
						);
					}
					$changes[] = array(
						'id'    => $field_id,
						'label' => (string) $row->field_label,
						'from'  => (string) $row->display_value,
						'to'    => $value,
					);
					continue;
				}
				if ( '' === $value ) {
					continue;
				}
				$meta    = isset( $fields[ $field_id ] ) && is_array( $fields[ $field_id ] ) ? $fields[ $field_id ] : array();
				$label   = isset( $meta['label'] ) ? wp_strip_all_tags( (string) $meta['label'] ) : $field_id;
				$places  = isset( $meta['places'] ) ? array_values( array_intersect( self::PLACES, (array) $meta['places'] ) ) : self::PLACES;
				$show_on = array();
				foreach ( $places as $place ) {
					if ( isset( self::SURFACES[ $place ] ) ) {
						$show_on = array_merge( $show_on, self::SURFACES[ $place ] );
					}
				}
				$wpdb->insert(
					'ec_order_field',
					array(
						'order_id'          => $order_id,
						'orderdetail_id'    => (int) $orderdetail_id,
						'repeat_index'      => 0,
						'checkout_field_id' => 0,
						'field_key'         => substr( 'form:' . $form_id . ':' . $field_id, 0, 64 ),
						'field_type'        => isset( $meta['type'] ) ? substr( sanitize_key( (string) $meta['type'] ), 0, 32 ) : 'text',
						'field_label'       => $label,
						'field_value'       => $value,
						'display_value'     => $value,
						'show_on'           => implode( ',', array_unique( $show_on ) ),
						'field_status'      => '',
						'is_personal'       => empty( $meta['personal'] ) ? 0 : 1,
						'sort_order'        => $sort++,
						'created_date'      => $now,
						'modified_date'     => $now,
					),
					array( '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
				);
				$changes[] = array(
					'id'    => $field_id,
					'label' => $label,
					'from'  => '',
					'to'    => $value,
				);
			}
			self::forget_order( $order_id );
			if ( ! $changes ) {
				return $changes;
			}
			if ( function_exists( 'wp_easycart_order_log' ) ) {
				wp_easycart_order_log(
					$order_id,
					'order-form-answers-edited',
					array(
						'orderdetail_id' => (int) $orderdetail_id,
						'source'         => $source,
						'author'         => isset( $args['author'] ) ? wp_strip_all_tags( (string) $args['author'] ) : '',
						'form_title'     => (string) $form_row->form_title,
						'changes'        => $changes,
					)
				);
			}
			if ( class_exists( 'wp_easycart_cache' ) && method_exists( 'wp_easycart_cache', 'forget_order' ) ) {
				wp_easycart_cache::forget_order( $order_id );
			}
			/**
			 * An order line's product form answers changed ( set_line_answers() ).
			 *
			 * @since 6.0.8
			 *
			 * @param int    $orderdetail_id Order line.
			 * @param int    $order_id       Order.
			 * @param array  $changes        list of array( id, label, from, to ).
			 * @param string $source         admin | the provider's slug | api …
			 */
			do_action( 'wp_easycart_product_form_answers_edited', (int) $orderdetail_id, $order_id, $changes, $source );
			return $changes;
		}

		/**
		 * Give an order line made without answers its form row ( New order ): its product's form, or the one given.
		 *
		 * @param object $line ec_orderdetail ( orderdetail_id, order_id, product_id ).
		 * @param array  $form provider, form_id, title.
		 * @return object|WP_Error The ec_order_form row.
		 */
		private static function add_line_form( $line, $form ) {
			global $wpdb;
			$current  = self::product_form( (int) $line->product_id );
			$provider = isset( $form['provider'] ) ? sanitize_key( (string) $form['provider'] ) : ( $current ? $current['provider'] : '' );
			$form_id  = isset( $form['form_id'] ) ? preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $form['form_id'] ) : ( $current ? (string) $current['form_id'] : '' );
			if ( '' === $provider || '' === $form_id ) {
				return new WP_Error( 'product_form_none', __( 'This product has no form.', 'wp-easycart' ) );
			}
			$settings = ( $current && $current['provider'] === $provider && (string) $current['form_id'] === $form_id ) ? $current['settings'] : self::settings( '' );
			$title    = isset( $form['title'] ) ? wp_strip_all_tags( (string) $form['title'] ) : '';
			$now      = current_time( 'mysql', true );
			$wpdb->insert(
				'ec_order_form',
				array(
					'order_id'       => (int) $line->order_id,
					'orderdetail_id' => (int) $line->orderdetail_id,
					'product_id'     => (int) $line->product_id,
					'provider'       => $provider,
					'form_id'        => $form_id,
					'form_title'     => $title,
					'entry_state'    => ( 'never' === $settings['entry'] ) ? 'none' : 'waiting',
					'input_values'   => '{}',
					'files'          => '[]',
					'price_each'     => 0,
					'price_once'     => 0,
					'created_at'     => $now,
					'modified_at'    => $now,
				),
				array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%f', '%f', '%s', '%s' )
			);
			if ( '1' !== (string) get_option( self::ORDERS ) ) {
				update_option( self::ORDERS, '1', true );
			}
			self::forget_order( (int) $line->order_id );
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_order_form WHERE orderdetail_id = %d', (int) $line->orderdetail_id ) );
			return $row ? $row : new WP_Error( 'product_form_save', __( 'The order line\'s form could not be saved.', 'wp-easycart' ) );
		}

		/**
		 * Filter wp_easycart_admin_order_history_entry ( WP EasyCart PRO's order timeline ): an order line's answers changed.
		 *
		 * @param array|null $entry Entry so far.
		 * @param string     $key   Order log key.
		 * @param array      $meta  Meta by key.
		 * @return array|null
		 */
		public static function history_entry( $entry, $key = '', $meta = array() ) {
			if ( null !== $entry || 'order-form-answers-edited' !== (string) $key ) {
				return $entry;
			}
			$changes = isset( $meta['changes'] ) ? json_decode( (string) $meta['changes'], true ) : array();
			$parts   = array();
			foreach ( is_array( $changes ) ? array_slice( $changes, 0, 3 ) : array() as $change ) {
				$from    = ( '' !== (string) $change['from'] ) ? (string) $change['from'] : __( 'nothing', 'wp-easycart' );
				$to      = ( '' !== (string) $change['to'] ) ? (string) $change['to'] : __( 'removed', 'wp-easycart' );
				$parts[] = (string) $change['label'] . ': ' . $from . ' → ' . $to;
			}
			if ( is_array( $changes ) && count( $changes ) > 3 ) {
				/* translators: %d: how many more answers changed. */
				$parts[] = sprintf( _n( '%d more', '%d more', count( $changes ) - 3, 'wp-easycart' ), count( $changes ) - 3 );
			}
			if ( ! empty( $meta['author'] ) ) {
				/* translators: %s: who did it. */
				$parts[] = sprintf( __( 'By %s', 'wp-easycart' ), (string) $meta['author'] );
			}
			$provider = isset( $meta['source'] ) ? self::provider( (string) $meta['source'] ) : null;
			return array(
				/* translators: %s: the form plugin's name. */
				'title'    => $provider ? sprintf( __( 'Form answers changed in %s', 'wp-easycart' ), $provider->label() ) : __( 'Form answers changed', 'wp-easycart' ),
				'subtitle' => esc_html( implode( ' · ', $parts ) ),
				'icon'     => 'dashicons-feedback',
				'category' => 'edits',
			);
		}

		/**
		 * Filter wp_easycart_admin_order_timeline_labels ( the orders list's row timeline in WP EasyCart PRO ).
		 *
		 * @param array $labels key => label.
		 * @return array
		 */
		public static function timeline_labels( $labels ) {
			$labels                              = is_array( $labels ) ? $labels : array();
			$labels['order-form-answers-edited'] = __( 'Form answers changed', 'wp-easycart' );
			return $labels;
		}

		/*
		------------------------------------------------------------------ */
		/*
		Where the answers show                                             */
		/* ------------------------------------------------------------------ */

		/**
		 * Filter wp_easycart_success_page_lines: the confirmation page's lines list their answers.
		 *
		 * @param array  $lines Lines ( id = orderdetail_id, options = text ).
		 * @param object $order Order.
		 * @return array
		 */
		public static function confirmation_lines( $lines, $order ) {
			if ( ! is_array( $lines ) || ! is_object( $order ) || empty( $order->order_id ) || ! self::ready() || ! self::order_rows( (int) $order->order_id ) ) {
				return $lines;
			}
			foreach ( $lines as $i => $line ) {
				if ( ! is_array( $line ) || empty( $line['id'] ) ) {
					continue;
				}
				foreach ( self::line_rows(
					array(
						'orderdetail_id' => (int) $line['id'],
						'order_id'       => (int) $order->order_id,
					),
					'thank_you'
				) as $row ) {
					$lines[ $i ]['options'][] = $row['label'] . ': ' . $row['value'];
				}
			}
			return $lines;
		}

		/**
		 * Rows in an email or document line ( the email design's "Label: value" rows ).
		 *
		 * @param object|array $item    The line.
		 * @param string       $surface Where.
		 */
		public static function print_email_rows( $item, $surface ) {
			if ( ! class_exists( 'wp_easycart_email_design' ) ) {
				return;
			}
			foreach ( self::line_rows( $item, $surface ) as $row ) {
				wp_easycart_email_design::option_detail( esc_html( $row['label'] ), esc_html( $row['value'] ) );
			}
		}

		/**
		 * Action wp_easycart_email_receipt_optionitems ( the receipt, refund and older invoice emails ).
		 *
		 * @param object $item     The line.
		 * @param bool   $is_admin The store's copy ( 6.0.8 templates pass it ).
		 */
		public static function print_email_rows_hook( $item, $is_admin = false ) {
			self::print_email_rows( $item, $is_admin ? 'receipt_admin' : 'receipt' );
		}

		/**
		 * Action wp_easycart_print_receipt_optionitems ( the printable receipt and the invoice PDF ).
		 *
		 * @param object|array $item The line.
		 */
		public static function print_document_rows( $item ) {
			self::print_email_rows( $item, 'invoice' );
		}

		/**
		 * Action wp_easycart_invoice_email_line_item.
		 *
		 * @param object|array         $line     The line.
		 * @param wp_easycart_document $document The document.
		 */
		public static function print_invoice_email_rows( $line, $document = null ) {
			self::print_email_rows( $line, 'invoice' );
		}

		/**
		 * Action wp_easycart_packing_slip_line_item: the answers switched on for the packing slip, while it shows options.
		 *
		 * @param object|array         $line     The line.
		 * @param wp_easycart_document $document The document.
		 */
		public static function print_packing_rows( $line, $document = null ) {
			if ( is_object( $document ) && method_exists( $document, 'show' ) && ! $document->show( 'options' ) ) {
				return;
			}
			self::print_email_rows( $line, 'packing_slip' );
		}

		/**
		 * Action wp_easycart_order_detail_item_optionitems: My Account's order page.
		 *
		 * @param object $order_item ec_orderdetail.
		 */
		public static function print_account_rows( $order_item ) {
			foreach ( self::line_rows( $order_item, 'account' ) as $row ) {
				echo '<div class="ec_account_order_details_item_display_option ec_account_line_form">' . esc_html( $row['label'] ) . ': <span class="ec_option_name">' . esc_html( $row['value'] ) . '</span></div>';
			}
		}

		/**
		 * Action wp_easycart_admin_order_details_item: the order screen's line shows every answer, files with their protected
		 * link, answers customers don't see marked, and the entry.
		 *
		 * @param object $line_item The line.
		 */
		public static function print_admin_rows( $line_item ) {
			if ( ! is_object( $line_item ) || empty( $line_item->orderdetail_id ) || ! self::ready() ) {
				return;
			}
			$rows     = self::line_rows( $line_item, 'admin' );
			$order_id = isset( $line_item->order_id ) ? (int) $line_item->order_id : 0;
			$forms    = $order_id > 0 ? self::order_forms( $order_id ) : array();
			$form     = isset( $forms[ (int) $line_item->orderdetail_id ] ) ? $forms[ (int) $line_item->orderdetail_id ] : null;
			$provider = $form ? self::provider( (string) $form->provider ) : null;
			$title    = $form ? (string) $form->form_title : '';
			$slug     = $form ? (string) $form->provider : '';
			if ( ! $form ) {
				/* 6.0.8: a line made without answers ( New order ) whose product has a form staff can fill in. */
				$product_form = ( ! empty( $line_item->product_id ) && self::in_use() ) ? self::product_form( (int) $line_item->product_id ) : null;
				$provider     = $product_form ? self::provider( $product_form['provider'] ) : null;
				if ( ! $rows && ! ( $provider && $provider->supports( 'staff_edit' ) ) ) {
					return;
				}
				if ( $product_form && $provider ) {
					$slug  = $product_form['provider'];
					$names = $provider->forms();
					$title = isset( $names[ (string) $product_form['form_id'] ] ) ? (string) $names[ (string) $product_form['form_id'] ] : '';
				}
			}
			echo '<div class="ecodv2-item-form" id="' . esc_attr( 'ecodv2_item_form_' . (int) $line_item->orderdetail_id ) . '" data-orderdetail-id="' . esc_attr( (int) $line_item->orderdetail_id ) . '" data-wpec-product-form="' . esc_attr( $slug ) . '">';
			if ( ! $form ) {
				echo '<div class="ecodv2-item-form-head"><span class="ecodv2-item-form-title">' . esc_html( '' !== $title ? $title : __( 'Product form', 'wp-easycart' ) ) . '</span></div>';
				if ( ! $rows ) {
					echo '<div class="ecodv2-item-form-empty">' . esc_html__( 'No answers yet.', 'wp-easycart' ) . '</div>';
				}
			}
			if ( $form ) {
				$entry_url = $provider ? $provider->entry_url( $form ) : '';
				echo '<div class="ecodv2-item-form-head"><span class="ecodv2-item-form-title">' . esc_html( '' !== (string) $form->form_title ? (string) $form->form_title : __( 'Product form', 'wp-easycart' ) ) . '</span>';
				if ( '' !== (string) $form->entry_id ) {
					/* translators: %s: the form plugin's entry number. */
					$entry_text = sprintf( __( 'Entry #%s', 'wp-easycart' ), (string) $form->entry_id );
					echo ' <span class="ecodv2-item-form-entry">' . ( '' !== $entry_url ? '<a href="' . esc_url( $entry_url ) . '" target="_blank">' . esc_html( $entry_text ) . '</a>' : esc_html( $entry_text ) ) . '</span>';
				}
				echo '</div>';
			}
			foreach ( $rows as $row ) {
				echo '<div class="ec_details_option_label">' . esc_html( $row['label'] ) . ':</div> ';
				echo '<div class="ec_details_option_value">';
				if ( '' !== $row['file'] && class_exists( 'wp_easycart_admin_order_uploads' ) ) {
					$name = '' !== (string) $row['value'] ? (string) $row['value'] : wp_basename( $row['file'] );
					if ( wp_easycart_admin_order_uploads::file_available( $row['file'] ) ) {
						echo '<a href="' . esc_url( wp_easycart_admin_order_uploads::url( (int) $line_item->orderdetail_id, $row['file'] ) ) . '" target="_blank" title="' . esc_attr( $name ) . '">' . esc_html__( 'Download File', 'wp-easycart' ) . '</a> <span class="ec_details_option_filename">(' . esc_html( $name ) . ')</span>';
					} else {
						echo '<span class="ecodv2-file-missing"><span class="dashicons dashicons-warning"></span>' . esc_html__( 'File not received', 'wp-easycart' ) . '</span> <span class="ec_details_option_filename">(' . esc_html( $name ) . ')</span>';
					}
				} else {
					echo esc_html( $row['value'] );
				}
				if ( $row['staff_only'] ) {
					echo ' <span class="ecodv2-item-form-staff" title="' . esc_attr__( 'Customers don\'t see this answer.', 'wp-easycart' ) . '">' . esc_html__( 'Staff only', 'wp-easycart' ) . '</span>';
				}
				echo '</div>';
			}
			/**
			 * The order screen's form answers of a line: WP EasyCart PRO adds Edit answers here ( 6.0.8 ).
			 *
			 * @since 6.0.8
			 *
			 * @param object      $line_item The line.
			 * @param object|null $form      Its ec_order_form row ( null for a line made without answers ).
			 * @param array       $rows      Its answers ( line_rows() ).
			 */
			do_action( 'wp_easycart_product_form_admin_line', $line_item, $form, $rows );
			echo '</div>';
		}

		/**
		 * The order screen's form answers of a line, drawn again ( after staff changed them ).
		 *
		 * @param int $orderdetail_id Order line.
		 * @return string
		 */
		public static function admin_rows_html( $orderdetail_id ) {
			global $wpdb;
			$line = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_orderdetail WHERE orderdetail_id = %d', (int) $orderdetail_id ) );
			if ( ! $line ) {
				return '';
			}
			self::forget_order( (int) $line->order_id );
			ob_start();
			self::print_admin_rows( $line );
			return (string) ob_get_clean();
		}

		/*
		------------------------------------------------------------------ */
		/*
		Lines that go away                                                 */
		/* ------------------------------------------------------------------ */

		/**
		 * A cart line was removed ( wp_easycart_cartitem_deleted passes its id, wpeasycart_cartitem_deleted an id or the row ).
		 * Its files stay until the sweep: an order made from the cart keeps them.
		 *
		 * @param int|object $line Line id or ec_tempcart row.
		 */
		public static function cart_line_deleted( $line ) {
			global $wpdb;
			$tempcart_id = is_object( $line ) ? ( isset( $line->tempcart_id ) ? (int) $line->tempcart_id : 0 ) : (int) $line;
			if ( $tempcart_id <= 0 || ! self::in_use() ) {
				return;
			}
			$wpdb->delete( 'ec_tempcart_form', array( 'tempcart_id' => $tempcart_id ), array( '%d' ) );
			self::forget_cart();
		}

		/**
		 * The cart moved to a new session ( sign in ): its answers and their files' folder go with it ( the customer uploads class
		 * moves the folder ).
		 *
		 * @param string $old_id Old session.
		 * @param string $new_id New session.
		 */
		public static function session_rotated( $old_id, $new_id ) {
			global $wpdb;
			if ( ! self::in_use() || '' === (string) $old_id || '' === (string) $new_id || $old_id === $new_id ) {
				return;
			}
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT tempcart_form_id, form_rows, files FROM ec_tempcart_form WHERE session_id = %s', $old_id ) ) as $row ) {
				$wpdb->update(
					'ec_tempcart_form',
					array(
						'session_id' => $new_id,
						'form_rows'  => self::move_folder( (string) $row->form_rows, $old_id, $new_id ),
						'files'      => self::move_folder( (string) $row->files, $old_id, $new_id ),
					),
					array( 'tempcart_form_id' => (int) $row->tempcart_form_id ),
					array( '%s', '%s', '%s' ),
					array( '%d' )
				);
			}
			self::forget_cart();
		}

		/**
		 * Point the files in a JSON list of rows or files at the new session's folder.
		 *
		 * @param string $json   Stored JSON.
		 * @param string $old_id Old folder.
		 * @param string $new_id New folder.
		 * @return string
		 */
		private static function move_folder( $json, $old_id, $new_id ) {
			$data = json_decode( $json, true );
			if ( ! is_array( $data ) ) {
				return $json;
			}
			foreach ( $data as $i => $item ) {
				if ( is_string( $item ) && 0 === strpos( $item, $old_id . '/' ) ) {
					$data[ $i ] = $new_id . '/' . substr( $item, strlen( $old_id ) + 1 );
				} elseif ( is_array( $item ) && isset( $item['file'] ) && 0 === strpos( (string) $item['file'], $old_id . '/' ) ) {
					$data[ $i ]['file'] = $new_id . '/' . substr( (string) $item['file'], strlen( $old_id ) + 1 );
				}
			}
			return wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}

		/**
		 * Schedule the daily sweep while products have forms ( admin_init ).
		 */
		public static function schedule() {
			if ( self::in_use() && function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( self::SWEEP ) ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::SWEEP );
			}
		}

		/**
		 * Daily: answers of cart lines that are gone ( and their files, unless an order keeps them ), form rows of orders that are
		 * gone, and whether products still have forms.
		 *
		 * @return array removed ( cart answers ), files, orders.
		 */
		public static function sweep() {
			global $wpdb;
			$done = array(
				'removed' => 0,
				'files'   => 0,
				'orders'  => 0,
			);
			if ( ! self::ready() ) {
				return $done;
			}
			$stale = (array) $wpdb->get_results( 'SELECT f.tempcart_form_id, f.files FROM ec_tempcart_form f LEFT JOIN ec_tempcart t ON t.tempcart_id = f.tempcart_id WHERE t.tempcart_id IS NULL LIMIT 500' );
			foreach ( $stale as $row ) {
				foreach ( (array) json_decode( (string) $row->files, true ) as $file ) {
					$file = self::clean_file( $file );
					if ( '' === $file || $wpdb->get_var( $wpdb->prepare( "SELECT order_field_id FROM ec_order_field WHERE field_type = 'file' AND field_value = %s LIMIT 1", $file ) ) ) {
						continue;
					}
					if ( class_exists( 'wp_easycart_customer_uploads' ) && method_exists( 'wp_easycart_customer_uploads', 'base_dir' ) ) {
						$path = trailingslashit( wp_easycart_customer_uploads::base_dir() ) . $file;
						if ( is_file( $path ) ) {
							wp_delete_file( $path );
							if ( ! is_file( $path ) ) {
								++$done['files'];
							}
						}
					}
				}
				$done['removed'] += (int) $wpdb->delete( 'ec_tempcart_form', array( 'tempcart_form_id' => (int) $row->tempcart_form_id ), array( '%d' ) );
			}
			$gone = (array) $wpdb->get_col( 'SELECT DISTINCT f.order_id FROM ec_order_form f LEFT JOIN ec_order o ON o.order_id = f.order_id WHERE o.order_id IS NULL LIMIT 200' );
			foreach ( $gone as $order_id ) {
				$wpdb->delete( 'ec_order_form', array( 'order_id' => (int) $order_id ), array( '%d' ) );
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_order_field WHERE order_id = %d AND orderdetail_id > 0', (int) $order_id ) );
				++$done['orders'];
			}
			self::forget_use();
			self::forget_cart();
			self::forget_order();
			return $done;
		}

		/*
		------------------------------------------------------------------ */
		/*
		Personal data                                                      */
		/* ------------------------------------------------------------------ */

		/**
		 * Filter wp_privacy_personal_data_exporters ( the eraser of checkout answers also clears product form answers marked
		 * personal: they are rows of the same table ).
		 *
		 * @param array $exporters Exporters.
		 * @return array
		 */
		public static function register_exporter( $exporters ) {
			$exporters['wp-easycart-product-forms'] = array(
				'exporter_friendly_name' => __( 'WP EasyCart product form answers', 'wp-easycart' ),
				'callback'               => array( __CLASS__, 'export_personal_data' ),
			);
			return $exporters;
		}

		/**
		 * A person's product form answers, by order line.
		 *
		 * @param string $email Email address.
		 * @param int    $page  Page ( 50 orders each ).
		 * @return array
		 */
		public static function export_personal_data( $email, $page = 1 ) {
			global $wpdb;
			$data = array();
			$per  = 50;
			$page = max( 1, (int) $page );
			if ( ! self::ready() || ! is_email( $email ) ) {
				return array(
					'data' => $data,
					'done' => true,
				);
			}
			$orders = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT ec_order_field.order_id FROM ec_order_field INNER JOIN ec_order ON ec_order.order_id = ec_order_field.order_id WHERE ec_order.user_email = %s AND ec_order_field.orderdetail_id > 0 ORDER BY ec_order_field.order_id ASC LIMIT %d OFFSET %d', $email, $per, ( $page - 1 ) * $per ) );
			foreach ( $orders as $order_id ) {
				foreach ( self::order_rows( (int) $order_id ) as $orderdetail_id => $rows ) {
					$items = array(
						array(
							'name'  => __( 'Order number', 'wp-easycart' ),
							'value' => (int) $order_id,
						),
					);
					foreach ( $rows as $row ) {
						$items[] = array(
							'name'  => (string) $row->field_label,
							'value' => (string) $row->display_value,
						);
					}
					$data[] = array(
						'group_id'    => 'wp-easycart-product-forms',
						'group_label' => __( 'Product form answers', 'wp-easycart' ),
						'item_id'     => 'wpec-orderdetail-' . (int) $orderdetail_id,
						'data'        => $items,
					);
				}
			}
			return array(
				'data' => $data,
				'done' => count( $orders ) < $per,
			);
		}
	}

	wp_easycart_product_forms::init();

endif;
