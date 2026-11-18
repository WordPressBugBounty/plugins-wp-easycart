<?php
/**
 * WP EasyCart Admin — Store setup ( 6.0.7, guided setup; plan and D1–D25 https://claude.ai/artifact/Rc5zURNPsCVMxten8S6enz ).
 *
 * Settings opens on the Store setup overview ( D1 ): each area ( products, shipping, tax, payments, checkout and accounts, emails and
 * documents, the storefront ) in one sentence worked out from its settings each time ( D3 ), "Worth a look" for real problems only
 * ( Fix, Not now: D17 ), and the recent changes with Undo ( D13 ), then every settings page under "All settings". An area with a
 * setup page ( settings subpage setup-<area> ) leads its settings group in the sidebar, and its page is drawn here: the summary, the
 * area's own questions and steps, its customer preview, Fine-tune ( the settings that apply, drawn by the settings engine ) and
 * links to the settings pages that hold the rest.
 *
 * Nothing changes on update: the overview only describes; the pages write only when someone saves there ( every save is in the
 * settings history ). Areas are registered through filter wp_easycart_setup_areas.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'ecv2_setup_guard' ) ) {
	/** Capability + nonce guard for every Store setup AJAX handler. Dies on failure. */
	function ecv2_setup_guard() {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_settings' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
		}
		check_ajax_referer( wp_easycart_admin_setup::NONCE, 'nonce' );
	}
}

