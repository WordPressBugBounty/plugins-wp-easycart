<?php
/**
 * WP EasyCart — abilities for AI assistants ( 6.0.7; plan and D1–D19: https://claude.ai/artifact/19GdUHzi7wXAir4tnSvPbm ).
 *
 * What a store owner's own assistant ( Claude, ChatGPT, Cursor … ) can do in the store, registered through WordPress's Abilities
 * API ( core since 6.9 ) and, when the MCP Adapter plugin is active, served as the store's own MCP server at
 * /wp-json/wp-easycart/mcp: one tool per ability with its title and its read-only or change hint, and a few prompts.
 *
 * Every ability calls the code the admin screens call ( the guided setup's areas, the tax recommendation, the shipping ways,
 * the product builder, the settings engine, the order screen's ship(), Reports ), so an assistant and a person get the same
 * answers and the same rules. Changes to settings, tax and shipping are previewed first: the preview answers the changes and a
 * plan_id, kept for 30 minutes for that user, and the apply ability takes only a plan_id that still matches. Every change is
 * listed in Recent changes ( source assistant ) with Undo where it exists, and every call in the assistant activity log.
 *
 * Guardrails ( D3, D8 ): reads need "Let AI assistants read the store" ( on ), changes need "Let AI assistants make changes"
 * ( off until the store switches it on, in Settings › AI assistants ); payment keys and connections, refunds, mark
 * paid, cancellations, deletes, license changes and customer data exports are never offered: their answers are links for the
 * store owner. The abilities run in REST and WP-CLI requests, where wp-admin's code is not loaded, so load_admin() loads it as
 * an admin-ajax request would.
 *
 * Nothing here loads on WordPress before 6.9 ( no wp_register_ability() ), and the MCP server only with the MCP Adapter plugin.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_abilities' ) ) :

	/**
	 * Registers WP EasyCart's abilities for AI assistants and the store's MCP server.
	 */
	class wp_easycart_abilities {

		/** Ability namespace ( wp-easycart/<name> ). */
		const NS = 'wp-easycart';

		/** "Let AI assistants read the store" ( '1' unless switched off ). */
		const READ_OPTION = 'ec_option_ai_assistants_read';

		/** "Let AI assistants make changes" ( '0' until the store switches it on, D3 ). */
		const CHANGE_OPTION = 'ec_option_ai_assistants_change';

		/** The assistant activity log ( autoload off ). */
		const LOG_OPTION = 'wp_easycart_ai_activity';

		/** Calls kept in the log. */
		const LOG_MAX = 300;

		/** Days a call is kept in the log. */
		const LOG_DAYS = 30;

		/** How long a preview's plan can be applied. */
		const PLAN_SECONDS = 1800;

		/** The MCP server's id and route ( /wp-json/wp-easycart/mcp ). */
		const SERVER = 'wp-easycart';

		/** The settings history source of every change an assistant makes. */
		const SOURCE = 'assistant';

		/**
		 * Abilities built once a request.
		 *
		 * @var array|null
		 */
		private static $definitions = null;

		/**
		 * The ability of ours running now, or ''.
		 *
		 * @var string
		 */
		public static $running = '';

		/**
		 * Hook the abilities in ( WordPress 6.9+ ).
		 */
		public static function init() {
			if ( ! self::ready() ) {
				return;
			}
			add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_categories' ) );
			add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
			add_action( 'wp_after_execute_ability', array( __CLASS__, 'log_call' ), 10, 3 );
			add_action( 'mcp_adapter_init', array( __CLASS__, 'register_server' ) );
			add_action( 'rest_api_init', array( __CLASS__, 'register_check_route' ) );
		}

		/**
		 * GET /wp-json/wp-easycart/v1/assistant-check: whether this request's Authorization header reached PHP. Settings ›
		 * Settings › AI assistants asks it with a made-up user ( wp_easycart_admin_ai_assistants::header_check() ); it says
		 * nothing else.
		 */
		public static function register_check_route() {
			register_rest_route(
				self::SERVER . '/v1',
				'/assistant-check',
				array(
					'methods'             => 'GET',
					'permission_callback' => '__return_true',
					'callback'            => function () {
						return array( 'header' => ! empty( $_SERVER['HTTP_AUTHORIZATION'] ) || ! empty( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) || ! empty( $_SERVER['PHP_AUTH_USER'] ) );
					},
				)
			);
		}

		/** The Abilities API is there ( WordPress 6.9+ ). */
		public static function ready() {
			return function_exists( 'wp_register_ability' ) && function_exists( 'wp_register_ability_category' );
		}

		/** The MCP Adapter plugin is active. */
		public static function adapter_active() {
			return class_exists( 'WP\MCP\Core\McpAdapter' );
		}

		/** Assistants may read the store. */
		public static function reads_on() {
			return '0' !== (string) get_option( self::READ_OPTION, '1' );
		}

		/** Assistants may make changes ( D3 ). */
		public static function changes_on() {
			return self::reads_on() && '1' === (string) get_option( self::CHANGE_OPTION, '0' );
		}

		/** The store's MCP server address. */
		public static function server_url() {
			return rest_url( self::SERVER . '/mcp' );
		}

		/**
		 * How many tools the store offers assistants ( every ability but the prompts ). An assistant that lists fewer kept the
		 * list from before an update: claude.ai keeps a connector's tools until a new chat, or until it is removed and added again.
		 *
		 * @return int
		 */
		public static function tool_count() {
			$count = 0;
			foreach ( self::definitions() as $def ) {
				if ( 'prompt' !== ( isset( $def['kind'] ) ? $def['kind'] : '' ) ) {
					++$count;
				}
			}
			return $count;
		}

		/**
		 * The words that tell an assistant its tool list may be out of date.
		 *
		 * @return string
		 */
		public static function tool_list_note() {
			/* translators: 1: number of tools, 2: WP EasyCart version */
			return sprintf( __( 'This store offers %1$d tools ( WP EasyCart %2$s ). If your list of WP EasyCart tools is shorter, the store was updated since you connected: ask the store owner to start a new chat, or to remove the connector and add it again.', 'wp-easycart' ), self::tool_count(), defined( 'EC_CURRENT_VERSION' ) ? str_replace( '_', '.', EC_CURRENT_VERSION ) : '6.0.7' );
		}

		/* ---- Registration ---- */

		/** The categories ( wp-easycart-setup … ). */
		public static function categories() {
			return array(
				'wp-easycart-setup'     => array(
					'label'       => __( 'Store setup', 'wp-easycart' ),
					'description' => __( 'Set up a WP EasyCart store: location, tax, shipping, products, policies and settings.', 'wp-easycart' ),
				),
				'wp-easycart-orders'    => array(
					'label'       => __( 'Store orders', 'wp-easycart' ),
					'description' => __( 'Find orders, see what needs shipping, add tracking, mark orders delivered and prepare returns.', 'wp-easycart' ),
				),
				'wp-easycart-catalog'   => array(
					'label'       => __( 'Store catalog', 'wp-easycart' ),
					'description' => __( 'Find and change products, and bring products across from another store.', 'wp-easycart' ),
				),
				'wp-easycart-marketing' => array(
					'label'       => __( 'Store marketing', 'wp-easycart' ),
					'description' => __( 'Offers and codes, cart reminders, review requests and email marketing.', 'wp-easycart' ),
				),
				'wp-easycart-site'      => array(
					'label'       => __( 'Site look', 'wp-easycart' ),
					'description' => __( 'The whole site beyond the store: colors, fonts, widths, title, logo, icon, pages, the menu and footer.', 'wp-easycart' ),
				),
				'wp-easycart-reports'   => array(
					'label'       => __( 'Store reports', 'wp-easycart' ),
					'description' => __( 'Sales, what changed in the store, recent changes and ideas to grow.', 'wp-easycart' ),
				),
			);
		}

		/**
		 * Register the categories ( wp_abilities_api_categories_init ).
		 */
		public static function register_categories() {
			foreach ( self::categories() as $slug => $args ) {
				wp_register_ability_category( $slug, $args );
			}
		}

		/**
		 * Every ability: name ( without the namespace ) => label, description, category, kind ( read | preview | change | prompt ),
		 * caps ( any one is enough; manage_options always is ), input ( JSON Schema properties ), required, callback, idempotent,
		 * ask ( Claude asks the store owner before every call: running the store, D19 ).
		 *
		 * @return array
		 */
		public static function definitions() {
			if ( null !== self::$definitions ) {
				return self::$definitions;
			}
			$defs = array_merge(
				wp_easycart_abilities_setup::definitions(),
				wp_easycart_abilities_store::definitions(),
				wp_easycart_abilities_orders::definitions(),
				wp_easycart_abilities_shipping::definitions(),
				wp_easycart_abilities_returns::definitions(),
				wp_easycart_abilities_catalog::definitions(),
				wp_easycart_abilities_products::definitions(),
				class_exists( 'wp_easycart_abilities_media' ) ? wp_easycart_abilities_media::definitions() : array(),
				wp_easycart_abilities_marketing::definitions(),
				wp_easycart_abilities_site::definitions(),
				class_exists( 'wp_easycart_abilities_option_sets' ) ? wp_easycart_abilities_option_sets::definitions() : array(),
				self::prompts()
			);
			/**
			 * The abilities WP EasyCart registers for AI assistants. WP EasyCart PRO and extensions add theirs here ( names without
			 * the wp-easycart/ namespace ). Never rename one: assistants and saved permissions know them by name.
			 *
			 * @since 6.0.7
			 * @param array $defs Definitions.
			 */
			self::$definitions = (array) apply_filters( 'wp_easycart_abilities', $defs );
			return self::$definitions;
		}

		/** Register every ability ( wp_abilities_api_init ). */
		public static function register() {
			foreach ( self::definitions() as $name => $def ) {
				$def  = self::normalize( $name, $def );
				$args = array(
					'label'               => $def['label'],
					'description'         => $def['description'],
					'category'            => $def['category'],
					'input_schema'        => self::input_schema( $def ),
					'output_schema'       => array( 'type' => 'object' ),
					'permission_callback' => function () use ( $def ) {
						return wp_easycart_abilities::permission( $def );
					},
					'execute_callback'    => function ( $input = array() ) use ( $def ) {
						return wp_easycart_abilities::execute( $def, $input );
					},
					'meta'                => self::meta( $def ),
				);
				wp_register_ability( self::NS . '/' . $name, $args );
			}
		}

		/**
		 * A definition with every key.
		 *
		 * @param string $name Name.
		 * @param array  $def  Definition.
		 * @return array
		 */
		public static function normalize( $name, $def ) {
			$def         = wp_parse_args(
				(array) $def,
				array(
					'label'       => $name,
					'description' => '',
					'category'    => 'wp-easycart-setup',
					'kind'        => 'read',
					'caps'        => array(),
					'input'       => array(),
					'required'    => array(),
					'callback'    => null,
					'idempotent'  => false,
					'ask'         => false,
				)
			);
			$def['name'] = $name;
			return $def;
		}

		/**
		 * The input schema: an object of the definition's properties ( an empty input is fine unless something is required ).
		 *
		 * @param array $def Definition.
		 * @return array
		 */
		private static function input_schema( $def ) {
			/* No empty properties list: it would reach MCP clients as [] where JSON Schema wants an object ( the adapter adds {} ). */
			$schema = array( 'type' => 'object' );
			if ( $def['input'] ) {
				$schema['properties']           = $def['input'];
				$schema['additionalProperties'] = false;
			}
			if ( $def['required'] ) {
				$schema['required'] = array_values( $def['required'] );
			} else {
				$schema['default'] = array();
			}
			return $schema;
		}

		/**
		 * The ability's meta: every annotation set by hand ( WordPress reads a missing destructive as true ), public for REST and MCP,
		 * and for MCP the tool or prompt type and Claude's ask-every-time flag ( D19 ).
		 *
		 * @param array $def Definition.
		 * @return array
		 */
		private static function meta( $def ) {
			$change = 'change' === $def['kind'];
			$mcp    = array(
				'public' => true,
				'type'   => 'prompt' === $def['kind'] ? 'prompt' : 'tool',
			);
			if ( $change && $def['ask'] ) {
				$mcp['_meta'] = array( 'anthropic/requiresUserInteraction' => true );
			}
			return array(
				'annotations'  => array(
					'readonly'    => ! $change,
					'destructive' => false,
					'idempotent'  => $change ? (bool) $def['idempotent'] : true,
				),
				'show_in_rest' => true,
				'public'       => true,
				'mcp'          => $mcp,
			);
		}

		/* ---- Permission and execution ---- */

		/**
		 * Whether the current user may run an ability now: a store user with one of its capabilities, reads switched on, and for a
		 * change, changes switched on.
		 *
		 * @param array $def Definition.
		 * @return true|WP_Error
		 */
		public static function permission( $def ) {
			if ( ! is_user_logged_in() ) {
				return new WP_Error( 'wp_easycart_ability_signed_out', __( 'Sign in to WordPress first: WP EasyCart answers assistants signed in as a store user ( an application password ).', 'wp-easycart' ), array( 'status' => 401 ) );
			}
			if ( ! self::reads_on() ) {
				return new WP_Error( 'wp_easycart_ability_off', __( 'This store has switched AI assistants off ( Settings › AI assistants ).', 'wp-easycart' ), array( 'status' => 403 ) );
			}
			if ( ! self::can( $def['caps'] ) ) {
				return new WP_Error( 'wp_easycart_ability_cap', __( 'The WordPress user the assistant signs in as can’t do that in WP EasyCart.', 'wp-easycart' ), array( 'status' => 403 ) );
			}
			/* 6.0.7: a tool that changes WordPress itself ( the theme's styles and template parts, menus, pages ) also needs the
			   WordPress capabilities WordPress asks for there, every one of them: a WP EasyCart Store Manager has wpec_settings but
			   not edit_theme_options. */
			$missing = self::missing_wp_caps( $def );
			if ( $missing ) {
				return new WP_Error(
					'wp_easycart_ability_wp_cap',
					/* translators: %s: WordPress capability names, such as edit_theme_options */
					sprintf( __( 'The WordPress user the assistant signs in as can’t make this change in WordPress itself ( it needs: %s ). Ask a site administrator to make it, or connect the assistant as one.', 'wp-easycart' ), implode( ', ', $missing ) ),
					array( 'status' => 403 )
				);
			}
			if ( 'change' === $def['kind'] && ! self::changes_on() ) {
				return new WP_Error(
					'wp_easycart_ability_changes_off',
					/* translators: %s: the address of the AI assistants settings */
					sprintf( __( 'This store doesn’t let AI assistants make changes yet. The store owner can switch "Let AI assistants make changes" on here: %s', 'wp-easycart' ), self::settings_url() ),
					array(
						'status' => 403,
						'url'    => self::settings_url(),
					)
				);
			}
			return true;
		}

		/**
		 * The WordPress capabilities a definition's wp_caps lists that the current user lacks ( every one is needed; manage_options
		 * does not stand in for them ).
		 *
		 * @since 6.0.7
		 * @param array $def A definition.
		 * @return string[]
		 */
		public static function missing_wp_caps( $def ) {
			$missing = array();
			foreach ( ( isset( $def['wp_caps'] ) ? (array) $def['wp_caps'] : array() ) as $cap ) {
				if ( ! current_user_can( $cap ) ) {
					$missing[] = (string) $cap;
				}
			}
			return $missing;
		}

		/**
		 * Whether the current user has any of the capabilities ( manage_options always counts ).
		 *
		 * @param array $caps Capabilities.
		 * @return bool
		 */
		public static function can( $caps ) {
			if ( current_user_can( 'manage_options' ) ) {
				return true;
			}
			foreach ( (array) $caps as $cap ) {
				if ( current_user_can( $cap ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Run an ability: the admin code loaded, the callback, its errors as WP_Error, never a fatal.
		 *
		 * @param array $def   Definition.
		 * @param mixed $input Input.
		 * @return array|WP_Error
		 */
		public static function execute( $def, $input ) {
			if ( ! self::load_admin() ) {
				return new WP_Error( 'wp_easycart_ability_admin', __( 'WP EasyCart’s admin could not be loaded for this request.', 'wp-easycart' ) );
			}
			if ( ! is_callable( $def['callback'] ) ) {
				return new WP_Error( 'wp_easycart_ability_missing', __( 'This ability has nothing to run.', 'wp-easycart' ) );
			}
			$before        = self::$running;
			self::$running = $def['name'];
			try {
				$out = call_user_func( $def['callback'], is_array( $input ) ? $input : array() );
			} catch ( Throwable $e ) {
				error_log( 'WP EasyCart ability ' . $def['name'] . ' failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- an assistant's call must never take the store down.
				$out = new WP_Error( 'wp_easycart_ability_failed', __( 'WP EasyCart could not finish that. Nothing more was changed after the error.', 'wp-easycart' ) );
			}
			self::$running = $before;
			if ( is_wp_error( $out ) && in_array( $out->get_error_code(), array( 'wp_easycart_builder_plan', 'wp_easycart_setup_locked' ), true ) ) {
				$out = self::with_trial( $out );
			}
			if ( 'preview' === $def['kind'] && is_array( $out ) && ! empty( $out['plan_id'] ) && ! self::changes_on() ) {
				/* A preview reads the store, so it runs while changes are off; say before anyone asks that it can't be applied yet. */
				$out['changes_allowed'] = false;
				$out['summary']        .= ' ' . sprintf(
					/* translators: %s: the address of the AI assistants settings */
					__( 'This store doesn’t let AI assistants make changes yet, so this can be previewed but not applied. The store owner can switch "Let AI assistants make changes" on here: %s', 'wp-easycart' ),
					self::settings_url()
				);
			}
			return $out;
		}

		/**
		 * A plan refusal with what the store can do about it ( 6.0.7, the AI store makeover's G4 ): while the store can start the free
		 * Pro trial, the store owner presses Start free trial on the Registration page ( an assistant never starts it ); else the
		 * plans. The data carries trial ( bool ) and url.
		 *
		 * @param WP_Error $error The refusal.
		 * @return WP_Error
		 */
		public static function with_trial( $error ) {
			$trial = class_exists( 'wp_easycart_admin_edition' ) && wp_easycart_admin_edition::offers_trial();
			$url   = $trial ? admin_url( 'admin.php?page=wp-easycart-registration' ) : ( class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::PRICING_URL : '' );
			$words = $trial
				/* translators: %s: the Registration page's address */
				? sprintf( __( 'This store can try Pro free for 14 days: the store owner presses Start free trial here: %s ( an assistant can’t start it ). Then ask again.', 'wp-easycart' ), $url )
				/* translators: %s: the pricing page's address */
				: ( '' !== $url ? sprintf( __( 'The plans are here: %s', 'wp-easycart' ), $url ) : '' );
			$data  = $error->get_error_data();
			$data  = is_array( $data ) ? $data : array();
			return new WP_Error(
				$error->get_error_code(),
				trim( $error->get_error_message() . ' ' . $words ),
				array_merge(
					$data,
					array(
						'trial' => $trial,
						'url'   => $url,
					)
				)
			);
		}

		/**
		 * Load WP EasyCart's admin code the way an admin-ajax request has it: WordPress's admin includes first ( REST and WP-CLI
		 * requests don't load them ), then admin-init.php once. The classes only declare themselves and hook in.
		 *
		 * @return bool
		 */
		public static function load_admin() {
			if ( did_action( 'wpeasycart_admin_load_complete' ) ) {
				return true;
			}
			if ( ! function_exists( 'get_plugins' ) || ! function_exists( 'submit_button' ) ) {
				require_once ABSPATH . 'wp-admin/includes/admin.php';
			}
			include EC_PLUGIN_DIRECTORY . '/admin/admin-init.php';
			return (bool) did_action( 'wpeasycart_admin_load_complete' );
		}

		/* ---- Previews and plans ---- */

		/**
		 * Keep a preview's plan for the current user. 6.0.7 ( case study L39: plans lost minutes after their previews ): a plan is
		 * its own option ( autoload off ) with its expiry inside, read straight from the database, never a transient: a transient
		 * lives only in a persistent object cache, which can drop it, and on a host with a cache per web server another server never
		 * saw it ( the same apply worked when it reached the server that made the preview ).
		 *
		 * @param string $kind        settings | tax | shipping.
		 * @param array  $args        What the apply ability does again.
		 * @param string $fingerprint What the changes were ( an apply refuses a plan whose changes moved since ).
		 * @return string plan_id
		 */
		public static function plan_save( $kind, $args, $fingerprint ) {
			self::plan_sweep();
			$id = $kind . '-' . substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 12 );
			add_option(
				self::plan_key( $id ),
				array(
					'kind'        => $kind,
					'args'        => $args,
					'fingerprint' => $fingerprint,
					'user'        => get_current_user_id(),
					'expires'     => time() + self::PLAN_SECONDS,
				),
				'',
				'no'
			);
			return $id;
		}

		/**
		 * A plan of this user and kind, or WP_Error saying why not.
		 *
		 * @param string $id   plan_id.
		 * @param string $kind Kind.
		 * @return array|WP_Error
		 */
		public static function plan_get( $id, $kind ) {
			global $wpdb;
			$id   = preg_replace( '/[^a-z0-9\-]/', '', strtolower( (string) $id ) );
			$plan = false;
			if ( '' !== $id ) {
				$raw  = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", self::plan_key( $id ) ) );
				$plan = null !== $raw ? maybe_unserialize( $raw ) : get_transient( 'wpec_ai_plan_' . get_current_user_id() . '_' . $id ); /* a plan made before 6.0.7's update */
			}
			if ( ! is_array( $plan ) || ! isset( $plan['kind'], $plan['user'] ) ) {
				return new WP_Error( 'wp_easycart_plan_unknown', __( 'This store has no plan with that plan_id: it was applied already, or it never came from a preview here. Run the preview again and apply its new plan_id.', 'wp-easycart' ) );
			}
			if ( get_current_user_id() !== (int) $plan['user'] ) {
				return new WP_Error( 'wp_easycart_plan_other_user', __( 'That plan_id was made for another WordPress user. Run the preview again signed in as yourself.', 'wp-easycart' ) );
			}
			if ( $plan['kind'] !== $kind ) {
				/* translators: %s: the kind of preview, such as setup or settings */
				return new WP_Error( 'wp_easycart_plan_other_kind', sprintf( __( 'That plan_id came from a %s preview, which this tool does not apply. Apply it with the tool that matches its preview.', 'wp-easycart' ), $plan['kind'] ) );
			}
			if ( isset( $plan['expires'] ) && (int) $plan['expires'] < time() ) {
				self::plan_drop( $id );
				return new WP_Error( 'wp_easycart_plan_expired', __( 'That plan is older than 30 minutes. Run the preview again and apply its new plan_id.', 'wp-easycart' ) );
			}
			$plan['id'] = $id;
			return $plan;
		}

		/**
		 * Forget a plan once applied.
		 *
		 * @param string $id plan_id.
		 */
		public static function plan_drop( $id ) {
			delete_option( self::plan_key( $id ) );
			delete_transient( 'wpec_ai_plan_' . get_current_user_id() . '_' . $id );
		}

		/**
		 * A plan's option.
		 *
		 * @param string $id plan_id.
		 * @return string
		 */
		private static function plan_key( $id ) {
			return 'wpec_ai_plan_' . $id;
		}

		/**
		 * Remove plans that ran out ( the oldest 20 a call, so a busy store never keeps many ).
		 */
		private static function plan_sweep() {
			global $wpdb;
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id ASC LIMIT 20", $wpdb->esc_like( 'wpec_ai_plan_' ) . '%' ) );
			foreach ( (array) $rows as $row ) {
				$plan = maybe_unserialize( $row->option_value );
				if ( ! is_array( $plan ) || empty( $plan['expires'] ) || (int) $plan['expires'] < time() ) {
					delete_option( $row->option_name );
				}
			}
		}

		/**
		 * A fingerprint of a list of changes.
		 *
		 * @param array $changes Changes.
		 * @return string
		 */
		public static function fingerprint( $changes ) {
			return md5( wp_json_encode( $changes ) );
		}

		/**
		 * Write the noted settings history rows as one batch from the assistant.
		 *
		 * @return string Batch id ( for undo-change ), or ''.
		 */
		public static function commit() {
			return class_exists( 'wp_easycart_settings_history' ) ? wp_easycart_settings_history::commit( self::SOURCE ) : '';
		}

		/* ---- Answers ---- */

		/**
		 * An answer: the data, a sentence for people, links to the screens.
		 *
		 * @param string $summary Sentence.
		 * @param array  $data    Data.
		 * @param array  $links   label => url.
		 * @return array
		 */
		public static function answer( $summary, $data = array(), $links = array() ) {
			$out = array( 'summary' => wp_strip_all_tags( (string) $summary ) );
			foreach ( (array) $data as $key => $value ) {
				$out[ $key ] = $value;
			}
			if ( $links ) {
				$out['links'] = array();
				foreach ( $links as $label => $url ) {
					if ( '' !== (string) $url ) {
						$out['links'][] = array(
							'label' => wp_strip_all_tags( (string) $label ),
							'url'   => esc_url_raw( (string) $url ),
						);
					}
				}
			}
			return $out;
		}

		/**
		 * Money in the store's format, as plain text.
		 *
		 * @param float $amount Amount.
		 * @return string
		 */
		public static function money( $amount ) {
			return function_exists( 'wp_easycart_admin_money_text' ) ? html_entity_decode( wp_strip_all_tags( wp_easycart_admin_money_text( (float) $amount ) ), ENT_QUOTES, 'UTF-8' ) : number_format_i18n( (float) $amount, 2 );
		}

		/** Settings › AI assistants. */
		public static function settings_url() {
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=ai-assistants' );
		}

		/* ---- Activity log ---- */

		/**
		 * Log a call of one of our abilities ( wp_after_execute_ability ): when, who, what, changed or read, ok or the error's code.
		 * Never the input: it can hold customer details.
		 *
		 * @param string $ability_name Ability.
		 * @param mixed  $input        Input ( not kept ).
		 * @param mixed  $result       Result.
		 */
		public static function log_call( $ability_name, $input = null, $result = null ) {
			if ( 0 !== strpos( (string) $ability_name, self::NS . '/' ) ) {
				return;
			}
			$name = substr( (string) $ability_name, strlen( self::NS ) + 1 );
			$defs = self::definitions();
			if ( ! isset( $defs[ $name ] ) || 'prompt' === ( isset( $defs[ $name ]['kind'] ) ? $defs[ $name ]['kind'] : '' ) ) {
				return;
			}
			$log   = get_option( self::LOG_OPTION, array() );
			$log   = is_array( $log ) ? $log : array();
			$log[] = array(
				't'   => time(),
				'u'   => get_current_user_id(),
				'a'   => $name,
				'k'   => isset( $defs[ $name ]['kind'] ) ? (string) $defs[ $name ]['kind'] : 'read',
				'ok'  => ! is_wp_error( $result ),
				'e'   => is_wp_error( $result ) ? substr( (string) $result->get_error_code(), 0, 60 ) : '',
				'via' => self::via(),
			);
			$cut   = time() - self::LOG_DAYS * DAY_IN_SECONDS;
			$log   = array_values(
				array_filter(
					$log,
					function ( $row ) use ( $cut ) {
						return isset( $row['t'] ) && (int) $row['t'] >= $cut;
					}
				)
			);
			if ( count( $log ) > self::LOG_MAX ) {
				$log = array_slice( $log, -self::LOG_MAX );
			}
			update_option( self::LOG_OPTION, $log, false );
		}

		/** How the call came in: mcp, rest, cli or php. */
		private static function via() {
			if ( defined( 'WP_CLI' ) && WP_CLI ) {
				return 'cli';
			}
			if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
				$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
				return ( false !== strpos( $uri, '/mcp' ) || false !== strpos( $uri, 'mcp%2F' ) || false !== strpos( $uri, 'rest_route=/' . self::SERVER . '/mcp' ) ) ? 'mcp' : 'rest';
			}
			return 'php';
		}

		/**
		 * The newest calls first.
		 *
		 * @param int $limit How many.
		 * @return array
		 */
		public static function activity( $limit = 20 ) {
			$log = get_option( self::LOG_OPTION, array() );
			$log = is_array( $log ) ? array_reverse( $log ) : array();
			return array_slice( $log, 0, max( 1, (int) $limit ) );
		}

		/* ---- Prompts ---- */

		/**
		 * The prompts assistants list as slash commands.
		 *
		 * @return array
		 */
		private static function prompts() {
			$any = array( 'wpec_manager', 'wpec_settings', 'wpec_orders', 'wpec_products', 'wpec_reports', 'wpec_marketing' );
			return array(
				'prompt-set-up-store'       => array(
					'label'       => __( 'Set up my store', 'wp-easycart' ),
					'description' => __( 'Walk through setting up this WP EasyCart store, from location and tax to shipping, products and policies.', 'wp-easycart' ),
					'category'    => 'wp-easycart-setup',
					'kind'        => 'prompt',
					'caps'        => $any,
					'callback'    => array( __CLASS__, 'prompt_set_up' ),
				),
				'prompt-ship-todays-orders' => array(
					'label'       => __( 'Ship today’s orders', 'wp-easycart' ),
					'description' => __( 'List the orders waiting to ship and add tracking numbers to them.', 'wp-easycart' ),
					'category'    => 'wp-easycart-orders',
					'kind'        => 'prompt',
					'caps'        => $any,
					'callback'    => array( __CLASS__, 'prompt_ship' ),
				),
				'prompt-whats-new'          => array(
					'label'       => __( 'What changed in my store', 'wp-easycart' ),
					'description' => __( 'New orders, orders to ship, EU withdrawals, low stock, failed emails and reviews since the last check.', 'wp-easycart' ),
					'category'    => 'wp-easycart-reports',
					'kind'        => 'prompt',
					'caps'        => $any,
					'callback'    => array( __CLASS__, 'prompt_whats_new' ),
				),
				'prompt-handle-return'      => array(
					'label'       => __( 'Handle a return', 'wp-easycart' ),
					'description' => __( 'Look up the order, prepare the refund for the store owner to make, and draft a reply to the customer.', 'wp-easycart' ),
					'category'    => 'wp-easycart-orders',
					'kind'        => 'prompt',
					'caps'        => $any,
					'callback'    => array( __CLASS__, 'prompt_return' ),
				),
				'prompt-weekly-marketing'   => array(
					'label'       => __( 'Weekly marketing check', 'wp-easycart' ),
					'description' => __( 'Sales against last week, carts left behind, reviews, offers and one idea to try this week.', 'wp-easycart' ),
					'category'    => 'wp-easycart-marketing',
					'kind'        => 'prompt',
					'caps'        => $any,
					'callback'    => array( __CLASS__, 'prompt_marketing' ),
				),
			);
		}

		/** The Handle a return prompt. */
		public static function prompt_return() {
			return array(
				'text' => implode(
					"\n",
					array(
						'Help me handle a return in my WP EasyCart store.',
						'1. Ask me for the order number, the customer\'s email or name ( wp-easycart-find-records finds it ), and wp-easycart-list-withdrawals shows EU withdrawal statements waiting.',
						'2. Read the order with wp-easycart-get-order and tell me what was bought, when, and what has been refunded already.',
						'3. Ask me which items come back, whether they go back into stock and whether to refund shipping; then wp-easycart-prepare-refund. You never refund: give me the link, I check the refund window and press Refund.',
						'4. Once I say it is refunded, mark a withdrawal statement handled with wp-easycart-mark-withdrawal-handled.',
						'5. Draft a short, friendly reply with wp-easycart-draft-customer-reply\'s facts. I send it from the order screen.',
					)
				),
			);
		}

		/** The Weekly marketing check prompt. */
		public static function prompt_marketing() {
			return array(
				'text' => implode(
					"\n",
					array(
						'Give me a weekly marketing check of my WP EasyCart store, in a short report.',
						'1. Sales: wp-easycart-get-sales-summary for the last 7 days with compare true.',
						'2. Products: wp-easycart-get-report with tab products for the same days ( best sellers, products viewed but not bought ); if it is locked, say what it needs.',
						'3. Carts left behind: wp-easycart-get-cart-reminders with days 7.',
						'4. Reviews: wp-easycart-get-review-requests.',
						'5. Offers: wp-easycart-list-offers if the store has it.',
						'6. Ideas: wp-easycart-list-growth-ideas, and wp-easycart-get-marketing-setup for what is switched off.',
						'End with the one thing worth doing this week. If it is an offer, offer to draft it with wp-easycart-create-offer; if it is a switch ( the newsletter popup, review requests … ), offer wp-easycart-switch-marketing-tool. Nothing goes live without me.',
					)
				),
			);
		}

		/** The Set up my store prompt. */
		public static function prompt_set_up() {
			return array(
				'text' => implode(
					"\n",
					array(
						'Help me set up my WP EasyCart store. Work in this order, asking me only what you need:',
						'1. Call wp-easycart-get-store-overview to see what is set up and what is missing.',
						'2. Location: ask where the business is and in which currency it sells; preview it with wp-easycart-preview-settings ( country, currency ) and apply it with wp-easycart-update-settings after I agree.',
						'3. Tax: wp-easycart-preview-tax-setup for my country and answers ( my state or province, whether prices include VAT ); show me the changes, then wp-easycart-apply-tax-setup.',
						'4. Shipping: wp-easycart-preview-shipping lists the ways that work here; preview the way I pick, starter rates, free shipping over an amount and where I ship; then wp-easycart-set-shipping.',
						'5. Products: wp-easycart-list-product-kinds, then wp-easycart-create-product for each product I describe. Products start as drafts I switch on myself.',
						'6. Policies: wp-easycart-create-policy-page for terms, privacy and returns. They are drafts for me to read and publish.',
						'7. Payments: you cannot connect payments. Give me the links from wp-easycart-get-setup-steps for payments and I will connect Stripe or Square myself.',
						'8. Finish with wp-easycart-get-store-overview and tell me what is left.',
						'Every change you make is listed in Recent changes with Undo; tell me when you make one.',
					)
				),
			);
		}

		/** The Ship today's orders prompt. */
		public static function prompt_ship() {
			return array(
				'text' => implode(
					"\n",
					array(
						'Help me ship my WP EasyCart orders.',
						'1. Call wp-easycart-list-orders-to-ship and show me the orders waiting, oldest first, with what to pack.',
						'2. For each order I give a tracking number for, call wp-easycart-add-tracking ( ask me whether to email the customer ).',
						'3. Buying labels costs postage, so give me each order’s link to buy the label myself.',
						'4. Finish by telling me what is still waiting.',
					)
				),
			);
		}

		/** The What changed prompt. */
		public static function prompt_whats_new() {
			return array(
				'text' => implode(
					"\n",
					array(
						'Tell me what changed in my WP EasyCart store.',
						'Call wp-easycart-get-changes-since with the cursor from last time ( none the first time ), then give me a short summary: new and paid orders, orders waiting to ship, EU withdrawal statements, low stock, failed emails and new reviews. Keep the cursor it returns for next time.',
						'Suggest what to do first, but don’t change anything without asking me.',
					)
				),
			);
		}

		/* ---- The MCP server ---- */

		/**
		 * The store's own MCP server ( mcp_adapter_init ): one tool per ability, with its hints, and the prompts.
		 *
		 * @param object $adapter WP\MCP\Core\McpAdapter.
		 */
		public static function register_server( $adapter ) {
			if ( ! is_object( $adapter ) || ! method_exists( $adapter, 'create_server' ) ) {
				return;
			}
			$tools   = array();
			$prompts = array();
			foreach ( self::definitions() as $name => $def ) {
				if ( 'prompt' === ( isset( $def['kind'] ) ? $def['kind'] : '' ) ) {
					$prompts[] = self::NS . '/' . $name;
				} else {
					$tools[] = self::NS . '/' . $name;
				}
			}
			$errors = class_exists( 'WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler' ) ? 'WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler' : null;
			$adapter->create_server(
				self::SERVER,
				self::SERVER,
				'mcp',
				'WP EasyCart',
				__( 'Set up and run this WP EasyCart store: location, tax, shipping, products, policies, orders to ship and sales. Changes are previewed first and listed in Recent changes with Undo; payments, refunds and deletes stay with the store owner.', 'wp-easycart' ) . ' ' . self::tool_list_note(),
				defined( 'EC_CURRENT_VERSION' ) ? str_replace( '_', '.', EC_CURRENT_VERSION ) : '6.0.7',
				array( 'WP\MCP\Transport\HttpTransport' ),
				$errors,
				null,
				$tools,
				array(),
				$prompts,
				array( __CLASS__, 'transport_permission' )
			);
		}

		/**
		 * Who reaches the server: a signed-in store user while reads are on.
		 *
		 * @return bool|WP_Error
		 */
		public static function transport_permission() {
			if ( ! is_user_logged_in() ) {
				return new WP_Error( 'wp_easycart_mcp_signed_out', __( 'Sign in with a WordPress application password.', 'wp-easycart' ), array( 'status' => 401 ) );
			}
			if ( ! self::reads_on() ) {
				return new WP_Error( 'wp_easycart_mcp_off', __( 'This store has switched AI assistants off.', 'wp-easycart' ), array( 'status' => 403 ) );
			}
			if ( ! self::can( array( 'wpec_manager', 'wpec_settings', 'wpec_orders', 'wpec_products', 'wpec_reports', 'wpec_users', 'wpec_marketing' ) ) ) {
				return new WP_Error( 'wp_easycart_mcp_cap', __( 'This WordPress user has no WP EasyCart permissions.', 'wp-easycart' ), array( 'status' => 403 ) );
			}
			return true;
		}
	}

endif;
