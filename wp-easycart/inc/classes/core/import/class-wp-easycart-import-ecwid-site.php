<?php
/**
 * WP EasyCart — after an Ecwid import: this site's side ( 6.0.9 ).
 *
 * - The switch ( D9 ): a button after a full import, never automatic. switch_over() switches Ecwid's plugin off ( silently: its
 *   own deactivation drafts the store page and asks Ecwid's API ), puts [ec_store] on Ecwid's store page and publishes it, makes
 *   it WP EasyCart's store page ( ec_option_storepage ), points the menu items Ecwid's plugin added ( type ecwid_menu_item:
 *   Store, Cart, My Account, Product Search ) at WP EasyCart's store, cart and account pages, and flushes the address rules.
 *   Everything it changed is kept ( option SWITCH_OPTION ), so undo_switch() puts all of it back and switches Ecwid on again.
 *   Ecwid's own store page options ( ECWID_OPTIONS ) are kept too, and the hooks of its plugin that react are held back while
 *   both run ( hold_ecwid_hooks() ): one drops a page that loses its block from Ecwid's store pages, others send the store's
 *   address to Ecwid, which the switch never moves.
 * - The hash hand-over: the part after # never reaches the server, so the old store page prints a few lines of script
 *   ( print_hash_script() ) that send #!/Name/p/123 as ?wpec_ecwid=, which wp_easycart_import_ecwid::hash_redirect() answers.
 * - Pages that still show Ecwid ( D10 ): Ecwid's blocks ( ec-store/* ) and shortcodes ( [ecwid …], [ecwid_product …], Ecwid's
 *   [ec_product id=…] ), listed with Edit links; rewriting them waits until merchants ask.
 * - next_steps(): the report's "Switch your store over".
 *
 * @package WP_EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_import_ecwid_site' ) ) :

	/**
	 * This site's side of an Ecwid import.
	 */
	class wp_easycart_import_ecwid_site {

		const SWITCH_OPTION = 'wp_easycart_import_ecwid_switch';
		/* Ecwid's own record of its store pages: its save_post hook rewrites them when the page loses its block. */
		const ECWID_OPTIONS = array( 'ecwid_store_page_id', 'ecwid_last_store_page_id', 'ecwid_store_page_id_auto', 'ecwid_store_pages' );
		const MENU_OBJECTS  = array(
			'ecwid-store'                 => 'store',
			'ecwid-store-with-categories' => 'store',
			'ecwid-product-search'        => 'store',
			'ecwid-cart'                  => 'cart',
			'ecwid-my-account'            => 'account',
		);

		/**
		 * Hooks.
		 */
		public static function init() {
			add_action( 'wp_head', array( __CLASS__, 'print_hash_script' ), 1 );
		}

		// ---- The hash hand-over ----.

		/**
		 * This request is for an old Ecwid store page ( its path is one of the bases a run kept ).
		 *
		 * @return bool
		 */
		private static function on_old_store_page() {
			$bases = wp_easycart_import_ecwid::bases();
			if ( ! $bases ) {
				return false;
			}
			$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared with stored paths.
			$path = strtolower( trim( rawurldecode( (string) wp_parse_url( $uri, PHP_URL_PATH ) ), '/' ) );
			$home = strtolower( trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' ) );
			if ( '' !== $home && 0 === strpos( $path . '/', $home . '/' ) ) {
				$path = trim( substr( $path, strlen( $home ) ), '/' );
			}
			return in_array( $path, $bases, true );
		}

		/**
		 * Action wp_head ( 1 ): on the old store page, hand an Ecwid hash link ( #!/Name/p/123 ) to the server as ?wpec_ecwid=, once
		 * Ecwid's plugin is off and the redirects are on. Written without a less-than sign or a double ampersand ( block themes
		 * texturize the page ).
		 */
		public static function print_hash_script() {
			if ( wp_easycart_import_ecwid::plugin_active() || ! wp_easycart_import::redirects_on() || ! self::on_old_store_page() ) {
				return;
			}
			/* By hand: add_query_arg() writes an empty value as ?wpec_ecwid, without its "=". The & is JSON-escaped ( texturize ). */
			$home = home_url( '/' );
			$to   = $home . ( false === strpos( $home, '?' ) ? '?' : '&' ) . 'wpec_ecwid=';
			echo '<script id="wpec-ecwid-links">(function(){var h=String(window.location.hash||"");if(h.indexOf("#!/")!==0){return;}window.location.replace(' . wp_json_encode( $to, JSON_HEX_AMP | JSON_HEX_TAG ) . '+encodeURIComponent(h.slice(2)));}());</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed script with a JSON-encoded address.
		}

		// ---- The switch ----.

		/**
		 * Where the switch stands: ecwid ( the store page shows Ecwid ), switched ( this switch did it ), none ( no Ecwid store page ).
		 *
		 * @return string
		 */
		public static function state() {
			$switch = get_option( self::SWITCH_OPTION );
			if ( is_array( $switch ) && ! empty( $switch['page_id'] ) ) {
				return 'switched';
			}
			$page_id = wp_easycart_import_ecwid::store_page_id();
			if ( ! $page_id ) {
				return 'none';
			}
			if ( (int) get_option( 'ec_option_storepage' ) === $page_id ) {
				$post = get_post( $page_id );
				if ( $post && false !== strpos( (string) $post->post_content, '[ec_store' ) && 'publish' === $post->post_status ) {
					return 'done'; /* someone switched it by hand */
				}
			}
			return 'ecwid';
		}

		/**
		 * The person may switch: switch plugins off and on, and edit pages.
		 *
		 * @return bool
		 */
		public static function can_switch() {
			return current_user_can( 'activate_plugins' ) && current_user_can( 'edit_pages' );
		}

		/**
		 * Show WP EasyCart at Ecwid's store page ( D9 ).
		 *
		 * @return array|WP_Error message.
		 */
		public static function switch_over() {
			if ( ! self::can_switch() ) {
				return new WP_Error( 'wp_easycart_ecwid_switch', __( 'Switching your store over needs someone who can switch plugins on and off.', 'wp-easycart' ) );
			}
			if ( 'switched' === self::state() ) {
				return new WP_Error( 'wp_easycart_ecwid_switch', __( 'Your store is switched over already.', 'wp-easycart' ) );
			}
			$page_id = wp_easycart_import_ecwid::store_page_id();
			$post    = $page_id ? get_post( $page_id ) : null;
			if ( ! $post ) {
				return new WP_Error( 'wp_easycart_ecwid_switch', __( 'Ecwid’s store page is not on this site any more.', 'wp-easycart' ) );
			}
			if ( ! function_exists( 'deactivate_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$was_active   = wp_easycart_import_ecwid::plugin_active();
			$snapshot     = array(
				'page_id'      => (int) $page_id,
				'content'      => (string) $post->post_content,
				'status'       => (string) $post->post_status,
				'storepage'    => (int) get_option( 'ec_option_storepage' ),
				'ecwid_active' => $was_active,
				'ecwid'        => self::ecwid_options(),
				'menus'        => array(),
				'at'           => time(),
				'by'           => get_current_user_id(),
			);
			$cart_page    = (int) get_option( 'ec_option_cartpage' );
			$account_page = (int) get_option( 'ec_option_accountpage' );
			$targets      = array(
				'store'   => $page_id,
				'cart'    => ( $cart_page && get_post( $cart_page ) ) ? $cart_page : $page_id,
				'account' => ( $account_page && get_post( $account_page ) ) ? $account_page : $page_id,
			);
			foreach ( self::menu_items() as $item_id => $object ) {
				$snapshot['menus'][ $item_id ] = array(
					'type'      => (string) get_post_meta( $item_id, '_menu_item_type', true ),
					'object'    => (string) get_post_meta( $item_id, '_menu_item_object', true ),
					'object_id' => (string) get_post_meta( $item_id, '_menu_item_object_id', true ),
					'url'       => (string) get_post_meta( $item_id, '_menu_item_url', true ),
				);
			}
			/* Kept before anything changes, so a request that dies halfway can still be undone. */
			update_option( self::SWITCH_OPTION, $snapshot, false );
			$held = self::hold_ecwid_hooks();
			if ( $was_active && is_plugin_active( wp_easycart_import_ecwid::PLUGIN ) ) {
				deactivate_plugins( wp_easycart_import_ecwid::PLUGIN, true );
			}
			wp_update_post(
				array(
					'ID'           => (int) $page_id,
					'post_content' => '[ec_store]',
					'post_status'  => 'publish',
				)
			);
			update_option( 'ec_option_storepage', (int) $page_id );
			foreach ( self::menu_items() as $item_id => $object ) {
				$kind = self::MENU_OBJECTS[ $object ];
				update_post_meta( $item_id, '_menu_item_type', 'post_type' );
				update_post_meta( $item_id, '_menu_item_object', 'page' );
				update_post_meta( $item_id, '_menu_item_object_id', (string) (int) $targets[ $kind ] );
				update_post_meta( $item_id, '_menu_item_url', '' );
			}
			self::addresses_changed();
			self::release_ecwid_hooks( $held );
			/**
			 * The store page was switched from Ecwid to WP EasyCart.
			 *
			 * @since 6.0.9
			 * @param array $snapshot What was changed, as undo_switch() puts it back.
			 */
			do_action( 'wp_easycart_import_ecwid_switched', $snapshot );
			/* translators: %s: the store page's address. */
			return array( 'message' => sprintf( __( 'Your store at %s now shows WP EasyCart. Undo puts Ecwid back.', 'wp-easycart' ), self::page_path( $page_id ) ) );
		}

		/**
		 * Put back what switch_over() changed and switch Ecwid on again.
		 *
		 * @return array|WP_Error message.
		 */
		public static function undo_switch() {
			if ( ! self::can_switch() ) {
				return new WP_Error( 'wp_easycart_ecwid_switch', __( 'Putting Ecwid back needs someone who can switch plugins on and off.', 'wp-easycart' ) );
			}
			$snapshot = get_option( self::SWITCH_OPTION );
			if ( ! is_array( $snapshot ) || empty( $snapshot['page_id'] ) ) {
				return new WP_Error( 'wp_easycart_ecwid_switch', __( 'There is no switch to undo.', 'wp-easycart' ) );
			}
			$page_id = (int) $snapshot['page_id'];
			$held    = self::hold_ecwid_hooks();
			if ( get_post( $page_id ) ) {
				wp_update_post(
					array(
						'ID'           => $page_id,
						'post_content' => wp_slash( (string) $snapshot['content'] ),
						'post_status'  => (string) $snapshot['status'],
					)
				);
			}
			update_option( 'ec_option_storepage', (int) $snapshot['storepage'] );
			foreach ( (array) $snapshot['menus'] as $item_id => $meta ) {
				if ( 'nav_menu_item' !== get_post_type( (int) $item_id ) ) {
					continue;
				}
				foreach ( array(
					'type'      => '_menu_item_type',
					'object'    => '_menu_item_object',
					'object_id' => '_menu_item_object_id',
					'url'       => '_menu_item_url',
				) as $key => $meta_key ) {
					update_post_meta( (int) $item_id, $meta_key, isset( $meta[ $key ] ) ? (string) $meta[ $key ] : '' );
				}
			}
			$message = __( 'Ecwid is back on your store page.', 'wp-easycart' );
			if ( ! empty( $snapshot['ecwid_active'] ) && wp_easycart_import_ecwid::plugin_installed() ) {
				if ( ! function_exists( 'activate_plugin' ) ) {
					require_once ABSPATH . 'wp-admin/includes/plugin.php';
				}
				$activated = activate_plugin( wp_easycart_import_ecwid::PLUGIN, '', false, true );
				if ( is_wp_error( $activated ) ) {
					/* translators: %s: why. */
					$message = sprintf( __( 'Your store page is back as it was, but Ecwid could not be switched on ( %s ): switch it on in Plugins.', 'wp-easycart' ), $activated->get_error_message() );
				}
			}
			$held = array_merge( $held, self::hold_ecwid_hooks() ); /* what switching Ecwid on just loaded */
			if ( isset( $snapshot['ecwid'] ) && is_array( $snapshot['ecwid'] ) ) {
				self::restore_ecwid_options( $snapshot['ecwid'] );
			}
			delete_option( self::SWITCH_OPTION );
			self::addresses_changed();
			self::release_ecwid_hooks( $held );
			/**
			 * The switch from Ecwid was undone.
			 *
			 * @since 6.0.9
			 * @param array $snapshot What was put back.
			 */
			do_action( 'wp_easycart_import_ecwid_unswitched', $snapshot );
			return array( 'message' => $message );
		}

		/**
		 * Ecwid's store page options as they are ( null = not saved ).
		 *
		 * @return array
		 */
		private static function ecwid_options() {
			$out = array();
			foreach ( self::ECWID_OPTIONS as $option ) {
				$out[ $option ] = get_option( $option, null );
			}
			return $out;
		}

		/**
		 * Put Ecwid's store page options back as the switch found them.
		 *
		 * @param array $values Option => value ( null = delete ).
		 */
		private static function restore_ecwid_options( $values ) {
			foreach ( self::ECWID_OPTIONS as $option ) {
				if ( ! array_key_exists( $option, $values ) ) {
					continue;
				}
				if ( null === $values[ $option ] ) {
					delete_option( $option );
				} else {
					update_option( $option, $values[ $option ] );
				}
			}
		}

		/**
		 * Hold back the hooks of Ecwid's plugin that react to the switch while its code is loaded in this request: its save_post hook
		 * drops a page that loses its block from Ecwid's store pages ( and points Ecwid at another page ), and every flush of the
		 * address rules ( its own Ecwid_Seo_Links flushes on save_post ) or change of its store page sends its store address to
		 * Ecwid. The switch never moves that address.
		 *
		 * @return array What was held: hook, callback, priority.
		 */
		private static function hold_ecwid_hooks() {
			$held = array();
			foreach ( array(
				array( 'save_post', array( 'Ecwid_Store_Page', 'on_save_post' ) ),
				array( 'update_option_rewrite_rules', array( 'Ecwid_Store_Page', 'set_store_url' ) ),
				array( 'update_option_ecwid_store_page_id', array( 'Ecwid_Store_Page', 'set_store_url' ) ),
				array( 'update_option_ecwid_oauth_token', array( 'Ecwid_Store_Page', 'set_store_url' ) ),
			) as $hook ) {
				$priority = has_action( $hook[0], $hook[1] );
				if ( false !== $priority ) {
					remove_action( $hook[0], $hook[1], $priority );
					$held[] = array( $hook[0], $hook[1], $priority );
				}
			}
			return $held;
		}

		/**
		 * Put back what hold_ecwid_hooks() held.
		 *
		 * @param array $held Hook, callback, priority.
		 */
		private static function release_ecwid_hooks( $held ) {
			foreach ( (array) $held as $hook ) {
				add_action( $hook[0], $hook[1], $hook[2] );
			}
		}

		/**
		 * The menu items Ecwid's plugin added, item id => Ecwid object.
		 *
		 * @return array
		 */
		public static function menu_items() {
			global $wpdb;
			$out  = array();
			$rows = (array) $wpdb->get_results( "SELECT t.post_id, o.meta_value AS object FROM {$wpdb->postmeta} t INNER JOIN {$wpdb->postmeta} o ON o.post_id = t.post_id AND o.meta_key = '_menu_item_object' INNER JOIN {$wpdb->posts} p ON p.ID = t.post_id WHERE t.meta_key = '_menu_item_type' AND t.meta_value = 'ecwid_menu_item' AND p.post_type = 'nav_menu_item'" );
			foreach ( $rows as $row ) {
				if ( isset( self::MENU_OBJECTS[ (string) $row->object ] ) ) {
					$out[ (int) $row->post_id ] = (string) $row->object;
				}
			}
			return $out;
		}

		/**
		 * The store page moved: address rules and the store links' check.
		 */
		private static function addresses_changed() {
			if ( class_exists( 'wp_easycart_store_links' ) && method_exists( 'wp_easycart_store_links', 'forget' ) ) {
				wp_easycart_store_links::forget();
			}
			if ( function_exists( 'flush_rewrite_rules' ) ) {
				flush_rewrite_rules( false ); /* the callers hold Ecwid's hooks back ( hold_ecwid_hooks() ) */
			}
		}

		/**
		 * A page's address below the home, with slashes ( /store/ ).
		 *
		 * @param int $page_id Page.
		 * @return string
		 */
		private static function page_path( $page_id ) {
			$link = get_permalink( (int) $page_id );
			$path = $link ? (string) wp_parse_url( $link, PHP_URL_PATH ) : '';
			return '' !== $path ? $path : '/';
		}

		// ---- Pages that still show Ecwid ----.

		/**
		 * Published pages and posts that show Ecwid's blocks or shortcodes ( the store page left out ), at most 50.
		 *
		 * @return array list of array( id, title, edit ).
		 */
		public static function pages_with_ecwid() {
			global $wpdb;
			$page_id = wp_easycart_import_ecwid::store_page_id();
			$rows    = (array) $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type NOT IN ( 'revision', 'nav_menu_item', 'attachment', 'ec_store' ) AND ID != %d AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) ORDER BY post_type = 'page' DESC, ID ASC LIMIT 200",
					$page_id,
					'%' . $wpdb->esc_like( 'wp:ec-store/' ) . '%',
					'%' . $wpdb->esc_like( '[ecwid' ) . '%',
					'%' . $wpdb->esc_like( '[vc_ecwid' ) . '%',
					'%' . $wpdb->esc_like( '[ec_product' ) . '%'
				)
			);
			$out     = array();
			foreach ( $rows as $row ) {
				if ( ! self::shows_ecwid( (string) $row->post_content ) ) {
					continue;
				}
				$out[] = array(
					'id'    => (int) $row->ID,
					'title' => '' !== trim( (string) $row->post_title ) ? wp_strip_all_tags( (string) $row->post_title ) : __( '( no title )', 'wp-easycart' ),
					'edit'  => (string) get_edit_post_link( (int) $row->ID, 'raw' ),
					'view'  => (string) get_permalink( (int) $row->ID ),
				);
				if ( count( $out ) >= 50 ) {
					break;
				}
			}
			return $out;
		}

		/**
		 * Content shows Ecwid: an ec-store block, an [ecwid …] shortcode, or Ecwid's [ec_product id=…] ( WP EasyCart's own
		 * [ec_product] takes productid or modelnumber ).
		 *
		 * @param string $content Post content.
		 * @return bool
		 */
		public static function shows_ecwid( $content ) {
			$content = (string) $content;
			if ( false !== strpos( $content, 'wp:ec-store/' ) || preg_match( '/\[(ecwid|vc_ecwid_store)[\s\]_]/i', $content ) ) {
				return true;
			}
			if ( preg_match_all( '/\[ec_product\b([^\]]*)\]/i', $content, $m ) ) {
				foreach ( $m[1] as $attributes ) {
					if ( preg_match( '/\bid\s*=/i', $attributes ) && ! preg_match( '/\b(productid|modelnumber)\s*=/i', $attributes ) ) {
						return true;
					}
				}
			}
			return false;
		}

		// ---- The report's next steps ----.

		/**
		 * "Switch your store over": what is done and what is left.
		 *
		 * @param wp_easycart_import_ecwid $source The source.
		 * @param array|null               $job    The run ( null = the last Ecwid run ).
		 * @return array list of array( key, state ok | todo | warn | info, title, text, actions: list of array( label, do,
		 *               primary, confirm, url ), pages ).
		 */
		public static function next_steps( $source, $job ) {
			global $wpdb;
			$steps = array();
			$site  = $source->site();
			$count = wp_easycart_import::ready() ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ec_import_map WHERE source = 'ecwid' AND source_site = %s AND entity = 'product' AND target_id > 0", $site ) ) : 0;
			if ( $count > 0 ) {
				$steps[] = array(
					'key'     => 'products',
					'state'   => 'ok',
					/* translators: %s: number of products. */
					'title'   => sprintf( _n( '%s product is in WP EasyCart', '%s products are in WP EasyCart', $count, 'wp-easycart' ), number_format_i18n( $count ) ),
					'text'    => __( 'Look them over in Products, or open your store page.', 'wp-easycart' ),
					'actions' => array(
						array(
							'label' => __( 'Products', 'wp-easycart' ),
							'url'   => admin_url( 'admin.php?page=wp-easycart-products&subpage=products' ),
						),
					),
				);
			}
			$trial   = is_array( $job ) && ! empty( $job['trial'] );
			$state   = self::state();
			$page_id = wp_easycart_import_ecwid::store_page_id();
			if ( 'ecwid' === $state ) {
				$path    = self::page_path( $page_id );
				$actions = array();
				if ( self::can_switch() && ! $trial ) {
					$actions[] = array(
						/* translators: %s: the store page's address. */
						'label'   => sprintf( __( 'Show WP EasyCart at %s', 'wp-easycart' ), $path ),
						'do'      => 'switch',
						'primary' => true,
						'confirm' => __( 'Switch Ecwid off and show WP EasyCart on your store page? Your Ecwid store and its products stay in Ecwid, and Undo puts everything back.', 'wp-easycart' ),
					);
				}
				$steps[] = array(
					'key'     => 'switch',
					'state'   => 'todo',
					/* translators: %s: the store page's address. */
					'title'   => sprintf( __( '%s still shows Ecwid', 'wp-easycart' ), $path ),
					'text'    => $trial ? __( 'Import everything first, then switch your store page over in one step.', 'wp-easycart' ) : ( self::can_switch() ? __( 'Switches off the Ecwid plugin, puts your WP EasyCart store on that page and points your menu’s Store, Cart and Account links at WP EasyCart. Undo puts all of it back.', 'wp-easycart' ) : __( 'Ask someone who can switch plugins on and off to switch your store over.', 'wp-easycart' ) ),
					'actions' => $actions,
				);
			} elseif ( 'switched' === $state ) {
				$path    = self::page_path( (int) get_option( self::SWITCH_OPTION )['page_id'] );
				$steps[] = array(
					'key'     => 'switch',
					'state'   => 'ok',
					/* translators: %s: the store page's address. */
					'title'   => sprintf( __( '%s shows WP EasyCart', 'wp-easycart' ), $path ),
					'text'    => __( 'The Ecwid plugin is switched off and your menu links go to WP EasyCart.', 'wp-easycart' ),
					'actions' => self::can_switch() ? array(
						array(
							'label'   => __( 'Undo: put Ecwid back', 'wp-easycart' ),
							'do'      => 'unswitch',
							'confirm' => __( 'Put Ecwid back on your store page and switch the Ecwid plugin on again?', 'wp-easycart' ),
						),
					) : array(),
				);
			}
			$example = (array) $wpdb->get_row( $wpdb->prepare( "SELECT target_id, source_path FROM ec_import_map WHERE source = 'ecwid' AND source_site = %s AND entity = 'product' AND target_id > 0 AND source_path != '' ORDER BY map_id ASC LIMIT 1", $site ) );
			if ( wp_easycart_import::redirects_on() ) {
				$text = __( 'Once Ecwid is switched off, links to your old Ecwid products and categories open their new pages.', 'wp-easycart' );
				if ( ! empty( $example['source_path'] ) ) {
					$new = wp_easycart_import::target_url( 'product', (int) $example['target_id'] );
					if ( '' !== $new ) {
						/* translators: 1: an old address, 2: its new address. */
						$text = sprintf( __( '/%1$s now opens %2$s.', 'wp-easycart' ), $example['source_path'], (string) wp_parse_url( $new, PHP_URL_PATH ) );
					}
				}
				$steps[] = array(
					'key'     => 'redirects',
					'state'   => 'ok',
					'title'   => __( 'Old Ecwid links go to the new pages', 'wp-easycart' ),
					'text'    => $text,
					'actions' => array(),
				);
			} else {
				$steps[] = array(
					'key'     => 'redirects',
					'state'   => 'warn',
					'title'   => __( 'Old Ecwid links are not redirected', 'wp-easycart' ),
					'text'    => __( 'Switch on “Old Ecwid addresses go to the new pages” below, or links to your Ecwid products will say Page not found.', 'wp-easycart' ),
					'actions' => array(),
				);
			}
			$pages = self::pages_with_ecwid();
			if ( $pages ) {
				$steps[] = array(
					'key'     => 'pages',
					'state'   => 'warn',
					/* translators: %d: number of pages. */
					'title'   => sprintf( _n( '%d page still shows Ecwid products', '%d pages still show Ecwid products', count( $pages ), 'wp-easycart' ), count( $pages ) ),
					'text'    => __( 'Edit each one to use WP EasyCart’s product block or shortcode instead.', 'wp-easycart' ),
					'actions' => array(),
					'pages'   => $pages,
				);
			}
			$connection = wp_easycart_import_ecwid::connection();
			if ( $connection && 'key' === $connection['via'] && ! $trial ) {
				$steps[] = array(
					'key'     => 'key',
					'state'   => 'info',
					'title'   => __( 'Disconnect your Ecwid key when you’re done', 'wp-easycart' ),
					'text'    => __( 'Keep it while both stores run side by side, so an import can update prices and stock. Disconnecting keeps every product.', 'wp-easycart' ),
					'actions' => array(
						array(
							'label'   => __( 'Disconnect', 'wp-easycart' ),
							'do'      => 'disconnect',
							'confirm' => __( 'Forget your Ecwid key? Your imported products stay.', 'wp-easycart' ),
						),
					),
				);
			}
			if ( ! $trial ) {
				$steps[] = array(
					'key'     => 'plan',
					'state'   => 'info',
					'title'   => __( 'Cancel your Ecwid plan when you’re happy', 'wp-easycart' ),
					'text'    => __( 'In your Ecwid control panel. Your products stay in WP EasyCart.', 'wp-easycart' ),
					'actions' => array(),
				);
			}
			/**
			 * The report's steps after an Ecwid import.
			 *
			 * @since 6.0.9
			 * @param array      $steps Steps.
			 * @param array|null $job   The run.
			 */
			return (array) apply_filters( 'wp_easycart_import_ecwid_next_steps', $steps, $job );
		}
	}

	wp_easycart_import_ecwid_site::init();

endif;