if ( ! class_exists( 'wp_easycart_admin_setup' ) ) :

	class wp_easycart_admin_setup {

		const NONCE = 'wp-easycart-ecv2-setup';

		/** Problems put aside with Not now: id => the signature put aside ( a changed problem shows again ). */
		const NOT_NOW_OPTION = 'wp_easycart_setup_not_now';

		/** The areas, built once a request. */
		private static $areas = null;

		public static function init() {
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 6 );
			add_filter( 'wp_easycart_settings_home_catalog', array( __CLASS__, 'catalog' ) );
			add_action( 'wp_ajax_ecv2_setup_not_now', array( __CLASS__, 'ajax_not_now' ) );
			add_action( 'wp_ajax_ecv2_setup_undo', array( __CLASS__, 'ajax_undo' ) );
			add_action( 'wp_ajax_ecv2_setup_parts', array( __CLASS__, 'ajax_parts' ) );
			add_action( 'admin_init', array( __CLASS__, 'old_address' ), 1 );
			/* The recommended tax settings keep their own snapshot: their Apply is listed in the settings history and undone from it. */
			add_action( 'wp_easycart_tax_setup_applied', array( __CLASS__, 'record_tax_setup' ), 10, 2 );
			add_action( 'wp_easycart_tax_setup_undone', array( __CLASS__, 'tax_setup_undone' ) );
			add_filter( 'wp_easycart_settings_history_undo_tax_setup', array( __CLASS__, 'undo_tax_setup' ), 10, 2 );
		}

		/**
		 * The old address of a setup page that is now drawn in place of its settings page ( 6.0.7 D1: Store setup › Checkout became
		 * Settings › Checkout ) goes to the page, its anchor kept by the browser. A link to a setting on a page it has moved from
		 * ( &highlight=<key>: Integrations' tags moved to Analytics & ads ) goes to the page that declares it now.
		 */
		public static function old_address() {
			if ( wp_doing_ajax() || ! isset( $_GET['page'], $_GET['subpage'] ) || 'wp-easycart-settings' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
				return;
			}
			$sub = sanitize_key( wp_unslash( $_GET['subpage'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
			$key = isset( $_GET['highlight'] ) ? sanitize_key( wp_unslash( $_GET['highlight'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
			if ( '' !== $key && class_exists( 'wp_easycart_admin_settings_registry' ) && method_exists( 'wp_easycart_admin_settings_registry', 'page_of' ) && wp_easycart_admin_settings_registry::has( $sub ) ) {
				/* 6.0.7: a setting another setup page draws opens there ( Checkout's guest checkout on Accounts ); its declared page's
				   full list ( &view=all ) stays where it is. */
				$all = isset( $_GET['view'] ) && 'all' === sanitize_key( wp_unslash( $_GET['view'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
				$now = $all ? '' : self::drawn_on( $key );
				if ( '' === $now && ! wp_easycart_admin_settings_registry::field( $sub, $key ) ) {
					$now = wp_easycart_admin_settings_registry::page_of( $key );
				}
				if ( '' !== $now && $now !== $sub ) {
					wp_safe_redirect( add_query_arg( 'highlight', $key, admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . $now ) ) );
					exit;
				}
			}
			if ( 0 !== strpos( $sub, 'setup-' ) || 'setup-wizard' === $sub ) {
				return;
			}
			$area = self::area( substr( $sub, 6 ) );
			if ( $area && '' !== $area->page_slug() && $area->has_page() ) {
				/* 6.0.7: the rest of the address goes with it ( a Connect return's success code, &gateway= ). */
				$keep = array();
				foreach ( wp_unslash( $_GET ) as $name => $value ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only routing; each kept value is cleaned below.
					if ( ! in_array( $name, array( 'page', 'subpage' ), true ) && is_scalar( $value ) ) {
						$keep[ sanitize_key( $name ) ] = rawurlencode( sanitize_text_field( (string) $value ) );
					}
				}
				wp_safe_redirect( add_query_arg( $keep, $area->url() ) );
				exit;
			}
		}

		/** Where the next tax recommendation Apply was made ( a setup page sets it before applying ). */
		public static $tax_setup_source = 'tax_setup';

		/** Each area's way and status as last described ( D16: the weekly check-in reads it; WP-Cron has no admin to ask ). */
		const SNAPSHOT_OPTION = 'wp_easycart_setup_snapshot';

		/**
		 * Areas described in this request: slug => array( status, way ).
		 *
		 * @var array
		 */
		private static $seen = array();

		/**
		 * List an Apply of the recommended tax settings in the settings history ( one row per change, undone together ).
		 *
		 * @param array $rec     The recommendation.
		 * @param array $changes What changed ( key, label, from, to ).
		 */
		public static function record_tax_setup( $rec, $changes ) {
			if ( ! class_exists( 'wp_easycart_settings_history' ) || ! class_exists( 'wp_easycart_tax_setup' ) ) {
				return;
			}
			$snap = wp_easycart_tax_setup::undo_available();
			$time = $snap ? (int) $snap['time'] : 0;
			foreach ( (array) $changes as $change ) {
				$change = wp_parse_args(
					(array) $change,
					array(
						'key'   => '',
						'label' => '',
						'from'  => '',
						'to'    => '',
					)
				);
				wp_easycart_settings_history::note(
					array(
						'kind'     => 'tax_setup',
						'key'      => 'snapshot:' . $time . ':' . sanitize_key( (string) $change['key'] ),
						'label'    => (string) $change['label'],
						'old'      => (string) $change['from'],
						'new'      => (string) $change['to'],
						'old_text' => (string) $change['from'],
						'new_text' => (string) $change['to'],
					)
				);
			}
			wp_easycart_settings_history::commit( self::$tax_setup_source );
		}

		/**
		 * Undo a listed Apply: the snapshot it took, once for all its rows; refused when a later Apply replaced it.
		 *
		 * @param mixed  $result Default answer.
		 * @param object $row    History row.
		 * @return true|WP_Error
		 */
		public static function undo_tax_setup( $result, $row ) {
			static $done = array();
			$parts       = explode( ':', (string) $row->setting_key );
			$time        = isset( $parts[1] ) ? (int) $parts[1] : 0;
			if ( isset( $done[ $time ] ) ) {
				return $done[ $time ];
			}
			$snap = class_exists( 'wp_easycart_tax_setup' ) ? wp_easycart_tax_setup::undo_available() : null;
			if ( ! $snap || ! $time || (int) $snap['time'] !== $time ) {
				$done[ $time ] = new WP_Error( 'replaced', __( 'A later change replaced it, or it is more than a week old.', 'wp-easycart' ) );
				return $done[ $time ];
			}
			self::$undoing_tax = true;
			$undone            = wp_easycart_tax_setup::undo();
			self::$undoing_tax = false;
			$done[ $time ]     = is_wp_error( $undone ) ? $undone : true;
			return $done[ $time ];
		}

		/** Set while the settings history itself undoes an Apply. */
		private static $undoing_tax = false;

		/**
		 * An Apply undone from Settings › Taxes: its history rows are marked undone.
		 *
		 * @param array $snap The snapshot put back.
		 */
		public static function tax_setup_undone( $snap ) {
			if ( self::$undoing_tax || ! class_exists( 'wp_easycart_settings_history' ) || ! wp_easycart_settings_history::ready() || ! is_array( $snap ) || empty( $snap['time'] ) ) {
				return;
			}
			global $wpdb;
			$wpdb->query( $wpdb->prepare( "UPDATE ec_settings_history SET undone_at = %s, undone_by = %d WHERE kind = 'tax_setup' AND undone_at IS NULL AND setting_key LIKE %s", gmdate( 'Y-m-d H:i:s' ), get_current_user_id(), $wpdb->esc_like( 'snapshot:' . (int) $snap['time'] . ':' ) . '%' ) );
		}

		/**
		 * Every area, in the overview's order.
		 *
		 * @return wp_easycart_admin_setup_area[] slug => area
		 */
		public static function areas() {
			if ( null !== self::$areas ) {
				return self::$areas;
			}
			$dir = EC_PLUGIN_DIRECTORY . '/admin/inc/setup/';
			require_once $dir . 'wp_easycart_admin_setup_area.php';
			$built_in = array(
				'store'      => 'wp_easycart_admin_setup_store',
				'products'   => 'wp_easycart_admin_setup_products',
				'accounts'   => 'wp_easycart_admin_setup_accounts',
				'protection' => 'wp_easycart_admin_setup_protection',
				'shipping'   => 'wp_easycart_admin_setup_shipping',
				'rates'      => 'wp_easycart_admin_setup_rates',
				'carriers'   => 'wp_easycart_admin_setup_carriers',
				'tax'        => 'wp_easycart_admin_setup_tax',
				'payments'   => 'wp_easycart_admin_setup_payments',
				'checkout'   => 'wp_easycart_admin_setup_checkout',
				'emails'     => 'wp_easycart_admin_setup_emails',
				'storefront' => 'wp_easycart_admin_setup_storefront',
				'marketing'  => 'wp_easycart_admin_setup_marketing', /* 6.0.7: Settings › Marketing ( stage grow: not on the overview ) */
				'newsletter' => 'wp_easycart_admin_setup_newsletter', /* 6.0.7: Settings › Email marketing, a part of Marketing */
				'analytics'  => 'wp_easycart_admin_setup_analytics', /* 6.0.7: Settings › Analytics & ads, a part of Marketing */
				'search'     => 'wp_easycart_admin_setup_search', /* 6.0.7: Settings › Search & AI, a part of Marketing */
				'documents'  => 'wp_easycart_admin_setup_documents', /* 6.0.7: Settings › Documents, a part of Emails and documents */
				'bookings'   => 'wp_easycart_admin_setup_bookings', /* 6.0.8: Settings › Bookings ( not on the overview; Store Status once the store takes bookings ) */
			);
			$areas    = array();
			foreach ( $built_in as $slug => $class ) {
				require_once $dir . $class . '.php';
				if ( class_exists( $class ) ) {
					$areas[ $slug ] = new $class();
				}
			}
			/**
			 * The Store setup areas ( slug => wp_easycart_admin_setup_area ). An extension may add an area or replace a built-in one.
			 *
			 * @since 6.0.7
			 * @param array $areas Areas.
			 */
			$areas = (array) apply_filters( 'wp_easycart_setup_areas', $areas );
			$out   = array();
			foreach ( $areas as $slug => $area ) {
				if ( $area instanceof wp_easycart_admin_setup_area ) {
					$out[ sanitize_key( $area->slug() ) ] = $area;
				}
			}
			$stages = array_keys( self::stages() );
			uasort(
				$out,
				function ( $a, $b ) use ( $stages ) {
					$sa = array_search( $a->stage(), $stages, true );
					$sb = array_search( $b->stage(), $stages, true );
					$sa = false === $sa ? 99 : $sa;
					$sb = false === $sb ? 99 : $sb;
					return ( $sa !== $sb ) ? $sa - $sb : $a->order() - $b->order();
				}
			);
			self::$areas = $out;
			return self::$areas;
		}

		/**
		 * One area, or null.
		 *
		 * @param string $slug Area.
		 * @return wp_easycart_admin_setup_area|null
		 */
		public static function area( $slug ) {
			$areas = self::areas();
			return isset( $areas[ $slug ] ) ? $areas[ $slug ] : null;
		}

		/** The overview's stages ( "How far setup goes" ). */
		public static function stages() {
			return array(
				'first_sale' => array(
					'title' => __( 'Before the first sale', 'wp-easycart' ),
					'hint'  => __( 'What a store needs to take an order', 'wp-easycart' ),
				),
				'how_buy'    => array(
					'title' => __( 'How customers buy', 'wp-easycart' ),
					'hint'  => __( 'Checkout, accounts and what customers receive', 'wp-easycart' ),
				),
				'storefront' => array(
					'title' => __( 'Your storefront', 'wp-easycart' ),
					'hint'  => __( 'Store, product, cart and account pages', 'wp-easycart' ),
				),
			);
		}

		/**
		 * The words for a summary status.
		 *
		 * @param string $status ready | attention | todo | off | own.
		 * @return string
		 */
		public static function status_label( $status ) {
			$labels = array(
				'ready'     => __( 'Ready', 'wp-easycart' ),
				'attention' => __( 'Worth a look', 'wp-easycart' ),
				'todo'      => __( 'Not set up', 'wp-easycart' ),
				'off'       => __( 'Off', 'wp-easycart' ),
				'own'       => __( 'Your own setup', 'wp-easycart' ),
			);
			return isset( $labels[ $status ] ) ? $labels[ $status ] : $labels['own'];
		}

		/**
		 * An area's summary, never failing the page ( an area's error is logged and its row says so ).
		 *
		 * @param wp_easycart_admin_setup_area $area Area.
		 * @return array status, sentence, lines, action
		 */
		public static function summary_of( $area ) {
			try {
				$summary = (array) $area->summary();
			} catch ( Throwable $e ) {
				error_log( 'WP EasyCart Store setup: ' . $area->slug() . ' summary failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- never break the Settings home.
				$summary = array(
					'status'   => 'own',
					'sentence' => __( 'This area could not be described here.', 'wp-easycart' ),
				);
			}
			$summary = wp_parse_args(
				$summary,
				array(
					'status'   => 'own',
					'sentence' => '',
					'lines'    => array(),
					'action'   => array(),
				)
			);
			self::remember( $area, $summary );
			return $summary;
		}

		/**
		 * Keep an area's way and status for the check-in, saved once at the end of the request and only when it changed.
		 *
		 * @since 6.0.7
		 * @param wp_easycart_admin_setup_area $area    Area.
		 * @param array                        $summary Its summary.
		 */
		private static function remember( $area, $summary ) {
			$way = '';
			try {
				$way = method_exists( $area, 'snapshot_way' ) ? (string) $area->snapshot_way() : '';
			} catch ( Throwable $e ) {
				$way = '';
			}
			if ( ! self::$seen ) {
				add_action( 'shutdown', array( __CLASS__, 'save_snapshot' ) );
			}
			self::$seen[ sanitize_key( $area->slug() ) ] = array(
				'status' => sanitize_key( (string) $summary['status'] ),
				'way'    => sanitize_key( $way ),
			);
		}

		/**
		 * Save the areas described in this request into the snapshot.
		 *
		 * @since 6.0.7
		 */
		public static function save_snapshot() {
			$old   = get_option( self::SNAPSHOT_OPTION, array() );
			$areas = ( is_array( $old ) && isset( $old['areas'] ) && is_array( $old['areas'] ) ) ? $old['areas'] : array();
			$new   = array_merge( $areas, self::$seen );
			ksort( $new );
			ksort( $areas );
			if ( $new !== $areas ) {
				update_option(
					self::SNAPSHOT_OPTION,
					array(
						'at'    => time(),
						'areas' => $new,
					),
					false
				);
			}
		}

		/**
		 * Everything worth a look, without the problems put aside ( or only those, with $aside ).
		 *
		 * @param string|null $slug  One area, or every area.
		 * @param bool        $aside Return the problems put aside instead.
		 * @return array Items, each with area ( slug ) and area_title.
		 */
		public static function worth( $slug = null, $aside = false ) {
			$not_now = get_option( self::NOT_NOW_OPTION, array() );
			$not_now = is_array( $not_now ) ? $not_now : array();
			$out     = array();
			foreach ( self::areas() as $area_slug => $area ) {
				if ( null !== $slug && $slug !== $area_slug ) {
					continue;
				}
				try {
					$items = (array) $area->worth();
				} catch ( Throwable $e ) {
					error_log( 'WP EasyCart Store setup: ' . $area_slug . ' checks failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- never break the Settings home.
					$items = array();
				}
				foreach ( $items as $item ) {
					$item = wp_parse_args(
						(array) $item,
						array(
							'id'        => '',
							'signature' => '',
							'tone'      => 'warn',
							'title'     => '',
							'text'      => '',
							'fix_label' => '',
							'fix_url'   => '',
						)
					);
					if ( '' === $item['id'] ) {
						continue;
					}
					$is_aside = isset( $not_now[ $item['id'] ] ) && (string) $not_now[ $item['id'] ] === (string) $item['signature'];
					if ( $is_aside !== $aside ) {
						continue;
					}
					$item['area']       = $area_slug;
					$item['area_title'] = $area->title();
					$out[]              = $item;
				}
			}
			$weight = array(
				'bad'  => 0,
				'warn' => 1,
				'info' => 2,
			);
			usort(
				$out,
				function ( $a, $b ) use ( $weight ) {
					return ( isset( $weight[ $a['tone'] ] ) ? $weight[ $a['tone'] ] : 3 ) - ( isset( $weight[ $b['tone'] ] ) ? $weight[ $b['tone'] ] : 3 );
				}
			);
			return $out;
		}

		/* ---- Routing and assets ---- */

		/**
		 * Whether this request asks for the declared settings page an area is drawn in place of: &view=all ( the area's All settings
		 * link ), or &highlight= naming a setting the area's page doesn't draw ( a search result ).
		 *
		 * @since 6.0.7
		 * @param wp_easycart_admin_setup_area $area Area.
		 * @return bool
		 */
		public static function wants_all_settings( $area ) {
			if ( isset( $_GET['view'] ) && 'all' === sanitize_key( wp_unslash( $_GET['view'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
				return true;
			}
			if ( isset( $_GET['highlight'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
				$key = sanitize_text_field( wp_unslash( $_GET['highlight'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
				return '' !== $key && ! $area->draws_key( $key );
			}
			return false;
		}

		/** Settings a setup page lends to another: key => the settings subpage of the page that draws it ( drawn_on() ). */
		private static $lent = null;

		/**
		 * The settings subpage of the setup page that draws a setting its declared page lends out ( lent_keys(), borrowed_keys() ),
		 * or '': the admin search and old links open it there.
		 *
		 * @since 6.0.7
		 * @param string $key Setting key.
		 * @return string
		 */
		public static function drawn_on( $key ) {
			if ( null === self::$lent ) {
				self::$lent = array();
				$borrowers  = array();
				foreach ( self::areas() as $area ) {
					if ( ! $area->has_page() ) {
						continue;
					}
					foreach ( (array) $area->borrowed_keys() as $borrowed => $from ) {
						if ( ! isset( $borrowers[ $borrowed ] ) ) {
							$borrowers[ $borrowed ] = '' !== $area->page_slug() ? $area->page_slug() : 'setup-' . $area->slug();
						}
					}
				}
				foreach ( self::areas() as $area ) {
					foreach ( (array) $area->lent_keys() as $lent ) {
						if ( isset( $borrowers[ $lent ] ) ) {
							self::$lent[ $lent ] = $borrowers[ $lent ];
						}
					}
				}
			}
			return isset( self::$lent[ $key ] ) ? self::$lent[ $key ] : '';
		}

		/**
		 * The setup page this request shows ( settings subpage setup-<area> ), or ''.
		 *
		 * @return string Area slug.
		 */
		public static function current_area() {
			if ( ! is_admin() || ! isset( $_GET['page'], $_GET['subpage'] ) || 'wp-easycart-settings' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
				return '';
			}
			$sub = sanitize_key( wp_unslash( $_GET['subpage'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
			foreach ( self::areas() as $area ) {
				if ( '' !== $area->page_slug() && $sub === $area->page_slug() && $area->has_page() ) {
					if ( self::wants_all_settings( $area ) ) {
						return ''; /* 6.0.7: the declared page itself ( All settings, or a search result for a setting the page doesn't draw ) */
					}
					return $area->slug(); /* 6.0.7: an area drawn in place of a settings page, at its address ( Store details ) */
				}
			}
			if ( 0 !== strpos( $sub, 'setup-' ) || 'setup-wizard' === $sub ) {
				return '';
			}
			$area = self::area( substr( $sub, 6 ) );
			return ( $area && $area->has_page() ) ? $area->slug() : '';
		}

		/** Whether this request shows the Settings home ( the overview ). */
		private static function on_home() {
			return class_exists( 'wp_easycart_admin_settings_page_v2' ) && 'home' === wp_easycart_admin_settings_page_v2::current_slug();
		}

		/** Scripts and styles for the overview and the setup pages. */
		public static function enqueue() {
			$area_slug = self::current_area();
			if ( '' === $area_slug && ! self::on_home() ) {
				return;
			}
			$css = plugins_url( '/admin/css/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			$js  = plugins_url( '/admin/js/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			wp_easycart_admin_settings_page_v2::enqueue();
			wp_enqueue_style( 'wp_easycart_admin_setup_v2_css', $css . 'setup-v2.css', array( 'wp_easycart_admin_settings_page_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_admin_setup_v2_js', $js . 'setup-v2.js', array( 'jquery', 'wp_easycart_admin_settings_page_v2_js' ), EC_CURRENT_VERSION, true );
			wp_localize_script(
				'wp_easycart_admin_setup_v2_js',
				'ecsu_vars',
				array(
					'ajax'  => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( self::NONCE ),
					'area'  => $area_slug,
					'i18n'  => array(
						'working'      => __( 'Working…', 'wp-easycart' ),
						'failed'       => __( 'The request failed. Reload the page and try again.', 'wp-easycart' ),
						'undone'       => __( 'Undone.', 'wp-easycart' ),
						'saved'        => __( 'Saved.', 'wp-easycart' ),
						'combo_search' => __( 'Type to search', 'wp-easycart' ),
						/* translators: %s: what was typed */
						'combo_none'   => __( 'Nothing matches “%s”.', 'wp-easycart' ),
					),
				)
			);
			if ( '' === $area_slug ) {
				return;
			}
			$area = self::area( $area_slug );
			$fine = $area->fine_tune();
			/* The Fine-tune rows' own settings page assets ( a page's 'enqueue', e.g. Shipping settings' carrier script ). */
			if ( '' !== $fine['page'] && class_exists( 'wp_easycart_admin_settings_registry' ) ) {
				$page = wp_easycart_admin_settings_registry::page( $fine['page'] );
				if ( $page && isset( $page['enqueue'] ) && is_callable( $page['enqueue'] ) ) {
					call_user_func( $page['enqueue'], $page );
				}
				/* 6.0.8 ( #805 ): and its sections' own, as the page itself loads them ( WP EasyCart PRO's Royal Mail editor on Carriers &
				   labels had no styles or script: its section declares them ). */
				if ( $page && ! empty( $page['sections'] ) && is_array( $page['sections'] ) ) {
					foreach ( $page['sections'] as $section ) {
						if ( is_array( $section ) && isset( $section['enqueue'] ) && is_callable( $section['enqueue'] ) ) {
							call_user_func( $section['enqueue'], $page, $section );
						}
					}
				}
			}
			$area->enqueue();
		}

		/**
		 * The sidebar's settings list: each setup page leads its group ( D1 ).
		 *
		 * @param array $pages Catalog.
		 * @return array
		 */
		public static function catalog( $pages ) {
			foreach ( self::areas() as $slug => $area ) {
				if ( ! $area->has_page() || '' === $area->group() ) {
					continue;
				}
				$pages[ 'setup-' . $slug ] = array(
					'group'       => $area->group(),
					'order'       => (int) $area->nav_order(),
					'icon'        => 'admin-generic',
					'title'       => $area->nav_title(),
					'description' => $area->description(),
					'legacy'      => false,
					'setup'       => true,
					'url'         => $area->url(),
				);
			}
			return $pages;
		}

		/* ---- The overview ( Settings home ) ---- */

		/** The Store setup overview, worth a look and recent changes, above "All settings" on the Settings home. */
		public static function render_overview() {
			?>
		<div class="ecsu-home" id="ecsu_home">
			<?php self::print_overview(); ?>
			<div id="ecsu_worth_wrap"><?php self::print_worth( null ); ?></div>
			<?php
			if ( class_exists( 'wp_easycart_admin_setup_grow' ) ) {
				wp_easycart_admin_setup_grow::print_section(); /* 6.0.7 Part 3: marketing and search ideas, not setup */
			}
			if ( class_exists( 'wp_easycart_admin_features' ) ) {
				wp_easycart_admin_features::print_section(); /* 6.0.8: More features ( bookings ), each with its switch */
			}
			self::print_history_card( array(), __( 'Recent changes', 'wp-easycart' ) );
			?>
		</div>
		<div class="ecsu-section-head ecsu-all-head" id="ecsu_all_settings">
			<h2><?php esc_html_e( 'All settings', 'wp-easycart' ); ?></h2>
			<span><?php esc_html_e( 'Every settings page, by group.', 'wp-easycart' ); ?></span>
		</div>
			<?php
		}

		/** The overview's stages, one row per area ( drawn again after a change: parts() ). */
		private static function print_overview() {
			$by = array();
			foreach ( self::areas() as $slug => $area ) {
				if ( '' !== $area->parent() ) {
					continue; /* 6.0.7: a part of another area ( Rates, Carriers & labels: Shipping ) */
				}
				$by[ $area->stage() ][ $slug ] = $area;
			}
			?>
		<section class="ecsu-overview" id="ecsu_overview" aria-labelledby="ecsu_overview_title">
			<div class="ecsu-section-head">
				<h2 id="ecsu_overview_title"><?php esc_html_e( 'Store setup', 'wp-easycart' ); ?></h2>
				<span><?php esc_html_e( 'What your store does now, area by area.', 'wp-easycart' ); ?></span>
			</div>
			<?php foreach ( self::stages() as $stage => $info ) : ?>
				<?php
				if ( empty( $by[ $stage ] ) ) {
					continue;
				}
				?>
				<div class="ecsu-stage">
					<h3 class="ecsu-stage-title"><?php echo esc_html( $info['title'] ); ?> <span><?php echo esc_html( $info['hint'] ); ?></span></h3>
					<ul class="ecsu-areas">
						<?php foreach ( $by[ $stage ] as $slug => $area ) : ?>
							<?php self::print_area_row( $area ); ?>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endforeach; ?>
		</section>
			<?php
		}

		/**
		 * One area's row on the overview.
		 *
		 * @param wp_easycart_admin_setup_area $area Area.
		 */
		private static function print_area_row( $area ) {
			$summary = self::summary_of( $area );
			$svg     = class_exists( 'wp_easycart_admin_settings_icons' ) ? wp_easycart_admin_settings_icons::svg( $area->icon() ) : '';
			$action  = wp_parse_args(
				(array) $summary['action'],
				array(
					'label' => __( 'Open', 'wp-easycart' ),
					'url'   => $area->url(),
				)
			);
			?>
		<li class="ecsu-area is-<?php echo esc_attr( $summary['status'] ); ?>" data-area="<?php echo esc_attr( $area->slug() ); ?>">
			<span class="ecsu-area-ic" aria-hidden="true"><?php echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG from wp_easycart_admin_settings_icons. ?></span>
			<span class="ecsu-area-text">
				<b class="ecsu-area-title"><?php echo esc_html( $area->title() ); ?></b>
				<span class="ecsu-area-sum"><?php echo esc_html( $summary['sentence'] ); ?></span>
				<?php foreach ( array_slice( (array) $summary['lines'], 0, 2 ) as $line ) : ?>
					<span class="ecsu-area-line"><?php echo esc_html( $line ); ?></span>
				<?php endforeach; ?>
			</span>
			<span class="ecsu-chip is-<?php echo esc_attr( $summary['status'] ); ?>"><?php echo esc_html( self::status_label( $summary['status'] ) ); ?></span>
			<a class="ecv2-btn<?php echo 'todo' === $summary['status'] ? ' ecv2-btn-primary' : ''; ?> ecsu-area-btn" href="<?php echo esc_url( $action['url'] ); ?>"><?php echo esc_html( $action['label'] ); ?><span class="screen-reader-text"> <?php echo esc_html( $area->title() ); ?></span></a>
		</li>
			<?php
		}

		/**
		 * "Worth a look": real problems, each with Fix and Not now, and the ones put aside behind a link.
		 *
		 * @param string|null $slug One area, or every area.
		 */
		public static function print_worth( $slug ) {
			$items = self::worth( $slug );
			$aside = self::worth( $slug, true );
			/* 6.0.7: an area's own page leaves out what it already leads with ( page_hides_worth() ). */
			$area = null !== $slug ? self::area( $slug ) : null;
			$hide = ( $area && method_exists( $area, 'page_hides_worth' ) ) ? (array) $area->page_hides_worth() : array();
			if ( $hide ) {
				$keep  = function ( $item ) use ( $hide ) {
					return ! in_array( $item['id'], $hide, true );
				};
				$items = array_values( array_filter( $items, $keep ) );
				$aside = array_values( array_filter( $aside, $keep ) );
			}
			if ( ! $items && ! $aside ) {
				return;
			}
			?>
		<section class="ecsu-worth" id="ecsu_worth" data-area="<?php echo esc_attr( (string) $slug ); ?>" aria-labelledby="ecsu_worth_title">
			<div class="ecsu-section-head">
				<h2 id="ecsu_worth_title"><?php esc_html_e( 'Worth a look', 'wp-easycart' ); ?></h2>
				<?php
				if ( ! $items ) :
					?>
					<span><?php esc_html_e( 'Nothing needs you now.', 'wp-easycart' ); ?></span><?php endif; ?>
			</div>
			<?php if ( $items ) : ?>
				<ul class="ecsu-worth-list">
					<?php foreach ( $items as $item ) : ?>
						<li class="ecsu-worth-item is-<?php echo esc_attr( $item['tone'] ); ?>">
							<span class="ecsu-dot" aria-hidden="true"></span>
							<span class="ecsu-worth-text">
								<b><?php echo esc_html( $item['title'] ); ?></b>
								<span><?php echo esc_html( $item['text'] ); ?>
								<?php
								if ( null === $slug ) :
									?>
									<em class="ecsu-worth-area"><?php echo esc_html( $item['area_title'] ); ?></em><?php endif; ?></span>
							</span>
							<span class="ecsu-worth-actions">
								<?php
								if ( '' !== $item['fix_url'] ) :
									?>
									<a class="ecv2-btn ecv2-btn-primary" href="<?php echo esc_url( $item['fix_url'] ); ?>"><?php echo esc_html( '' !== $item['fix_label'] ? $item['fix_label'] : __( 'Fix', 'wp-easycart' ) ); ?></a><?php endif; ?>
								<button type="button" class="ecv2-btn ecsu-btn-quiet" data-ecsu-notnow="<?php echo esc_attr( $item['id'] ); ?>" data-signature="<?php echo esc_attr( $item['signature'] ); ?>"><?php esc_html_e( 'Not now', 'wp-easycart' ); ?></button>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( $aside ) : ?>
				<details class="ecsu-aside-list">
					<?php /* translators: %s: number of problems */ ?>
					<summary><?php echo esc_html( sprintf( _n( '%s put aside', '%s put aside', count( $aside ), 'wp-easycart' ), number_format_i18n( count( $aside ) ) ) ); ?></summary>
					<ul>
						<?php foreach ( $aside as $item ) : ?>
							<li><span><?php echo esc_html( $item['title'] ); ?></span> <button type="button" class="ecsu-link" data-ecsu-restore="<?php echo esc_attr( $item['id'] ); ?>"><?php esc_html_e( 'Bring back', 'wp-easycart' ); ?></button></li>
						<?php endforeach; ?>
					</ul>
				</details>
			<?php endif; ?>
		</section>
			<?php
		}

		/**
		 * Recent changes with Undo.
		 *
		 * @param array  $args  wp_easycart_settings_history::batches() arguments.
		 * @param string $title Heading.
		 */
		public static function print_history_card( $args, $title ) {
			if ( ! class_exists( 'wp_easycart_settings_history' ) || ! wp_easycart_settings_history::ready() ) {
				return;
			}
			$args = wp_parse_args( (array) $args, array( 'limit' => 6 ) );
			?>
		<section class="ecsu-history" id="ecsu_history" data-args="<?php echo esc_attr( wp_json_encode( $args ) ); ?>" aria-labelledby="ecsu_history_title">
			<div class="ecsu-section-head">
				<h2 id="ecsu_history_title"><?php echo esc_html( $title ); ?></h2>
				<?php /* translators: %d: number of days */ ?>
				<span><?php echo esc_html( sprintf( __( 'Kept for %d days. Undo puts a change back.', 'wp-easycart' ), wp_easycart_settings_history::DAYS ) ); ?></span>
			</div>
			<div class="ecsu-history-body" id="ecsu_history_body"><?php self::print_history( $args ); ?></div>
		</section>
			<?php
		}

		/**
		 * The batches of a history card.
		 *
		 * @param array $args wp_easycart_settings_history::batches() arguments.
		 */
		public static function print_history( $args ) {
			$batches = wp_easycart_settings_history::batches( $args );
			if ( ! $batches ) {
				echo '<p class="ecsu-empty">' . esc_html__( 'No changes in the last 30 days.', 'wp-easycart' ) . '</p>';
				return;
			}
			echo '<ul class="ecsu-history-list">';
			foreach ( $batches as $batch ) {
				$rows  = $batch['rows'];
				$shown = array_slice( $rows, 0, 3 );
				$when  = function_exists( 'wp_easycart_admin_date' ) ? wp_easycart_admin_date( strtotime( get_date_from_gmt( $batch['changed_at'] ) ), 'day_time' ) : get_date_from_gmt( $batch['changed_at'] );
				echo '<li class="ecsu-history-item' . ( $batch['undone'] ? ' is-undone' : '' ) . '">';
				echo '<div class="ecsu-history-changes">';
				foreach ( $shown as $row ) {
					$label = '' !== $row['label'] ? $row['label'] : $row['key'];
					echo '<span class="ecsu-history-change"><b>' . esc_html( $label ) . '</b>';
					if ( '' !== $row['old_text'] || '' !== $row['new_text'] ) {
						echo ' <span class="ecsu-history-from">' . esc_html( '' !== $row['old_text'] ? $row['old_text'] : __( '( empty )', 'wp-easycart' ) ) . '</span> <span aria-hidden="true">→</span><span class="screen-reader-text">' . esc_html__( 'to', 'wp-easycart' ) . '</span> <span class="ecsu-history-to">' . esc_html( '' !== $row['new_text'] ? $row['new_text'] : __( '( empty )', 'wp-easycart' ) ) . '</span>';
					} else {
						echo ' <span class="ecsu-history-from">' . esc_html__( 'changed', 'wp-easycart' ) . '</span>';
					}
					echo '</span>';
				}
				if ( count( $rows ) > 3 ) {
					/* translators: %s: number of further changes */
					echo '<span class="ecsu-history-more">' . esc_html( sprintf( _n( 'and %s more change', 'and %s more changes', count( $rows ) - 3, 'wp-easycart' ), number_format_i18n( count( $rows ) - 3 ) ) ) . '</span>';
				}
				echo '</div>';
				echo '<div class="ecsu-history-meta"><span>' . esc_html( $batch['user'] . ' · ' . $when . ' · ' . self::source_label( $batch['source'], $rows ) ) . '</span>';
				if ( $batch['undone'] ) {
					echo '<span class="ecsu-chip is-off">' . esc_html__( 'Undone', 'wp-easycart' ) . '</span>';
				} elseif ( $batch['can_undo'] ) {
					echo '<button type="button" class="ecv2-btn ecsu-btn-quiet" data-ecsu-undo="' . esc_attr( $batch['id'] ) . '">' . esc_html__( 'Undo', 'wp-easycart' ) . '</button>';
				}
				echo '</div></li>';
			}
			echo '</ul>';
		}

		/**
		 * Where a batch was made, in words.
		 *
		 * @param string $source Source.
		 * @param array  $rows   Its rows ( their settings page ).
		 * @return string
		 */
		public static function source_label( $source, $rows = array() ) {
			if ( 0 === strpos( $source, 'setup-' ) ) {
				$area = self::area( substr( $source, 6 ) );
				if ( $area ) {
					return $area->nav_title();
				}
			}
			if ( 'undo' === $source ) {
				return __( 'Undo', 'wp-easycart' );
			}
			if ( 'wizard' === $source ) {
				return __( 'Setup wizard', 'wp-easycart' );
			}
			if ( 'tax_setup' === $source ) {
				return __( 'Recommended tax settings', 'wp-easycart' );
			}
			if ( 'assistant' === $source ) {
				return __( 'Your AI assistant', 'wp-easycart' ); /* 6.0.7: wp_easycart_abilities */
			}
			if ( 'api' === $source ) {
				return __( 'WP EasyCart API', 'wp-easycart' ); /* 6.0.7: a key or app's change ( wp_easycart_settings_history_load() ) */
			}
			if ( 'option-sets' === $source ) {
				return __( 'Option sets', 'wp-easycart' ); /* 6.0.7: Merge copies ( wp_easycart_admin_option_builder::merge() ) */
			}
			if ( 'product-photos' === $source ) {
				return __( 'Product photos', 'wp-easycart' ); /* 6.0.8: Diagnostics › Product photos' fixes ( wp_easycart_product_photo_fixes ) */
			}
			$page = isset( $rows[0]['page'] ) ? (string) $rows[0]['page'] : '';
			if ( '' !== $page && class_exists( 'wp_easycart_admin_settings_registry' ) && wp_easycart_admin_settings_registry::has( $page ) ) {
				$decl = wp_easycart_admin_settings_registry::page( $page );
				return (string) $decl['title'];
			}
			return __( 'Settings', 'wp-easycart' );
		}

		/* ---- A setup page ---- */

		/**
		 * A setup page ( settings subpage setup-<area> ).
		 *
		 * @param string $slug Area.
		 */
		public static function render( $slug ) {
			$area = self::area( $slug );
			if ( ! $area || ! $area->has_page() ) {
				echo '<div class="ecv2-wrap"><p>' . esc_html__( 'This setup page is not available.', 'wp-easycart' ) . '</p></div>';
				return;
			}
			ob_start();
			$area->render_preview();
			$preview = trim( (string) ob_get_clean() );
			/* 6.0.7: a link to a setting the page doesn't draw, or to a section it has no part for, opens the declared page's full list
			   ( setup-v2.js land() ). */
			$declared = $area->page_slug();
			if ( '' === $declared ) {
				$fine     = (array) $area->fine_tune();
				$declared = isset( $fine['page'] ) ? (string) $fine['page'] : '';
			}
			$all_url = ( '' !== $declared && class_exists( 'wp_easycart_admin_settings_registry' ) && wp_easycart_admin_settings_registry::has( $declared ) ) ? add_query_arg( 'view', 'all', admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . $declared ) ) : '';
			$hl      = isset( $_GET['highlight'] ) ? sanitize_key( wp_unslash( $_GET['highlight'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
			$hl_page = ( '' !== $hl && class_exists( 'wp_easycart_admin_settings_registry' ) && method_exists( 'wp_easycart_admin_settings_registry', 'page_of' ) ) ? wp_easycart_admin_settings_registry::page_of( $hl ) : '';
			?>
		<div class="ecv2-wrap ecsu-wrap" id="ecsu" data-area="<?php echo esc_attr( $area->slug() ); ?>" data-all-url="<?php echo esc_url( $all_url ); ?>" data-highlight-page="<?php echo esc_attr( $hl_page ); ?>">
			<?php
			$crumb = wp_parse_args(
				(array) $area->crumb(),
				array(
					'label' => __( 'Store setup', 'wp-easycart' ),
					'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=home' ) . '#ecsu_overview',
				)
			);
			ob_start();
			$area->print_header_actions();
			$header_actions = trim( (string) ob_get_clean() );
			?>
			<div class="ecv2-page-header ecst-header">
				<div class="ecv2-page-header-left">
					<nav class="ecst-crumb" aria-label="<?php esc_attr_e( 'Breadcrumb', 'wp-easycart' ); ?>"><a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=home' ) ); ?>"><?php esc_html_e( 'Settings', 'wp-easycart' ); ?></a><span aria-hidden="true"> › </span><a href="<?php echo esc_url( $crumb['url'] ); ?>"><?php echo esc_html( $crumb['label'] ); ?></a></nav>
					<h1 class="ecv2-page-title"><?php echo esc_html( $area->title() ); ?></h1>
					<?php
					if ( '' !== $area->description() ) :
						?>
						<div class="ecst-desc"><?php echo esc_html( $area->description() ); ?></div><?php endif; ?>
				</div>
				<?php if ( '' !== $header_actions ) : ?>
					<div class="ecv2-page-header-right ecst-header-right"><?php echo $header_actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the area escapes what it prints. ?></div>
				<?php endif; ?>
			</div>
			<?php $area->print_header_after(); ?>

			<?php self::print_summary( $area ); ?>

			<div id="ecsu_worth_wrap"><?php self::print_worth( $area->slug() ); ?></div>

			<div class="ecsu-layout<?php echo '' !== $preview ? ' has-preview' : ''; ?>" id="ecsu_layout">
				<div class="ecsu-main" id="ecsu_main">
					<?php $area->render_page(); ?>
				</div>
				<aside class="ecsu-preview" id="ecsu_preview" aria-label="<?php esc_attr_e( 'What shoppers see', 'wp-easycart' ); ?>"<?php echo '' === $preview ? ' hidden' : ''; ?>><?php echo $preview; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the area escapes its own preview as it prints it. ?></aside>
			</div>

			<?php self::print_fine( $area ); ?>

			<?php
			$links = (array) $area->all_settings();
			/* 6.0.7: every page drawn in place of a settings page links its full list, so what a card leaves out is always a click away. */
			if ( '' !== $all_url && '' !== $area->page_slug() ) {
				$listed = false;
				foreach ( $links as $link ) {
					if ( is_array( $link ) && isset( $link['url'] ) && false !== strpos( (string) $link['url'], 'view=all' ) ) {
						$listed = true;
						break;
					}
				}
				if ( ! $listed ) {
					array_unshift(
						$links,
						array(
							/* translators: %s: settings page title, e.g. Checkout */
							'label' => sprintf( __( '%s, as one list', 'wp-easycart' ), $area->title() ),
							'url'   => $all_url,
							'desc'  => __( 'Every setting of this page in its section, the ones these cards draw too.', 'wp-easycart' ),
						)
					);
				}
			}
			?>
			<?php if ( $links ) : ?>
				<section class="ecsu-allset" aria-labelledby="ecsu_allset_title">
					<div class="ecsu-section-head">
						<h2 id="ecsu_allset_title"><?php esc_html_e( 'All settings', 'wp-easycart' ); ?></h2>
						<span><?php esc_html_e( 'Everything else, on the settings pages as before.', 'wp-easycart' ); ?></span>
					</div>
					<ul class="ecsu-allset-list">
						<?php foreach ( $links as $link ) : ?>
							<?php
							$link = wp_parse_args(
								(array) $link,
								array(
									'label' => '',
									'url'   => '',
									'desc'  => '',
								)
							);
							?>
							<li><a href="<?php echo esc_url( $link['url'] ); ?>"><b><?php echo esc_html( $link['label'] ); ?></b>
							<?php
							if ( '' !== $link['desc'] ) :
								?>
								<span><?php echo esc_html( $link['desc'] ); ?></span><?php endif; ?></a></li>
						<?php endforeach; ?>
					</ul>
				</section>
			<?php endif; ?>

			<?php self::print_history_card( self::history_args( $area ), __( 'Recent changes here', 'wp-easycart' ) ); ?>
		</div>
			<?php
		}

		/**
		 * A setup page's Recent changes: its own saves and the settings pages it covers.
		 *
		 * @param wp_easycart_admin_setup_area $area Area.
		 * @return array wp_easycart_settings_history::batches() arguments.
		 */
		private static function history_args( $area ) {
			return array(
				'sources' => array( 'setup-' . $area->slug() ),
				'pages'   => $area->history_pages(),
				'limit'   => 10,
			);
		}

		/**
		 * The summary card at the top of a setup page.
		 *
		 * @param wp_easycart_admin_setup_area $area Area.
		 */
		private static function print_summary( $area ) {
			$summary = self::summary_of( $area );
			?>
			<div class="ecsu-summary is-<?php echo esc_attr( $summary['status'] ); ?>" id="ecsu_summary" tabindex="-1">
				<span class="ecsu-chip is-<?php echo esc_attr( $summary['status'] ); ?>"><?php echo esc_html( self::status_label( $summary['status'] ) ); ?></span>
				<div class="ecsu-summary-text">
					<p class="ecsu-summary-sentence"><?php echo esc_html( $summary['sentence'] ); ?></p>
					<?php foreach ( (array) $summary['lines'] as $line ) : ?>
						<p class="ecsu-summary-line"><?php echo esc_html( $line ); ?></p>
					<?php endforeach; ?>
				</div>
			</div>
			<?php
		}

		/**
		 * The area's Fine-tune rows ( fine_tune() ), printed whenever the area has a settings page for them, so a change that brings
		 * rows in can draw them without a reload. data-keys names the rows shown ( parts() compares it ).
		 *
		 * @param wp_easycart_admin_setup_area $area Area.
		 */
		private static function print_fine( $area ) {
			$fine = self::fine_of( $area );
			if ( '' === $fine['page'] || ! class_exists( 'wp_easycart_admin_settings_page_v2' ) ) {
				return;
			}
			$head = '<div class="ecsu-section-head"><h2 id="ecsu_fine_title">' . esc_html__( 'Fine-tune', 'wp-easycart' ) . '</h2><span>' . esc_html__( 'The other settings that apply to how you work. Switches save as you change them.', 'wp-easycart' ) . '</span></div>';
			$args = array(
				'source' => 'setup-' . $area->slug(),
				'empty'  => $fine['empty'],
			);
			if ( $fine['groups'] ) {
				/* 6.0.7: rows for some stores only, each a box that is open while it applies, above the Fine-tune rows ( one embed a screen ). */
				$args['groups']      = $fine['groups'];
				$args['groups_head'] = '<div class="ecsu-section-head"><h2>' . esc_html( '' !== $fine['groups_title'] ? $fine['groups_title'] : __( 'For some stores', 'wp-easycart' ) ) . '</h2><span>' . esc_html( $fine['groups_text'] ) . '</span></div>';
				$args['rows_head']   = $fine['keys'] ? $head : '';
				$head                = '';
			}
			?>
			<?php
			/* 6.0.7: only drawers ( Carriers & labels' carrier details ) and no rows: nothing shows until a drawer opens. */
			$drawers = ! $fine['keys'] && $fine['groups'] && ! array_filter(
				$fine['groups'],
				function ( $group ) {
					return empty( $group['drawer'] );
				}
			);
			?>
			<section class="ecsu-fine<?php echo $fine['groups'] ? ' has-groups' : ''; ?><?php echo $drawers ? ' is-drawers' : ''; ?>" id="ecsu_fine" data-keys="<?php echo esc_attr( $fine['sig'] ); ?>" aria-labelledby="ecsu_fine_title"<?php echo ( $fine['keys'] || $fine['groups'] ) ? '' : ' hidden'; ?>>
				<?php echo $head; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
				<?php wp_easycart_admin_settings_page_v2::render_embedded( $fine['page'], $fine['keys'], $args ); ?>
			</section>
			<?php
		}

		/**
		 * An area's Fine-tune with every key filled in.
		 *
		 * @param wp_easycart_admin_setup_area $area Area.
		 * @return array page, keys ( list ), empty
		 */
		private static function fine_of( $area ) {
			$fine           = wp_parse_args(
				(array) $area->fine_tune(),
				array(
					'page'         => '',
					'keys'         => array(),
					'empty'        => '',
					'groups'       => array(),
					'groups_title' => '',
					'groups_text'  => '',
				)
			);
			$fine['keys']   = array_values( array_map( 'strval', (array) $fine['keys'] ) );
			$fine['groups'] = array_values( (array) $fine['groups'] );
			/* What the page shows: the rows, and each group's keys and state ( a change of either draws Fine-tune again ). */
			$fine['sig'] = implode( ',', $fine['keys'] );
			foreach ( $fine['groups'] as $group ) {
				$fine['sig'] .= '|' . ( isset( $group['id'] ) ? $group['id'] : '' ) . ':' . ( isset( $group['state'] ) ? $group['state'] : '' ) . ':' . implode( ',', isset( $group['keys'] ) ? (array) $group['keys'] : array() ) . ( empty( $group['sections'] ) ? '' : ':' . implode( ',', (array) $group['sections'] ) );
			}
			return $fine;
		}

		/**
		 * The parts of a setup page, or of the Settings home, that a change can alter, drawn again so the page follows a save without
		 * a reload ( 6.0.7: Matt, "changes should save dynamically" ). The browser swaps each into place ( setup-v2.js window.ecsu ).
		 *
		 * @param string $slug      Area, or '' for the Settings home.
		 * @param array  $history   The history card's arguments ( as the page printed them ).
		 * @param string $fine_keys The Fine-tune rows the page shows now: the rows come back only when the area's list changed.
		 * @return array part => html ( page: summary, worth, main, preview, fine, history; home: overview, worth, grow, history )
		 */
		public static function parts( $slug, $history = array(), $fine_keys = null ) {
			$parts   = array();
			$capture = function ( $callback ) {
				ob_start();
				call_user_func( $callback );
				return (string) ob_get_clean();
			};
			if ( '' === $slug ) {
				$parts['overview'] = $capture(
					function () {
						self::print_overview();
					}
				);
				$parts['worth']    = $capture(
					function () {
						self::print_worth( null );
					}
				);
				if ( class_exists( 'wp_easycart_admin_setup_grow' ) ) {
					$parts['grow'] = $capture( array( 'wp_easycart_admin_setup_grow', 'print_section' ) );
				}
			} else {
				$area = self::area( $slug );
				if ( ! $area || ! $area->has_page() ) {
					return array();
				}
				$parts['summary'] = $capture(
					function () use ( $area ) {
						self::print_summary( $area );
					}
				);
				$parts['worth']   = $capture(
					function () use ( $area ) {
						self::print_worth( $area->slug() );
					}
				);
				$parts['main']    = $capture( array( $area, 'render_page' ) );
				$parts['preview'] = trim( $capture( array( $area, 'render_preview' ) ) );
				$fine             = self::fine_of( $area );
				if ( null !== $fine_keys && '' !== $fine['page'] && $fine['sig'] !== (string) $fine_keys ) {
					$parts['fine'] = $capture(
						function () use ( $area ) {
							self::print_fine( $area );
						}
					);
				}
				if ( ! $history ) {
					$history = self::history_args( $area );
				}
			}
			if ( class_exists( 'wp_easycart_settings_history' ) && wp_easycart_settings_history::ready() ) {
				$history          = wp_parse_args( (array) $history, array( 'limit' => 6 ) );
				$parts['history'] = $capture(
					function () use ( $history ) {
						self::print_history( $history );
					}
				);
			}
			/**
			 * The parts of a setup page ( or the Settings home ) drawn again after a change.
			 *
			 * @since 6.0.7
			 * @param array  $parts part => html.
			 * @param string $slug  Area, or '' for the Settings home.
			 */
			return (array) apply_filters( 'wp_easycart_setup_parts', $parts, $slug );
		}

		/**
		 * The history card's arguments posted back by the page ( the ones it printed ), cleaned.
		 *
		 * @param string $json JSON.
		 * @return array
		 */
		private static function clean_history_args( $json ) {
			$args = json_decode( (string) $json, true );
			return is_array( $args ) ? array_intersect_key( $args, array_flip( array( 'limit', 'sources', 'pages' ) ) ) : array();
		}

		/* ---- AJAX ---- */

		/**
		 * The page's parts drawn again ( parts() ), asked right after a change: a request of its own, so every summary reads the
		 * settings as saved rather than what this request cached while it saved.
		 */
		public static function ajax_parts() {
			ecv2_setup_guard();
			$slug = isset( $_POST['area'] ) ? sanitize_key( wp_unslash( $_POST['area'] ) ) : '';
			$args = isset( $_POST['history'] ) ? self::clean_history_args( wp_unslash( $_POST['history'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; clean_history_args() keeps three keys and batches() sanitizes each value.
			$fine = isset( $_POST['fine'] ) ? sanitize_text_field( wp_unslash( $_POST['fine'] ) ) : null;
			if ( '' !== $slug && ! self::area( $slug ) ) {
				wp_send_json_error( array( 'message' => __( 'This setup page is not available.', 'wp-easycart' ) ) );
			}
			wp_send_json_success( array( 'parts' => self::parts( $slug, $args, $fine ) ) );
		}


		/** Put a problem aside ( Not now ) or bring it back; answers the Worth a look block again. */
		public static function ajax_not_now() {
			ecv2_setup_guard();
			$id      = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
			$do      = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : 'hide';
			$area    = isset( $_POST['area'] ) ? sanitize_key( wp_unslash( $_POST['area'] ) ) : '';
			$not_now = get_option( self::NOT_NOW_OPTION, array() );
			$not_now = is_array( $not_now ) ? $not_now : array();
			if ( '' === $id ) {
				wp_send_json_error( array( 'message' => __( 'Nothing to put aside.', 'wp-easycart' ) ) );
			}
			if ( 'restore' === $do ) {
				unset( $not_now[ $id ] );
			} else {
				$signature = '';
				foreach ( self::worth( '' !== $area ? $area : null ) as $item ) {
					if ( $item['id'] === $id ) {
						$signature = (string) $item['signature']; // the problem as it is now, never a signature sent by the browser
					}
				}
				$not_now[ $id ] = $signature;
			}
			update_option( self::NOT_NOW_OPTION, $not_now, false );
			ob_start();
			self::print_worth( '' !== $area ? $area : null );
			wp_send_json_success( array( 'html' => (string) ob_get_clean() ) );
		}

		/** Undo a batch of changes; answers what happened and the history card again. */
		public static function ajax_undo() {
			ecv2_setup_guard();
			$batch = isset( $_POST['batch'] ) ? preg_replace( '/[^a-f0-9]/', '', strtolower( sanitize_text_field( wp_unslash( $_POST['batch'] ) ) ) ) : '';
			$args  = isset( $_POST['args'] ) ? self::clean_history_args( wp_unslash( $_POST['args'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; clean_history_args() keeps three keys and batches() sanitizes each value.
			if ( '' === $batch ) {
				wp_send_json_error( array( 'message' => __( 'Nothing to undo.', 'wp-easycart' ) ) );
			}
			$result = wp_easycart_settings_history::undo( $batch );
			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			}
			if ( $result['undone'] && $result['skipped'] ) {
				/* translators: 1: number of settings put back, 2: settings left as they are */
				$message = sprintf( __( 'Put back %1$s. Left as they are: %2$s.', 'wp-easycart' ), implode( ', ', $result['undone'] ), implode( ', ', array_keys( $result['skipped'] ) ) );
			} elseif ( $result['undone'] ) {
				/* translators: %s: settings put back */
				$message = sprintf( __( 'Put back: %s.', 'wp-easycart' ), implode( ', ', $result['undone'] ) );
			} else {
				$why = array();
				foreach ( $result['skipped'] as $label => $reason ) {
					$why[] = $label . ': ' . $reason;
				}
				wp_send_json_error( array( 'message' => implode( ' ', $why ) ) );
			}
			ob_start();
			self::print_history( $args );
			wp_send_json_success(
				array(
					'message' => $message,
					'html'    => (string) ob_get_clean(),
				)
			);
		}

		/* ---- Store Status ( D17 ) ---- */

		/** Each area's summary sentence, for support ( Store Status ). */
		public static function store_status_rows() {
			foreach ( self::areas() as $area ) {
				if ( '' !== $area->parent() ) {
					continue;
				}
				$summary = self::summary_of( $area );
				if ( '' === (string) $summary['sentence'] ) {
					continue;
				}
				$class = in_array( $summary['status'], array( 'ready', 'own', 'off' ), true ) ? 'success' : 'warning';
				$icon  = ( 'success' === $class ) ? 'dashicons-yes' : 'dashicons-warning';
				echo '<div class="ec_status_' . esc_attr( $class ) . '"><div class="dashicons-before ' . esc_attr( $icon ) . '"></div><span class="ec_status_label"><b>' . esc_html( $area->title() ) . ':</b> ' . esc_html( $summary['sentence'] ) . ' <a href="' . esc_url( $area->url() ) . '">' . esc_html__( 'Open', 'wp-easycart' ) . '</a></span></div>';
			}
		}
	}

	wp_easycart_admin_setup::init();

	/* The built-in areas load with the frame, so their own AJAX handlers and history undo filters are there on every admin request
	   ( areas() only makes the instances ). */
	require_once EC_PLUGIN_DIRECTORY . '/admin/inc/setup/wp_easycart_admin_setup_area.php';
	foreach ( array( 'store', 'products', 'accounts', 'protection', 'shipping', 'rates', 'carriers', 'tax', 'payments', 'checkout', 'emails', 'storefront', 'marketing', 'newsletter', 'analytics', 'search', 'documents', 'bookings' ) as $wpec_setup_area ) {
		require_once EC_PLUGIN_DIRECTORY . '/admin/inc/setup/wp_easycart_admin_setup_' . $wpec_setup_area . '.php';
	}
	require_once EC_PLUGIN_DIRECTORY . '/admin/inc/setup/wp_easycart_admin_setup_grow.php'; /* 6.0.7: Grow, the Settings home's recommendations */

endif;
