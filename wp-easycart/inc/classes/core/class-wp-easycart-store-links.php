<?php
/**
 * Store links ( 6.0.8 ): why a product, category or brand page says Page not found, and the fixes.
 *
 * Plan and decisions D1–D12 ( all as recommended ): https://claude.ai/artifact/AgaCXYz7p1JrU5eDMDMyrx. A store item's address is the
 * store page's path ( its "base", get_page_uri() ) plus the slug of the item's own ec_store page, found again through the rule
 * ^<base>/([^/]*)/?$ → ec_store=<slug> ( ec_create_post_type_menu() ). A request passes five steps: the server, WordPress's rule,
 * the store item page, the product ( or category, brand, menu ), and what shoppers get. trace() walks one address through them and
 * stops at the first that fails; scan() checks the whole store; fix() repairs.
 *
 * PR 2: the Not found list ( note_not_found(): store addresses shoppers hit Page not found on, with the item each most likely meant,
 * best_match() ), Send there ( send_to(): a redirect in ec_url_redirects that follows the item ), the products list's delete sending a
 * product's address on ( product_deleting() ), and Clear page cache ( purge_cache(), D7 ). PR 3: page_status() for the editors' Page address,
 * not_found_summary() for the notice, and WP-CLI ( wp easycart links ) and the AI assistants' check-store-link.
 *
 * Fixed on their own ( D2 ), each written to the log shown on Diagnostics › Store links:
 *   - permalinks refresh when the saved rules don't hold the store page's current address ( check_rules(), on every request, an
 *     isset() on the autoloaded rules; at most one refresh each ten minutes );
 *   - a page under the store page ( /store/cart/ ) is shown when no store item has its name ( serve_page(), filter request );
 *   - an address under an earlier store address goes to the item's page now ( old_base_redirect() );
 *   - a store item page's earlier slug is kept as _wp_old_slug where WP EasyCart writes the slug itself ( remember_old_slug() ), and
 *     old_base_redirect() sends its old address on ( WordPress's own wp_old_slug_redirect() never did for store items ).
 *
 * @package WP EasyCart
 * @since   6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_store_links' ) ) :

	/**
	 * Store links.
	 */
	class wp_easycart_store_links {

		/** What WP EasyCart fixed on its own and what staff fixed here, newest first ( autoload off ). */
		const LOG = 'wp_easycart_store_links_log';

		/** Entries kept in the log. */
		const LOG_MAX = 40;

		/** The store page's address now and its earlier ones: array( current, old => array( base => time ) ). */
		const BASES = 'wp_easycart_store_bases';

		/** Earlier store addresses kept. */
		const BASES_MAX = 10;

		/** The last scan ( transient, a day ). */
		const SCAN = 'wpec_store_links_scan';

		/** Pages under the store page already noted in the log ( page ids ). */
		const SERVED = 'wp_easycart_store_links_served';

		/** At most one automatic refresh of the rules each ten minutes, and a day after one that didn't bring the store's rule back. */
		const REFRESH_LOCK = 'wpec_store_rules_refreshed';

		/** Nonce action of every fix ( AJAX and the storefront card's links ). */
		const NONCE = 'wp-easycart-store-links-fix';

		/** Rows a problem shows before Show more. */
		const SHOW = 5;

		/** Rows the scan keeps for one problem ( 6.0.8 polish: each one can be fixed from the list ). */
		const LIST_MAX = 50;

		/** What needs the store owner, for the menu badge and the tab: array( count, state, at ) ( autoloaded, written by scan() ). */
		const NEEDS = 'wp_easycart_store_links_needs';

		/** A check queued for WP-Cron ( the menu badge's count is older than a day, or a fix changed it ). */
		const CRON = 'wp_easycart_store_links_scan';

		/** Option: what the store owner dismissed, problem id => its item keys ( * = a problem with the whole store ). Not autoloaded. */
		const DISMISSED = 'wp_easycart_store_links_dismissed';

		/** Items a check reads and keeps dismissed, per problem. */
		const DISMISS_MAX = 500;

		/** Problems with the whole store: dismissed as one. */
		const SITE_WIDE = array( 'store_page', 'folder', 'htaccess', 'rule', 'shadow' );

		/** A count marked stale this long ago and not checked again ( WP-Cron not running ) is not shown. */
		const STALE_AFTER = 900;

		/** Store addresses that said Page not found: path => array( h hits, f first, l last, s where from => hits, o own pages ). */
		const NOT_FOUND = 'wp_easycart_store_links_404';

		/**
		 * The notice's last summary of the Not found list: array( at, days, data ). Built in WP-Cron ( SUMMARY_CRON ), never while an
		 * admin page loads: each address's likely match is a search of every store page. Not autoloaded.
		 */
		const SUMMARY = 'wp_easycart_store_links_404_summary';

		/** WP-Cron: build the notice's summary of the Not found list. */
		const SUMMARY_CRON = 'wp_easycart_store_links_summary';

		/** Addresses the Not found list keeps ( D3 ). */
		const NOT_FOUND_MAX = 200;

		/** Days the Not found list keeps an address after its last hit ( D3 ). */
		const NOT_FOUND_DAYS = 60;

		/** Addresses tested at once. */
		const TEST_MAX = 50;

		/** @var string|null The store page's path, for this request. */
		private static $base = null;

		/** Hooks ( called from inc/ec_config.php ). */
		public static function init() {
			add_action( 'post_updated', array( __CLASS__, 'page_updated' ), 10, 3 );
			add_action( 'update_option_ec_option_storepage', array( __CLASS__, 'forget' ) );
			add_filter( 'request', array( __CLASS__, 'serve_page' ) );
			add_action( 'template_redirect', array( __CLASS__, 'old_base_redirect' ), 2 );
			add_action( 'wp_footer', array( __CLASS__, 'staff_card' ), 50 );
			add_action( 'admin_post_wp_easycart_store_links_fix', array( __CLASS__, 'fix_link' ) );
			add_action( 'template_redirect', array( __CLASS__, 'note_not_found' ), 99 );
			add_filter( 'wp_easycart_url_redirect_target', array( __CLASS__, 'redirect_target' ), 10, 2 );
			add_action( 'wpeasycart_product_deleting', array( __CLASS__, 'product_deleting' ) );
			add_action( 'wpeasycart_product_restored', array( __CLASS__, 'product_restored' ) );
			add_action( self::CRON, array( __CLASS__, 'cron_scan' ) );
			add_action( self::SUMMARY_CRON, array( __CLASS__, 'build_summary' ) );
			foreach ( array( 'wpeasycart_product_added', 'wpeasycart_product_updated', 'wpeasycart_product_deleted', 'wpeasycart_product_restored', 'wpeasycart_category_added', 'wpeasycart_category_updated', 'wpeasycart_category_deleted', 'wpeasycart_category_activated', 'wpeasycart_category_deactivated', 'wpeasycart_manufacturer_added', 'wpeasycart_manufacturer_updated', 'wpeasycart_manufacturer_deleted' ) as $hook ) {
				add_action( $hook, array( __CLASS__, 'stale' ) );
			}
		}

		/*
		---------------------------------------------------------------------------------------------------------------
		 * The store's address
		 * ------------------------------------------------------------------------------------------------------------- */

		/** The store page's id ( 0 = none chosen ). */
		public static function store_page_id() {
			return (int) get_option( 'ec_option_storepage' );
		}

		/**
		 * The store page's path, kept for the request: every store item's address starts with it ( '' = no store page ).
		 *
		 * @return string
		 */
		public static function base() {
			if ( null === self::$base ) {
				$id         = self::store_page_id();
				self::$base = ( $id > 0 && function_exists( 'ec_get_the_slug' ) ) ? (string) ec_get_the_slug( $id ) : '';
			}
			return self::$base;
		}

		/** The store rule's key in the saved rules, as ec_create_post_type_menu() adds it. */
		public static function rule_key( $base ) {
			return '^' . $base . '/([^/]*)/?$';
		}

		/** Pretty permalinks are on. */
		public static function pretty() {
			return '' !== (string) get_option( 'permalink_structure' );
		}

		/** The store page is chosen and published. */
		public static function store_page_live() {
			$id = self::store_page_id();
			return $id > 0 && 'publish' === get_post_status( $id );
		}

		/**
		 * The store page's earlier addresses, newest first.
		 *
		 * @return array base => time it stopped being the address.
		 */
		public static function old_bases() {
			$saved = get_option( self::BASES );
			return ( is_array( $saved ) && isset( $saved['old'] ) && is_array( $saved['old'] ) ) ? $saved['old'] : array();
		}

		/**
		 * What needs the store owner in a scan: every problem counts its items ( 9 shared addresses = 9 ), a site-wide one counts 1.
		 *
		 * @param array $scan scan().
		 * @return array count, state ok | warn | bad.
		 */
		public static function needs( $scan ) {
			$count = 0;
			$bad   = false;
			foreach ( (array) ( isset( $scan['problems'] ) ? $scan['problems'] : array() ) as $problem ) {
				$count += isset( $problem['count'] ) ? max( 1, (int) $problem['count'] ) : 1;
				$bad    = $bad || 'bad' === $problem['state'];
			}
			return array(
				'count' => $count,
				'state' => $count ? ( $bad ? 'bad' : 'warn' ) : 'ok',
			);
		}

		/**
		 * The last count of what needs the store owner, for the menu badge, without checking the store now: an answer older than a day,
		 * one a change made stale, or none yet, queues a check in WP-Cron. A badge that stays after the problem is gone is worse than
		 * none, so a count a change made stale over STALE_AFTER ago ( WP-Cron didn't check again ), or two days old, is not shown.
		 *
		 * @return array|null count, state, at; null before the first check or while the count can't be trusted.
		 */
		public static function needs_now() {
			$needs = get_option( self::NEEDS );
			$known = is_array( $needs ) && isset( $needs['count'], $needs['state'], $needs['at'] );
			if ( ! $known || ! empty( $needs['stale'] ) || (int) $needs['at'] < time() - DAY_IN_SECONDS ) {
				self::queue_scan();
			}
			if ( ! $known || ( ! empty( $needs['stale'] ) && (int) $needs['stale'] < time() - self::STALE_AFTER ) || (int) $needs['at'] < time() - 2 * DAY_IN_SECONDS ) {
				return null;
			}
			return $needs;
		}

		/** Check the store in WP-Cron soon ( once ). */
		public static function queue_scan() {
			if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( self::CRON ) ) {
				wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON );
			}
		}

		/** WP-Cron: check the store ( the menu badge's count ), with the product page check ( an admin class ) as on Diagnostics. */
		public static function cron_scan() {
			if ( ! class_exists( 'wp_easycart_admin_store_status' ) && defined( 'EC_PLUGIN_DIRECTORY' ) && file_exists( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_store_status.php' ) ) {
				include_once EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_store_status.php';
			}
			self::scan( true );
		}

		/**
		 * The kept check was dropped in this request.
		 *
		 * @var bool
		 */
		private static $staled = false;

		/**
		 * A product, category or brand changed ( its page address may have ): drop the kept check, so Store links checks again when it
		 * opens, and queue one for the menu badge. Once a request ( an import changes thousands ).
		 */
		public static function stale() {
			if ( self::$staled ) {
				return;
			}
			self::$staled = true;
			delete_transient( self::SCAN );
			$needs = get_option( self::NEEDS );
			if ( is_array( $needs ) && empty( $needs['stale'] ) ) {
				$needs['stale'] = time();
				update_option( self::NEEDS, $needs, true );
			}
			self::queue_scan();
		}

		/** Forget what was read for this request and the last scan ( the store page changed, a fix ran ). */
		public static function forget() {
			self::$base = null;
			delete_transient( self::SCAN );
			delete_transient( self::REFRESH_LOCK );
		}

		/**
		 * What the store owner dismissed: problem id => item keys ( 6.0.8 ). A dismissed item stays out of every count until it is shown
		 * again; something new that turns up still counts, and an item that is fixed is let go ( scan() ).
		 *
		 * @return array
		 */
		public static function dismissed() {
			$kept = get_option( self::DISMISSED );
			return is_array( $kept ) ? $kept : array();
		}

		/**
		 * Every item a problem has now, as dismiss() keeps them: a product id ( product_pages ), a store page id ( unpublished, odd ), a
		 * page address's name ( duplicates ), * for a problem with the whole store.
		 *
		 * @param string $id Problem id.
		 * @return string[]
		 */
		public static function problem_keys( $id ) {
			if ( in_array( $id, self::SITE_WIDE, true ) ) {
				return array( '*' );
			}
			switch ( $id ) {
				case 'product_pages':
					if ( class_exists( 'wp_easycart_admin_store_status' ) && method_exists( 'wp_easycart_admin_store_status', 'instance' ) && method_exists( wp_easycart_admin_store_status::instance(), 'scan_product_pages' ) ) {
						$pages = wp_easycart_admin_store_status::instance()->scan_product_pages();
						return array_map( 'strval', array_keys( $pages['problems'] ) );
					}
					return array();
				case 'unpublished':
					return array_map( 'strval', array_unique( wp_list_pluck( self::unpublished_rows( self::DISMISS_MAX ), 'ID' ) ) );
				case 'duplicates':
					return array_map( 'strval', self::shared_names( self::DISMISS_MAX ) );
				case 'odd':
					return array_map( 'strval', wp_list_pluck( self::odd_names( self::DISMISS_MAX ), 'ID' ) );
			}
			return array();
		}

		/**
		 * Stop counting a problem ( every item it has now ), or one of its items, for a store owner whose fix won't work or who wants it
		 * as it is. Fires wp_easycart_store_links_dismissed.
		 *
		 * @param string $id  Problem id.
		 * @param string $key One item ( a problem_keys() value ), '' for all of them.
		 * @return int|WP_Error Items dismissed.
		 */
		public static function dismiss( $id, $key = '' ) {
			$id   = sanitize_key( $id );
			$keys = self::problem_keys( $id );
			if ( '' !== (string) $key ) {
				$keys = in_array( (string) $key, $keys, true ) ? array( (string) $key ) : array();
			}
			if ( ! $keys ) {
				return new WP_Error( 'dismiss', __( 'That isn’t a problem any more. Check again to see what is left.', 'wp-easycart' ) );
			}
			$all        = self::dismissed();
			$was        = isset( $all[ $id ] ) ? array_map( 'strval', (array) $all[ $id ] ) : array();
			$all[ $id ] = array_slice( array_values( array_unique( array_merge( $was, $keys ) ) ), - self::DISMISS_MAX );
			update_option( self::DISMISSED, $all, false );
			do_action( 'wp_easycart_store_links_dismissed', $id, $keys );
			return count( $keys );
		}

		/**
		 * Count a dismissed problem again ( all of its items ).
		 *
		 * @param string $id Problem id.
		 * @return bool Whether anything was dismissed.
		 */
		public static function restore( $id ) {
			$id  = sanitize_key( $id );
			$all = self::dismissed();
			if ( ! isset( $all[ $id ] ) ) {
				return false;
			}
			unset( $all[ $id ] );
			update_option( self::DISMISSED, $all, false );
			do_action( 'wp_easycart_store_links_dismissed', $id, array() );
			return true;
		}

		/**
		 * A problem's keys split into the ones to show and the ones dismissed.
		 *
		 * @param array  $dismissed dismissed().
		 * @param string $id        Problem id.
		 * @param array  $keys      Its keys now.
		 * @return array { shown keys, dismissed keys }
		 */
		private static function split_keys( $dismissed, $id, $keys ) {
			$keys = array_map( 'strval', (array) $keys );
			$off  = isset( $dismissed[ $id ] ) ? array_map( 'strval', (array) $dismissed[ $id ] ) : array();
			if ( ! $off ) {
				return array( $keys, array() );
			}
			return array( array_values( array_diff( $keys, $off ) ), array_values( array_intersect( $keys, $off ) ) );
		}

		/**
		 * A problem with items, titled with how many.
		 *
		 * @param string $id    Problem id.
		 * @param int    $count Items.
		 * @return string
		 */
		public static function problem_title( $id, $count ) {
			$n = number_format_i18n( $count );
			switch ( $id ) {
				case 'product_pages':
					/* translators: %s: number of products */
					return sprintf( _n( '%s product isn’t linked to its own page', '%s products aren’t linked to their own page', $count, 'wp-easycart' ), $n );
				case 'unpublished':
					/* translators: %s: number of products */
					return sprintf( _n( '%s switched-on product has an unpublished page', '%s switched-on products have unpublished pages', $count, 'wp-easycart' ), $n );
				case 'duplicates':
					/* translators: %s: number of addresses */
					return sprintf( _n( '%s page address is used by more than one item', '%s page addresses are used by more than one item', $count, 'wp-easycart' ), $n );
				case 'odd':
					/* translators: %s: number of addresses */
					return sprintf( _n( '%s address has characters WordPress wouldn’t use', '%s addresses have characters WordPress wouldn’t use', $count, 'wp-easycart' ), $n );
			}
			return '';
		}

		/**
		 * Switched-on products whose store page isn't published.
		 *
		 * @param int $limit Rows.
		 * @return array product_id, title, model_number, ID, post_status.
		 */
		public static function unpublished_rows( $limit ) {
			global $wpdb;
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.product_id, p.title, p.model_number, w.ID, w.post_status FROM ec_product p INNER JOIN {$wpdb->posts} w ON w.ID = p.post_id AND w.post_type = 'ec_store' WHERE p.activate_in_store = 1 AND w.post_status IN ( 'draft', 'pending', 'future', 'trash', 'private' ) ORDER BY p.product_id LIMIT %d", (int) $limit ) );
			return is_array( $rows ) ? $rows : array();
		}

		/**
		 * Record the store page's address when it changes, keeping the one before as an earlier address ( C12 ).
		 *
		 * @param string $base The address now.
		 * @return string The address before, '' when it did not change.
		 */
		private static function note_base( $base ) {
			$saved = get_option( self::BASES );
			$saved = is_array( $saved ) ? $saved : array();
			$prev  = isset( $saved['current'] ) ? (string) $saved['current'] : '';
			if ( $prev === $base ) {
				return '';
			}
			$old = ( isset( $saved['old'] ) && is_array( $saved['old'] ) ) ? $saved['old'] : array();
			unset( $old[ $base ] );
			if ( '' !== $prev ) {
				$old[ $prev ] = time();
			}
			arsort( $old );
			$old = array_slice( $old, 0, self::BASES_MAX, true );
			update_option(
				self::BASES,
				array(
					'current' => $base,
					'old'     => $old,
				),
				true
			);
			if ( '' !== $prev ) {
				self::log(
					'base',
					array(
						'from' => $prev,
						'to'   => $base,
					)
				);
			}
			return $prev;
		}

		/**
		 * Action wp_loaded ( through wp_easycart_verify_rewrite_rules() ): the saved rules hold the store page's current address,
		 * else they are refreshed ( C3 ). Every request reads the autoloaded rules anyway; this is one isset().
		 */
		public static function check_rules() {
			if ( ( function_exists( 'wp_installing' ) && wp_installing() ) || ! self::pretty() || ! self::store_page_live() ) {
				return;
			}
			$base = self::base();
			if ( '' === $base ) {
				return;
			}
			$moved = self::note_base( $base );
			$rules = get_option( 'rewrite_rules' );
			if ( ! is_array( $rules ) || ! $rules || isset( $rules[ self::rule_key( $base ) ] ) ) {
				return; /* no saved rules yet: WordPress builds them, with the store's, on this request */
			}
			if ( get_transient( self::REFRESH_LOCK ) ) {
				return;
			}
			set_transient( self::REFRESH_LOCK, 1, 10 * MINUTE_IN_SECONDS );
			flush_rewrite_rules( false );
			$after = get_option( 'rewrite_rules' );
			$kept  = is_array( $after ) && isset( $after[ self::rule_key( $base ) ] );
			if ( ! $kept ) {
				// 6.0.8: rules a refresh can't fix ( a plugin filtering them ) wait a day, not ten minutes: each refresh is a slow write on
				// whatever request lands on it. A change to the store page ( forget() ) tries again at once.
				set_transient( self::REFRESH_LOCK, 1, DAY_IN_SECONDS );
			}
			self::log(
				$kept ? 'refresh' : 'refresh_failed',
				array(
					'base' => $base,
					'from' => $moved,
				)
			);
			delete_transient( self::SCAN );
			update_option( 'ec_option_store_rules_checked_version', EC_CURRENT_VERSION, true );
		}

		/**
		 * Action post_updated: the store page, or a page above it, got another address or status. The next request registers the
		 * store items under the new address and check_rules() refreshes the rules ( this request still has the old ones ).
		 *
		 * @param int     $post_id Post.
		 * @param WP_Post $after   After.
		 * @param WP_Post $before  Before.
		 */
		public static function page_updated( $post_id, $after, $before ) {
			if ( ! $after || ! $before || 'page' !== $after->post_type ) {
				return;
			}
			if ( $after->post_name === $before->post_name && (int) $after->post_parent === (int) $before->post_parent && $after->post_status === $before->post_status ) {
				return;
			}
			$store = self::store_page_id();
			if ( ! $store || ( (int) $post_id !== $store && ! in_array( (int) $post_id, array_map( 'intval', get_post_ancestors( $store ) ), true ) ) ) {
				return;
			}
			self::forget();
			delete_option( 'ec_option_store_rules_checked_version' );
		}

		/*
		---------------------------------------------------------------------------------------------------------------
		 * Fixed on their own
		 * ------------------------------------------------------------------------------------------------------------- */

		/**
		 * Filter request: a page under the store page ( /store/cart/ ) is shown when no store item has the name ( C5 ). The store's
		 * rule comes before WordPress's page rules, so it took those addresses and found nothing.
		 *
		 * @param array $vars Query vars.
		 * @return array
		 */
		public static function serve_page( $vars ) {
			global $wp;
			if ( ! is_array( $vars ) || isset( $vars['pagename'] ) || isset( $vars['page_id'] ) || ! self::pretty() || ! isset( $wp->request ) ) {
				return $vars;
			}
			if ( empty( $vars['ec_store'] ) && empty( $vars['attachment'] ) ) {
				return $vars;
			}
			$base = self::base();
			$path = trim( (string) $wp->request, '/' );
			if ( '' === $base || $path === $base || 0 !== strpos( $path . '/', $base . '/' ) ) {
				return $vars;
			}
			if ( ! empty( $vars['ec_store'] ) && is_string( $vars['ec_store'] ) && self::items_named( $vars['ec_store'], 1 ) ) {
				return $vars; /* a store item answers its own address, whatever its status */
			}
			$page = get_page_by_path( $path );
			if ( ! $page || 'publish' !== $page->post_status ) {
				return $vars;
			}
			self::note_served( (int) $page->ID, $path );
			$keep = array_intersect_key( $vars, array_flip( array( 'page', 'paged', 'cpage', 'preview', 'embed', 'feed' ) ) );
			return array( 'pagename' => $path ) + $keep;
		}

		/** The first time a page under the store page is shown, say so in the log. */
		private static function note_served( $page_id, $path ) {
			$served = get_option( self::SERVED );
			$served = is_array( $served ) ? $served : array();
			if ( in_array( $page_id, $served, true ) ) {
				return;
			}
			$served[] = $page_id;
			update_option( self::SERVED, array_slice( $served, -50 ), false );
			self::log(
				'child_page',
				array(
					'path' => $path,
					'id'   => $page_id,
				)
			);
		}

		/**
		 * Action template_redirect ( 2 ): a 404 at a store item's earlier name goes to its page now ( C11 ); under an earlier store
		 * address, to the item's page now, or to the store page for the earlier address itself ( C12 ).
		 */
		public static function old_base_redirect() {
			if ( ! is_404() || ! self::pretty() || is_admin() ) {
				return;
			}
			$url = self::old_base_target( self::request_path() );
			if ( '' !== $url ) {
				wp_safe_redirect( $url, 301, 'WP EasyCart' );
				exit;
			}
		}

		/**
		 * Where an old address goes now: a store item's earlier name under the store's address ( _wp_old_slug ), or anything under an
		 * earlier store address. WordPress's own wp_old_slug_redirect() never sends store items on: ec_force_page_type() makes every
		 * store address, 404s too, a page query, and WordPress skips old names of hierarchical types.
		 *
		 * @param string $path Path below the site's home, no slashes at the ends.
		 * @return string URL, '' when nothing has the name.
		 */
		public static function old_base_target( $path ) {
			$path = trim( strtolower( (string) $path ), '/' );
			$base = self::base();
			if ( '' === $path || $path === $base ) {
				return '';
			}
			if ( '' !== $base && 0 === strpos( $path . '/', $base . '/' ) ) {
				$parts = explode( '/', substr( $path, strlen( $base ) + 1 ) );
				if ( 1 !== count( $parts ) || self::items_named( $parts[0], 1 ) ) {
					return '';
				}
				$old = self::item_by_old_name( $parts[0] );
				return ( $old && 'publish' === get_post_status( $old ) ) ? (string) get_permalink( $old ) : '';
			}
			foreach ( array_keys( self::old_bases() ) as $old ) {
				$old = (string) $old;
				if ( '' === $old ) {
					continue;
				}
				if ( $path === $old ) {
					return self::store_page_live() ? (string) get_permalink( self::store_page_id() ) : '';
				}
				if ( 0 !== strpos( $path . '/', $old . '/' ) ) {
					continue;
				}
				$parts = explode( '/', substr( $path, strlen( $old ) + 1 ) );
				$id    = self::public_item( $parts[0] );
				return $id ? (string) get_permalink( $id ) : '';
			}
			return '';
		}

		/**
		 * The published store item with a name now or before ( _wp_old_slug ), 0 when none.
		 *
		 * @param string $name Slug.
		 * @return int
		 */
		public static function public_item( $name ) {
			foreach ( self::items_named( $name, 3 ) as $row ) {
				if ( 'publish' === $row->post_status ) {
					return (int) $row->ID;
				}
			}
			$old = self::item_by_old_name( $name );
			return ( $old && 'publish' === get_post_status( $old ) ) ? $old : 0;
		}

		/**
		 * Keep a store item page's earlier slug as _wp_old_slug, as wp_check_for_changed_slugs() does for wp_update_post(): WP EasyCart
		 * writes some slugs with SQL ( the product editor ), so WordPress never saw those changes and old links said Page not found
		 * ( C11 ). old_base_redirect() sends the old address on. Only an address shoppers could open is kept.
		 *
		 * @param int    $post_id    The store item page.
		 * @param string $old_name   Its slug before.
		 * @param string $new_name   Its slug now.
		 * @param string $old_status Its status before.
		 * @return bool Kept.
		 */
		public static function remember_old_slug( $post_id, $old_name, $new_name, $old_status = 'publish' ) {
			$post_id  = (int) $post_id;
			$old_name = (string) $old_name;
			$new_name = (string) $new_name;
			if ( $post_id <= 0 || '' === $old_name || $old_name === $new_name || 'publish' !== $old_status ) {
				return false;
			}
			$known = get_post_meta( $post_id, '_wp_old_slug' );
			if ( in_array( $new_name, $known, true ) ) {
				delete_post_meta( $post_id, '_wp_old_slug', $new_name );
			}
			if ( ! in_array( $old_name, $known, true ) ) {
				add_post_meta( $post_id, '_wp_old_slug', $old_name );
			}
			self::log(
				'old_slug',
				array(
					'id'   => $post_id,
					'from' => $old_name,
					'to'   => $new_name,
				)
			);
			return true;
		}

		/*
		---------------------------------------------------------------------------------------------------------------
		 * Store items
		 * ------------------------------------------------------------------------------------------------------------- */

		/**
		 * Store item pages with a name, newest first ( the one WordPress shows first ). Any status but auto-draft and inherit.
		 *
		 * @param string $name  Slug, as in the address.
		 * @param int    $limit Rows.
		 * @return array Rows ID, post_status, post_date, post_title, post_name.
		 */
		public static function items_named( $name, $limit = 5 ) {
			global $wpdb;
			$name = sanitize_title_for_query( rawurldecode( (string) $name ) );
			if ( '' === $name ) {
				return array();
			}
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_status, post_date, post_title, post_name FROM {$wpdb->posts} WHERE post_type = 'ec_store' AND post_name = %s AND post_status NOT IN ( 'auto-draft', 'inherit' ) ORDER BY post_date DESC, ID DESC LIMIT %d", $name, (int) $limit ) );
			return is_array( $rows ) ? $rows : array();
		}

		/**
		 * The store items that use one page address, and which one shoppers get: WordPress opens the newest page with the name, and a
		 * switched-off ( private ) one found first means Page not found for every shopper ( 6.0.8 ).
		 *
		 * @param string $name Slug.
		 * @return array|null keep ( the published row that should keep the address: the newest one ), first ( the row WordPress finds
		 *                    first ), moved ( every other row: each needs an address of its own ), blocked ( a switched-off row is found
		 *                    first, so shoppers get Page not found ); null when one item uses it, or every one is switched off.
		 */
		public static function name_group( $name ) {
			$rows = array_values(
				array_filter(
					self::items_named( $name, 10 ),
					function ( $row ) {
						return in_array( $row->post_status, array( 'publish', 'private' ), true );
					}
				)
			);
			if ( count( $rows ) < 2 ) {
				return null;
			}
			$keep = null;
			foreach ( $rows as $row ) {
				if ( 'publish' === $row->post_status ) {
					$keep = $row;
					break;
				}
			}
			if ( ! $keep ) {
				return null;
			}
			$moved = array();
			foreach ( $rows as $row ) {
				if ( (int) $row->ID !== (int) $keep->ID ) {
					$moved[] = $row;
				}
			}
			return array(
				'keep'    => $keep,
				'first'   => $rows[0],
				'moved'   => $moved,
				'blocked' => (int) $rows[0]->ID !== (int) $keep->ID,
			);
		}

		/**
		 * Page addresses more than one store item uses, newest first ( only those a published item uses ).
		 *
		 * @param int $limit Names.
		 * @return array Names.
		 */
		public static function shared_names( $limit = 50 ) {
			global $wpdb;
			$names = $wpdb->get_col( $wpdb->prepare( "SELECT post_name FROM {$wpdb->posts} WHERE post_type = 'ec_store' AND post_status IN ( 'publish', 'private' ) AND post_name <> '' GROUP BY post_name HAVING COUNT(*) > 1 AND SUM( post_status = 'publish' ) > 0 ORDER BY MAX( post_date ) DESC LIMIT %d", (int) $limit ) );
			return is_array( $names ) ? $names : array();
		}

		/** How many page addresses more than one store item uses. */
		public static function shared_names_count() {
			global $wpdb;
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM ( SELECT post_name FROM {$wpdb->posts} WHERE post_type = 'ec_store' AND post_status IN ( 'publish', 'private' ) AND post_name <> '' GROUP BY post_name HAVING COUNT(*) > 1 AND SUM( post_status = 'publish' ) > 0 ) shared" );
		}

		/**
		 * The address a store item page gets when it is given one of its own: its name with the next free number ( basic-mug-2 ),
		 * as rename_item_page() writes it.
		 *
		 * @param int $post_id Store item page.
		 * @return string The new name, '' when the page is gone.
		 */
		public static function new_name_for( $post_id ) {
			$post = get_post( (int) $post_id );
			if ( ! $post ) {
				return '';
			}
			$want = '' !== $post->post_name ? $post->post_name : sanitize_title( $post->post_title );
			$new  = wp_unique_post_slug( $want, $post->ID, $post->post_status, 'ec_store', 0 );
			if ( $new === $post->post_name ) {
				$new = wp_unique_post_slug( $want . '-2', $post->ID, $post->post_status, 'ec_store', 0 );
			}
			return $new;
		}

		/**
		 * A shared address in plain words, with a fix for each item that never shows: the item shoppers see keeps the address, each other
		 * one gets the next free address ( basic-mug-2 ). Used by the address test, the scan's rows and an editor's page address.
		 *
		 * @param array $group   name_group().
		 * @param int   $editing The page an editor shows ( 0 = none ): its own fix says "this product".
		 * @return array state ( warn; bad when a switched-off item hides the address: Page not found ), text, keep ( owner() ), keep_words,
		 *               keep_post, moved ( each post, owner, words, name ( its new name ), path ( its new address ), off ( switched off ),
		 *               fix ), fixes.
		 */
		public static function shared_words( $group, $editing = 0 ) {
			$keep       = self::owner( (int) $group['keep']->ID );
			$keep_words = $keep ? self::item_words( $keep ) : '“' . self::text( $group['keep']->post_title ) . '”';
			$moved      = array();
			$fixes      = array();
			foreach ( $group['moved'] as $row ) {
				$owner = self::owner( (int) $row->ID );
				$name  = self::new_name_for( (int) $row->ID );
				$path  = self::name_path( $name );
				$words = $owner ? self::item_words( $owner ) : '“' . self::text( $row->post_title ) . '”';
				if ( (int) $editing === (int) $row->ID ) {
					switch ( $owner ? $owner['type'] : '' ) {
						case 'product':
							/* translators: %s: the new address */
							$label = sprintf( __( 'Change this product’s address to %s', 'wp-easycart' ), $path );
							break;
						case 'category':
							/* translators: %s: the new address */
							$label = sprintf( __( 'Change this category’s address to %s', 'wp-easycart' ), $path );
							break;
						case 'manufacturer':
							/* translators: %s: the new address */
							$label = sprintf( __( 'Change this brand’s address to %s', 'wp-easycart' ), $path );
							break;
						default:
							/* translators: %s: the new address */
							$label = sprintf( __( 'Change this page’s address to %s', 'wp-easycart' ), $path );
					}
				} else {
					/* translators: 1: the item, 2: its new address */
					$label = sprintf( __( 'Change the address of %1$s to %2$s', 'wp-easycart' ), $words, $path );
				}
				$fix       = self::fix( 'unique_name', $label, array( 'post' => (int) $row->ID ), true );
				$fix['to'] = $path; /* the admin shows "Move to …" with the sentence as its tooltip */
				$fixes[]   = $fix;

				$moved[] = array(
					'post'  => (int) $row->ID,
					'owner' => $owner,
					'words' => $words,
					'name'  => $name,
					'path'  => $path,
					'off'   => 'publish' !== $row->post_status,
					'fix'   => $fix,
				);
			}
			if ( $group['blocked'] ) {
				$state = 'bad';
				/* translators: 1: the switched-off item, 2: the item shoppers should see */
				$text = sprintf( __( '%1$s is switched off but uses this address too, and WordPress finds it first, so shoppers get Page not found instead of %2$s.', 'wp-easycart' ), $moved[0]['words'], $keep_words );
			} else {
				$state = 'warn';
				$text  = sprintf(
					/* translators: 1: the item shoppers see, 2: the item or items that never show */
					_n( 'Two items use this address. Shoppers always see %1$s; %2$s never shows.', 'Several items use this address. Shoppers always see %1$s; %2$s never show.', count( $moved ), 'wp-easycart' ),
					$keep_words,
					wp_sprintf( '%l', wp_list_pluck( $moved, 'words' ) )
				);
			}
			return array(
				'state'      => $state,
				'text'       => $text,
				'keep'       => $keep,
				'keep_words' => $keep_words,
				'keep_post'  => (int) $group['keep']->ID,
				'moved'      => $moved,
				'fixes'      => $fixes,
			);
		}

		/** "/store/basic-mug-2/": a store item name as its address. */
		public static function name_path( $name ) {
			$base = self::base();
			return self::shown_path( ( '' !== $base ? $base . '/' : '' ) . rawurldecode( (string) $name ) );
		}

		/** The store item page that had this name before ( _wp_old_slug ), 0 when none. */
		public static function item_by_old_name( $name ) {
			global $wpdb;
			$name = sanitize_title_for_query( rawurldecode( (string) $name ) );
			if ( '' === $name ) {
				return 0;
			}
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_old_slug' WHERE p.post_type = 'ec_store' AND m.meta_value = %s ORDER BY ( p.post_status = 'publish' ) DESC, p.ID DESC LIMIT 1", $name ) );
		}

		/**
		 * What a store item page belongs to: its backlink meta ( 6.0.x post sync ), else the shortcode in its content.
		 *
		 * @param int $post_id Store item page.
		 * @return array|null type ( product | category | manufacturer | menu ), id, title, sku, active, own ( the item links to this
		 *                    page ), post_id ( the page the item links to ), edit; null when nothing is named.
		 */
		public static function owner( $post_id ) {
			global $wpdb;
			$post = get_post( (int) $post_id );
			if ( ! $post ) {
				return null;
			}
			$type = (string) get_post_meta( $post->ID, '_wpec_entity_type', true );
			$id   = (int) get_post_meta( $post->ID, '_wpec_entity_id', true );
			$sku  = '';
			if ( '' === $type || $id <= 0 ) {
				$type    = '';
				$content = (string) $post->post_content;
				if ( preg_match( '/modelnumber\s*=\s*["\']([^"\']*)["\']/i', $content, $m ) ) {
					$type = 'product';
					$sku  = html_entity_decode( $m[1], ENT_QUOTES );
					$id   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE model_number = %s LIMIT 1', $sku ) );
				} elseif ( preg_match( '/groupid\s*=\s*["\']?(\d+)/i', $content, $m ) ) {
					$type = 'category';
					$id   = (int) $m[1];
				} elseif ( preg_match( '/manufacturerid\s*=\s*["\']?(\d+)/i', $content, $m ) ) {
					$type = 'manufacturer';
					$id   = (int) $m[1];
				} elseif ( preg_match( '/(?:sub)*menuid\s*=\s*["\']?(\d+)/i', $content, $m ) ) {
					$type = 'menu';
					$id   = (int) $m[1];
				}
				if ( '' === $type ) {
					return null;
				}
			}
			$out = array(
				'type'    => $type,
				'id'      => $id,
				'title'   => '',
				'sku'     => $sku,
				'active'  => true,
				'exists'  => false,
				'own'     => false,
				'post_id' => 0,
				'edit'    => '',
			);
			if ( 'product' === $type ) {
				$row = $id ? $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, title, model_number, activate_in_store, post_id FROM ec_product WHERE product_id = %d', $id ) ) : null;
				if ( $row ) {
					$out['exists']  = true;
					$out['title']   = self::text( $row->title );
					$out['sku']     = (string) $row->model_number;
					$out['active']  = (bool) $row->activate_in_store;
					$out['post_id'] = (int) $row->post_id;
					$out['edit']    = admin_url( 'admin.php?page=wp-easycart-products&subpage=products&product_id=' . (int) $row->product_id . '&ec_admin_form_action=edit' );
				}
			} elseif ( 'category' === $type ) {
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT category_id, category_name, is_active, post_id FROM ec_category WHERE category_id = %d', $id ) );
				if ( $row ) {
					$out['exists']  = true;
					$out['title']   = self::text( $row->category_name );
					$out['active']  = (bool) $row->is_active;
					$out['post_id'] = (int) $row->post_id;
					$out['edit']    = admin_url( 'admin.php?page=wp-easycart-products&subpage=category&ec_admin_form_action=edit&category_id=' . (int) $row->category_id );
				}
			} elseif ( 'manufacturer' === $type ) {
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT manufacturer_id, name, post_id FROM ec_manufacturer WHERE manufacturer_id = %d', $id ) );
				if ( $row ) {
					$out['exists']  = true;
					$out['title']   = self::text( $row->name );
					$out['post_id'] = (int) $row->post_id;
					$out['edit']    = admin_url( 'admin.php?page=wp-easycart-products&subpage=manufacturers&ec_admin_form_action=edit&manufacturer_id=' . (int) $row->manufacturer_id );
				}
			} else {
				$out['exists']  = true;
				$out['title']   = self::text( $post->post_title );
				$out['post_id'] = (int) $post->ID;
			}
			$out['own'] = $out['exists'] && (int) $out['post_id'] === (int) $post->ID;
			return $out;
		}

		/** Plain text of a stored name ( language tags, entities ). */
		public static function text( $value ) {
			$value = (string) $value;
			if ( function_exists( 'wp_easycart_language' ) ) {
				$value = wp_easycart_language()->convert_text( $value );
			}
			return trim( wp_strip_all_tags( html_entity_decode( $value, ENT_QUOTES, 'UTF-8' ) ) );
		}

		/** "Blue Mug (SKU MUG-1)", "the category Gift Box", in words. */
		public static function item_words( $owner ) {
			if ( ! $owner ) {
				return '';
			}
			$title = '' !== $owner['title'] ? $owner['title'] : sprintf( /* translators: %d: id */ __( '#%d', 'wp-easycart' ), (int) $owner['id'] );
			switch ( $owner['type'] ) {
				case 'product':
					/* translators: 1: product title, 2: SKU. */
					return '' !== $owner['sku'] ? sprintf( __( '“%1$s” (SKU %2$s)', 'wp-easycart' ), $title, $owner['sku'] ) : sprintf( /* translators: %s: product title */ __( '“%s”', 'wp-easycart' ), $title );
				case 'category':
					/* translators: %s: category name */
					return sprintf( __( 'the category “%s”', 'wp-easycart' ), $title );
				case 'manufacturer':
					/* translators: %s: brand name */
					return sprintf( __( 'the brand “%s”', 'wp-easycart' ), $title );
			}
			/* translators: %s: menu item name */
			return sprintf( __( 'the store menu item “%s”', 'wp-easycart' ), $title );
		}

		/**
		 * Store items whose address looks like a name ( the best matches for an address that says Page not found ).
		 *
		 * @param string $name  Slug.
		 * @param int    $limit Matches.
		 * @return array Rows ID, title, path, owner.
		 */
		public static function matches( $name, $limit = 3 ) {
			global $wpdb;
			$name  = sanitize_title( rawurldecode( (string) $name ) );
			$words = array_values(
				array_filter(
					explode( '-', $name ),
					function ( $w ) {
						return strlen( $w ) > 2;
					}
				)
			);
			if ( '' === $name ) {
				return array();
			}
			$like = array( '%' . $wpdb->esc_like( $name ) . '%' );
			foreach ( array_slice( $words, 0, 3 ) as $word ) {
				$like[] = '%' . $wpdb->esc_like( $word ) . '%';
			}
			$where = implode( ' OR ', array_fill( 0, count( $like ), 'post_name LIKE %s' ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_name, post_title FROM {$wpdb->posts} WHERE post_type = 'ec_store' AND post_status = 'publish' AND ( {$where} ) LIMIT 60", $like ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the placeholders are built above, one per value.
			$sku   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT post_id FROM ec_product WHERE LOWER( model_number ) = %s AND post_id > 0 LIMIT 1', strtolower( rawurldecode( (string) $name ) ) ) );
			$out   = array();
			foreach ( (array) $rows as $row ) {
				$len    = max( strlen( $name ), strlen( $row->post_name ), 1 );
				$score  = levenshtein( substr( $name, 0, 255 ), substr( $row->post_name, 0, 255 ) ) / $len;
				$parts  = explode( '-', $row->post_name );
				$same   = count( array_intersect( $words, $parts ) );
				$score -= $words ? 0.4 * $same / count( $words ) : 0;
				if ( $score < 0.45 ) {
					$out[ (int) $row->ID ] = $score;
				}
			}
			if ( $sku && 'publish' === get_post_status( $sku ) ) {
				$out[ $sku ] = -1;
			}
			asort( $out );
			$list = array();
			foreach ( array_slice( array_keys( $out ), 0, $limit ) as $id ) {
				$list[] = array(
					'id'    => (int) $id,
					'path'  => self::shown_path( self::path_of( get_permalink( $id ) ) ),
					'owner' => self::owner( $id ),
				);
			}
			return $list;
		}

		/*
		---------------------------------------------------------------------------------------------------------------
		 * Addresses
		 * ------------------------------------------------------------------------------------------------------------- */

		/** The path of a URL below the site's home, no slashes at the ends. */
		public static function path_of( $url ) {
			$path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
			$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
			$path = trim( $path, '/' );
			if ( '' !== $home && ( $path === $home || 0 === strpos( $path . '/', $home . '/' ) ) ) {
				$path = trim( substr( $path, strlen( $home ) ), '/' );
			}
			return $path;
		}

		/** This request's address. */
		public static function current_url() {
			$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
			$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
			return ( is_ssl() ? 'https://' : 'http://' ) . $host . $uri;
		}

		/** This request's path below the site's home. */
		public static function request_path() {
			$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared with stored paths, printed escaped.
			return rawurldecode( self::path_of( $uri ) );
		}

		/** "/store/blue-mug/" for a path. */
		public static function shown_path( $path ) {
			$path = trim( (string) $path, '/' );
			return '' === $path ? '/' : '/' . $path . '/';
		}

		/**
		 * An address typed or pasted on Store links, as a full URL on this site, or a WP_Error ( another site, not a web address ).
		 *
		 * @param string $raw As typed.
		 * @return string|WP_Error
		 */
		public static function clean_url( $raw ) {
			$raw = trim( (string) $raw );
			if ( '' === $raw ) {
				return new WP_Error( 'empty', __( 'Paste the address that says Page not found.', 'wp-easycart' ) );
			}
			if ( 0 === strpos( $raw, '/' ) && 0 !== strpos( $raw, '//' ) ) {
				$raw = home_url( $raw );
			} elseif ( ! preg_match( '#^https?://#i', $raw ) ) {
				$raw = ( is_ssl() ? 'https://' : 'http://' ) . ltrim( $raw, '/' );
			}
			$parts = wp_parse_url( $raw );
			$home  = wp_parse_url( home_url( '/' ) );
			if ( ! $parts || empty( $parts['host'] ) ) {
				return new WP_Error( 'bad', __( 'That isn\'t a web address. Paste the whole address from the browser, such as https://example.com/store/blue-mug/.', 'wp-easycart' ) );
			}
			$host = strtolower( preg_replace( '/^www\./i', '', $parts['host'] ) );
			$site = strtolower( preg_replace( '/^www\./i', '', (string) $home['host'] ) );
			if ( $host !== $site ) {
				/* translators: 1: the address's host, 2: this site's host. */
				return new WP_Error( 'other_site', sprintf( __( 'That address is on %1$s. Store links can test addresses on this site, %2$s.', 'wp-easycart' ), $parts['host'], $home['host'] ) );
			}
			$url  = ( isset( $home['scheme'] ) ? $home['scheme'] : 'https' ) . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . (int) $home['port'] : '' );
			$url .= isset( $parts['path'] ) ? $parts['path'] : '/';
			if ( isset( $parts['query'] ) && '' !== $parts['query'] ) {
				$url .= '?' . $parts['query'];
			}
			return esc_url_raw( $url );
		}

		/**
		 * The rule WordPress matches an address with, as WP::parse_request() does it: the saved rules in order, verbose page rules
		 * only when that page exists.
		 *
		 * @param string $path Path below the site's home.
		 * @return array|false|null array( rule, query, vars ); false when no rule matches; null with plain permalinks.
		 */
		public static function match( $path ) {
			global $wp_rewrite;
			if ( ! self::pretty() || ! $wp_rewrite ) {
				return null;
			}
			$rules = $wp_rewrite->wp_rewrite_rules();
			if ( ! is_array( $rules ) || ! $rules ) {
				return false;
			}
			$path = trim( (string) $path, '/' );
			foreach ( $rules as $match => $query ) {
				$matches = array();
				if ( ! preg_match( "#^$match#", $path, $matches ) && ! preg_match( "#^$match#", urldecode( $path ), $matches ) ) {
					continue;
				}
				if ( $wp_rewrite->use_verbose_page_rules && preg_match( '/pagename=\$matches\[([0-9]+)\]/', $query, $varmatch ) ) {
					$page = isset( $matches[ $varmatch[1] ] ) ? get_page_by_path( $matches[ $varmatch[1] ] ) : null;
					if ( ! $page ) {
						continue;
					}
					$status = get_post_status_object( $page->post_status );
					if ( $status && ! $status->public && ! $status->protected && ! $status->private && $status->exclude_from_search ) {
						continue;
					}
				}
				$q    = preg_replace( '!^.+\?!', '', (string) $query );
				$q    = WP_MatchesMapRegex::apply( $q, $matches );
				$vars = array();
				parse_str( $q, $vars );
				return array(
					'rule'  => (string) $match,
					'query' => (string) $query,
					'vars'  => $vars,
				);
			}
			return false;
		}

		/**
		 * Who a matched rule hands the address to, in words.
		 *
		 * @param array $vars The rule's query vars.
		 * @return string
		 */
		public static function rule_owner( $vars ) {
			if ( isset( $vars['ec_store'] ) ) {
				return __( 'WP EasyCart’s store items', 'wp-easycart' );
			}
			if ( isset( $vars['pagename'] ) ) {
				/* translators: %s: a page path */
				return sprintf( __( 'the page at %s', 'wp-easycart' ), self::shown_path( $vars['pagename'] ) );
			}
			if ( isset( $vars['attachment'] ) ) {
				return __( 'a media file', 'wp-easycart' );
			}
			foreach ( get_post_types( array(), 'objects' ) as $type ) {
				if ( ! empty( $type->query_var ) && isset( $vars[ $type->query_var ] ) ) {
					/* translators: 1: post type label, 2: post type key */
					return sprintf( __( 'the post type “%1$s” (%2$s), added by another plugin or your theme', 'wp-easycart' ), $type->labels->name, $type->name );
				}
			}
			foreach ( get_taxonomies( array(), 'objects' ) as $tax ) {
				if ( ! empty( $tax->query_var ) && isset( $vars[ $tax->query_var ] ) ) {
					/* translators: 1: taxonomy label, 2: taxonomy key */
					return sprintf( __( 'the taxonomy “%1$s” (%2$s), added by another plugin or your theme', 'wp-easycart' ), $tax->labels->name, $tax->name );
				}
			}
			if ( isset( $vars['name'] ) || isset( $vars['p'] ) ) {
				return __( 'your blog posts', 'wp-easycart' );
			}
			/* translators: %s: query vars */
			return sprintf( __( 'something else ( %s )', 'wp-easycart' ), implode( ', ', array_keys( $vars ) ) );
		}

		/** The site's root folder holds a real folder or file named like the store's address ( C2 ). */
		public static function folder_conflict( $base ) {
			$first = explode( '/', trim( (string) $base, '/' ) );
			$first = sanitize_file_name( (string) $first[0] );
			if ( '' === $first ) {
				return '';
			}
			$root = ( function_exists( 'get_home_path' ) ? get_home_path() : ABSPATH );
			$root = trailingslashit( wp_normalize_path( $root ) );
			return ( is_dir( $root . $first ) || is_file( $root . $first ) ) ? $first : '';
		}

		/**
		 * Apache's .htaccess holds WordPress's rules ( C1 ).
		 *
		 * @return array apache, file ( path ), exists, has, writable
		 */
		public static function htaccess() {
			global $is_apache;
			$out = array(
				'apache'   => ! empty( $is_apache ),
				'file'     => '',
				'exists'   => false,
				'has'      => false,
				'writable' => false,
			);
			if ( ! $out['apache'] ) {
				return $out;
			}
			if ( ! function_exists( 'get_home_path' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			$file          = get_home_path() . '.htaccess';
			$out['file']   = $file;
			$out['exists'] = file_exists( $file );
			if ( $out['exists'] ) {
				$text       = (string) @file_get_contents( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file that may not be readable.
				$out['has'] = false !== strpos( $text, 'index.php' ) && false !== stripos( $text, 'RewriteRule' );
			}
			$out['writable'] = $out['exists'] ? wp_is_writable( $file ) : wp_is_writable( dirname( $file ) );
			return $out;
		}

		/*
		---------------------------------------------------------------------------------------------------------------
		 * trace()
		 * ------------------------------------------------------------------------------------------------------------- */

		/**
		 * Walk one address through the five steps and stop at the first that fails.
		 *
		 * @param string $url An address on this site ( clean_url() ).
		 * @return array url, path, steps ( key, state ok | bad | warn | info | wait | skip, title, text, fixes ), verdict ( state, text ),
		 *               item ( the store item's owner(), or null ).
		 */
		public static function trace( $url ) {
			$url   = (string) $url;
			$path  = rawurldecode( self::path_of( $url ) );
			$query = array();
			parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
			$base = self::base();
			$out  = array(
				'url'     => $url,
				'path'    => self::shown_path( $path ),
				'steps'   => array(),
				'verdict' => null,
				'item'    => null,
			);
			$stop = false;
			$add  = function ( $key, $state, $title, $text, $fixes = array() ) use ( &$out, &$stop ) {
				$out['steps'][] = array(
					'key'   => $key,
					'state' => $state,
					'title' => $title,
					'text'  => $text,
					'fixes' => $fixes,
				);
				if ( 'bad' === $state ) {
					$stop = true;
				}
			};

			/* 1 · Server ( what can be known here; the live test reads the server's answer ) */
			$folder = '' !== $base ? self::folder_conflict( $base ) : '';
			if ( '' !== $folder && self::pretty() ) {
				/* translators: %s: folder name */
				$add( 'server', 'bad', __( 'Reaches WordPress', 'wp-easycart' ), sprintf( __( 'Your site’s root folder holds a real folder or file called “%s”, so the server answers store addresses itself and WordPress never sees them. Rename or remove that folder ( ask your host if you aren’t sure what it is ), or give your store page another address.', 'wp-easycart' ), $folder ), array( self::fix_store_page_link() ) );
			} elseif ( ! self::pretty() && '' !== trim( $path, '/' ) && ! isset( $query['ec_store'] ) && ! isset( $query['page_id'] ) && ! isset( $query['p'] ) ) {
				$add( 'server', 'bad', __( 'Reaches WordPress', 'wp-easycart' ), __( 'Your site’s permalinks are set to Plain, so an address like this one never reaches a page. Choose Post name in Settings › Permalinks; your store addresses then look like this one.', 'wp-easycart' ), array( self::wp_link() ) );
			} else {
				$ht = self::htaccess();
				if ( $ht['apache'] && self::pretty() && ! $ht['has'] ) {
					$add( 'server', 'warn', __( 'Reaches WordPress', 'wp-easycart' ), $ht['exists'] ? __( 'Your .htaccess file has no WordPress rules, so the server may answer store addresses itself. The live test below tells for sure.', 'wp-easycart' ) : __( 'Your site has no .htaccess file, so the server may answer store addresses itself. The live test below tells for sure.', 'wp-easycart' ), $ht['writable'] ? array( self::fix( 'htaccess', __( 'Add WordPress’s rules', 'wp-easycart' ) ) ) : array() );
				} else {
					$add( 'server', 'wait', __( 'Reaches WordPress', 'wp-easycart' ), __( 'The live test below shows what the server answers.', 'wp-easycart' ) );
				}
			}

			/* 2 · The store's address */
			if ( ! $stop ) {
				$page_id = self::store_page_id();
				$classic = isset( $query['model_number'] ) && '' !== $query['model_number'];
				if ( ! self::store_page_live() ) {
					$add( 'store', 'bad', __( 'A store address', 'wp-easycart' ), $page_id ? __( 'Your store page isn’t published, so WordPress doesn’t know where store items live and every product, category and brand page says Page not found.', 'wp-easycart' ) : __( 'No store page is chosen, so WordPress doesn’t know where store items live and every product, category and brand page says Page not found.', 'wp-easycart' ), array( self::fix_store_page_link() ) );
				} elseif ( $classic ) {
					$add( 'store', 'ok', __( 'A store address', 'wp-easycart' ), __( 'A classic store link: your store page with ?model_number= after it.', 'wp-easycart' ) );
				} elseif ( ! self::pretty() ) {
					$add( 'store', isset( $query['ec_store'] ) ? 'ok' : 'info', __( 'A store address', 'wp-easycart' ), isset( $query['ec_store'] ) ? __( 'A store item’s address with plain permalinks ( ?ec_store= ).', 'wp-easycart' ) : __( 'This isn’t a store item’s address. With plain permalinks they end in ?ec_store= and the item’s name.', 'wp-easycart' ) );
				} elseif ( trim( $path, '/' ) === $base ) {
					$add( 'store', 'ok', __( 'A store address', 'wp-easycart' ), __( 'This is your store page.', 'wp-easycart' ) );
				} elseif ( 0 === strpos( trim( $path, '/' ) . '/', $base . '/' ) ) {
					/* translators: %s: the store's address, /store/ */
					$add( 'store', 'ok', __( 'A store address', 'wp-easycart' ), sprintf( __( 'It starts with your store page’s address, %s.', 'wp-easycart' ), self::shown_path( $base ) ) );
				} else {
					$target = self::old_base_target( $path );
					$old    = '';
					foreach ( array_keys( self::old_bases() ) as $old_base ) {
						if ( trim( $path, '/' ) === $old_base || 0 === strpos( trim( $path, '/' ) . '/', $old_base . '/' ) ) {
							$old = $old_base;
							break;
						}
					}
					if ( '' !== $old ) {
						if ( '' !== $target ) {
							/* translators: 1: an earlier store address, 2: where it goes now */
							$add( 'store', 'ok', __( 'A store address', 'wp-easycart' ), sprintf( __( 'An earlier address of your store page, %1$s. Shoppers are sent to %2$s.', 'wp-easycart' ), self::shown_path( $old ), self::shown_path( self::path_of( $target ) ) ) );
							$out['verdict'] = array(
								'state' => 'ok',
								/* translators: %s: where the address goes now */
								'text'  => sprintf( __( 'This old address works: shoppers are sent to %s.', 'wp-easycart' ), self::shown_path( self::path_of( $target ) ) ),
							);
							$stop           = true;
						} else {
							/* translators: %s: an earlier store address */
							$add( 'store', 'warn', __( 'A store address', 'wp-easycart' ), sprintf( __( 'An earlier address of your store page, %s, but no store item has the name after it now.', 'wp-easycart' ), self::shown_path( $old ) ) );
						}
					} else {
						/* translators: %s: the store's address, /store/ */
						$add( 'store', 'info', __( 'A store address', 'wp-easycart' ), sprintf( __( 'This isn’t a store address: product, category and brand addresses start with %s.', 'wp-easycart' ), self::shown_path( $base ) ) );
					}
				}
			}

			/* A classic ?model_number= link: the product decides. */
			if ( ! $stop && isset( $query['model_number'] ) && '' !== $query['model_number'] ) {
				global $wpdb;
				$sku = sanitize_text_field( $query['model_number'] );
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, post_id FROM ec_product WHERE model_number = %s LIMIT 1', $sku ) );
				if ( ! $row ) {
					/* translators: %s: SKU */
					$add( 'item', 'bad', __( 'Product', 'wp-easycart' ), sprintf( __( 'No product has the SKU “%s” now; it was changed or the product was deleted.', 'wp-easycart' ), $sku ) );
				} else {
					$owner       = self::owner( (int) $row->post_id );
					$owner       = ( $owner && 'product' === $owner['type'] && (int) $owner['id'] === (int) $row->product_id ) ? $owner : self::product_owner( (int) $row->product_id );
					$out['item'] = $owner;
					self::product_step( $owner, $add );
				}
				return self::finish( $out );
			}

			/* 3 · WordPress's rule */
			$name = '';
			if ( ! $stop ) {
				if ( ! self::pretty() ) {
					$name = isset( $query['ec_store'] ) ? (string) $query['ec_store'] : '';
					if ( '' === $name ) {
						return self::finish( $out );
					}
				} elseif ( '' === trim( $path, '/' ) ) {
					return self::finish( $out );
				} else {
					$under = '' !== $base && 0 === strpos( trim( $path, '/' ) . '/', $base . '/' ) && trim( $path, '/' ) !== $base;
					$rules = get_option( 'rewrite_rules' );
					if ( $under && is_array( $rules ) && $rules && ! isset( $rules[ self::rule_key( $base ) ] ) ) {
						$add( 'rule', 'bad', __( 'WordPress’s rule', 'wp-easycart' ), __( 'WordPress’s saved rules don’t include your store’s address, so store items can’t be found. Refreshing the permalinks puts it back.', 'wp-easycart' ), array( self::fix( 'refresh', __( 'Refresh permalinks', 'wp-easycart' ) ) ) );
					} else {
						$hit = self::match( $path );
						if ( false === $hit ) {
							$add( 'rule', $under ? 'bad' : 'info', __( 'WordPress’s rule', 'wp-easycart' ), __( 'No rule of WordPress’s matches this address, so it says Page not found.', 'wp-easycart' ), $under ? array( self::fix( 'refresh', __( 'Refresh permalinks', 'wp-easycart' ) ) ) : array() );
						} elseif ( isset( $hit['vars']['ec_store'] ) ) {
							$name = (string) $hit['vars']['ec_store'];
							$page = '' === $name || self::items_named( $name, 1 ) ? null : get_page_by_path( trim( $path, '/' ) );
							if ( $page && 'publish' === $page->post_status ) {
								/* translators: %s: page title */
								$add( 'rule', 'ok', __( 'WordPress’s rule', 'wp-easycart' ), sprintf( __( 'Your page “%s” has this address, under your store page. No store item has the name, so WordPress shows the page.', 'wp-easycart' ), self::text( $page->post_title ) ) );
								$out['verdict'] = array(
									'state' => 'ok',
									'text'  => __( 'This address works: it is one of your pages.', 'wp-easycart' ),
								);
								return self::finish( $out );
							}
							/* translators: %s: the item's name */
							$add( 'rule', 'ok', __( 'WordPress’s rule', 'wp-easycart' ), sprintf( __( 'WordPress knows this is a store address and asks WP EasyCart for the item called “%s”.', 'wp-easycart' ), $name ) );
						} else {
							$owner = self::rule_owner( $hit['vars'] );
							if ( $under ) {
								/* translators: 1: who owns the matching rule, 2: the rule */
								$add( 'rule', 'bad', __( 'WordPress’s rule', 'wp-easycart' ), sprintf( __( 'Another rule gets this address first: it goes to %1$s ( rule %2$s ). Give your store page an address nothing else uses, or change the other plugin’s setting.', 'wp-easycart' ), $owner, $hit['rule'] ), array( self::fix_store_page_link() ) );
							} else {
								/* translators: %s: who owns the matching rule */
								$add( 'rule', 'info', __( 'WordPress’s rule', 'wp-easycart' ), sprintf( __( 'WordPress sends this address to %s.', 'wp-easycart' ), $owner ) );
								return self::finish( $out );
							}
						}
					}
				}
			}

			/* 4 · The store item page */
			if ( ! $stop && '' !== $name ) {
				$items = self::items_named( $name, 3 );
				$live  = array_values(
					array_filter(
						$items,
						function ( $row ) {
							return 'trash' !== $row->post_status;
						}
					)
				);
				if ( ! $live ) {
					$old = self::item_by_old_name( $name );
					if ( $old && 'publish' === get_post_status( $old ) ) {
						$owner       = self::owner( $old );
						$out['item'] = $owner;
						/* translators: 1: the item, 2: its address now */
						$add( 'item', 'ok', __( 'Store item page', 'wp-easycart' ), sprintf( __( 'This was the address of %1$s. Shoppers are sent to %2$s.', 'wp-easycart' ), self::item_words( $owner ), self::shown_path( self::path_of( get_permalink( $old ) ) ) ) );
						$out['verdict'] = array(
							'state' => 'ok',
							/* translators: %s: where the address goes now */
							'text'  => sprintf( __( 'This old address works: shoppers are sent to %s.', 'wp-easycart' ), self::shown_path( self::path_of( get_permalink( $old ) ) ) ),
						);
						return self::finish( $out );
					}
					if ( $items ) {
						$owner       = self::owner( (int) $items[0]->ID );
						$out['item'] = $owner;
						/* translators: %s: the item */
						$text  = sprintf( __( 'This page, for %s, is in the Trash.', 'wp-easycart' ), $owner ? self::item_words( $owner ) : '“' . self::text( $items[0]->post_title ) . '”' );
						$fixes = ( $owner && $owner['active'] ) ? array( self::fix( 'publish_page', __( 'Restore and publish it', 'wp-easycart' ), array( 'post' => (int) $items[0]->ID ) ) ) : array();
						$add( 'item', 'bad', __( 'Store item page', 'wp-easycart' ), $text, $fixes );
						return self::finish( $out );
					}
					$found = self::matches( $name, 3 );
					/* translators: %s: the name in the address */
					$text  = sprintf( __( 'No store item is called “%s”.', 'wp-easycart' ), $name );
					$fixes = array();
					if ( $found ) {
						$best = $found[0];
						/* translators: 1: the item, 2: its address */
						$text   .= ' ' . sprintf( __( 'Closest: %1$s, at %2$s.', 'wp-easycart' ), self::item_words( $best['owner'] ), $best['path'] );
						if ( class_exists( 'ec_url_redirects' ) && self::is_store_path( $path ) ) {
							$fixes[] = self::fix(
								'redirect',
								__( 'Send this address there', 'wp-easycart' ),
								array(
									'path' => trim( $path, '/' ),
									'post' => (int) $best['id'],
								),
								true
							);
						}
						$fixes[] = self::link( __( 'Open it', 'wp-easycart' ), $best['owner'] && '' !== $best['owner']['edit'] ? $best['owner']['edit'] : get_permalink( $best['id'] ) );
					} else {
						$text .= ' ' . __( 'It may have been renamed before WP EasyCart kept old addresses, or deleted.', 'wp-easycart' );
					}
					$out['matches'] = $found;
					$add( 'item', 'bad', __( 'Store item page', 'wp-easycart' ), $text, $fixes );
					return self::finish( $out );
				}
				$row         = $live[0];
				$owner       = self::owner( (int) $row->ID );
				$out['item'] = $owner;
				$group = self::name_group( $name );
				if ( $group ) {
					$shared = self::shared_words( $group );
					$add( 'shared', $shared['state'], __( 'Shared address', 'wp-easycart' ), $shared['text'], $shared['fixes'] );
				}
				if ( in_array( $row->post_status, array( 'draft', 'pending', 'future' ), true ) ) {
					/* translators: 1: the item, 2: post status */
					$text  = sprintf( __( 'The page for %1$s isn’t published ( %2$s ), so shoppers get Page not found.', 'wp-easycart' ), $owner ? self::item_words( $owner ) : '“' . self::text( $row->post_title ) . '”', $row->post_status );
					$fixes = ( $owner && $owner['active'] ) ? array( self::fix( 'publish_page', __( 'Publish it', 'wp-easycart' ), array( 'post' => (int) $row->ID ) ) ) : array();
					$add( 'item', 'bad', __( 'Store item page', 'wp-easycart' ), $text, $fixes );
					return self::finish( $out );
				}
				if ( ! $owner ) {
					$add( 'item', 'bad', __( 'Store item page', 'wp-easycart' ), __( 'This store item page doesn’t name a product, category or brand, so it shows nothing. Delete it, or link the product to it again.', 'wp-easycart' ) );
					return self::finish( $out );
				}
				$clean = sanitize_title( rawurldecode( $row->post_name ) );
				if ( '' !== $clean && rawurldecode( $row->post_name ) !== rawurldecode( $clean ) ) {
					/* translators: %s: cleaned address */
					$add( 'item', 'warn', __( 'Store item page', 'wp-easycart' ), sprintf( __( 'The address has characters WordPress wouldn’t use. Some browsers and links change them, which then says Page not found. Cleaned it would be %s.', 'wp-easycart' ), self::shown_path( $base . '/' . rawurldecode( $clean ) ) ), array( self::fix( 'clean_name', __( 'Clean the address', 'wp-easycart' ), array( 'post' => (int) $row->ID ) ) ) );
				}
				/* translators: %s: the item */
				$add( 'item', 'ok', __( 'Store item page', 'wp-easycart' ), sprintf( __( 'The page for %s.', 'wp-easycart' ), self::item_words( $owner ) ) );

				/* 5 · The product, category or brand */
				if ( 'product' === $owner['type'] ) {
					if ( $owner['exists'] && ! $owner['own'] ) {
						$add( 'product', 'warn', __( 'Product', 'wp-easycart' ), __( 'The product links to another page, so its links don’t come here. Linking it to its own page again fixes both.', 'wp-easycart' ), array( self::fix( 'product_page', __( 'Link the product to its own page', 'wp-easycart' ), array( 'product' => (int) $owner['id'] ) ) ) );
					}
					self::product_step( $owner, $add, 'private' === $row->post_status ? (int) $row->ID : 0 );
				} elseif ( ! $owner['exists'] ) {
					/* translators: %s: category, brand */
					$add( 'product', 'bad', __( 'Category or brand', 'wp-easycart' ), __( 'The category or brand this page shows was deleted, so the page shows nothing.', 'wp-easycart' ) );
				} elseif ( ! $owner['active'] ) {
					/* translators: %s: the item */
					$add( 'product', 'bad', __( 'Category or brand', 'wp-easycart' ), sprintf( __( '%s is switched off, so shoppers get Page not found.', 'wp-easycart' ), ucfirst( self::item_words( $owner ) ) ), array( self::link( __( 'Open it', 'wp-easycart' ), $owner['edit'] ) ) );
				} elseif ( 'private' === $row->post_status ) {
					/* translators: %s: the item */
					$add( 'product', 'bad', __( 'Category or brand', 'wp-easycart' ), sprintf( __( 'The page for %s is private, so shoppers get Page not found.', 'wp-easycart' ), self::item_words( $owner ) ), array( self::fix( 'publish_page', __( 'Publish it', 'wp-easycart' ), array( 'post' => (int) $row->ID ) ) ) );
				} else {
					/* translators: %s: the item */
					$add( 'product', 'ok', __( 'Category or brand', 'wp-easycart' ), sprintf( __( '%s is switched on.', 'wp-easycart' ), ucfirst( self::item_words( $owner ) ) ) );
				}
			}
			return self::finish( $out );
		}

		/** The owner() of a product found by id ( a classic link names the product, not its page ). */
		private static function product_owner( $product_id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, title, model_number, activate_in_store, post_id FROM ec_product WHERE product_id = %d', (int) $product_id ) );
			if ( ! $row ) {
				return null;
			}
			return array(
				'type'    => 'product',
				'id'      => (int) $row->product_id,
				'title'   => self::text( $row->title ),
				'sku'     => (string) $row->model_number,
				'active'  => (bool) $row->activate_in_store,
				'exists'  => true,
				'own'     => true,
				'post_id' => (int) $row->post_id,
				'edit'    => admin_url( 'admin.php?page=wp-easycart-products&subpage=products&product_id=' . (int) $row->product_id . '&ec_admin_form_action=edit' ),
			);
		}

		/**
		 * The product step: there, switched on.
		 *
		 * @param array|null $owner   owner().
		 * @param callable   $add     The trace's step adder.
		 * @param int        $private The store item page when it is private.
		 */
		private static function product_step( $owner, $add, $private = 0 ) {
			if ( ! $owner || ! $owner['exists'] ) {
				$sku = $owner ? $owner['sku'] : '';
				/* translators: %s: SKU */
				$add( 'product', 'bad', __( 'Product', 'wp-easycart' ), '' !== $sku ? sprintf( __( 'The page asks for the SKU “%s”, and no product has it now: it was changed or the product was deleted. Shoppers see “product not found”.', 'wp-easycart' ), $sku ) : __( 'The product this page shows was deleted.', 'wp-easycart' ) );
				return;
			}
			if ( ! $owner['active'] ) {
				/* translators: %s: the product */
				$add( 'product', 'bad', __( 'Product', 'wp-easycart' ), sprintf( __( '%s is switched off, so its page is private: shoppers get Page not found, and you see the page only because you’re signed in.', 'wp-easycart' ), self::item_words( $owner ) ), array( self::fix( 'switch_on', __( 'Switch it on', 'wp-easycart' ), array( 'product' => (int) $owner['id'] ), true ), self::link( __( 'Open the product', 'wp-easycart' ), $owner['edit'] ) ) );
				return;
			}
			if ( $private ) {
				/* translators: %s: the product */
				$add( 'product', 'bad', __( 'Product', 'wp-easycart' ), sprintf( __( '%s is switched on, but its page is still private, so shoppers get Page not found.', 'wp-easycart' ), self::item_words( $owner ) ), array( self::fix( 'publish_page', __( 'Publish its page', 'wp-easycart' ), array( 'post' => $private ) ) ) );
				return;
			}
			/* translators: %s: the product */
			$add( 'product', 'ok', __( 'Product', 'wp-easycart' ), sprintf( __( '%s is switched on.', 'wp-easycart' ), self::item_words( $owner ) ) );
		}

		/** The verdict: the first step that failed, else ok. Steps after a stop show as not checked. */
		private static function finish( $out ) {
			if ( null === $out['verdict'] ) {
				foreach ( $out['steps'] as $step ) {
					if ( 'bad' === $step['state'] ) {
						$out['verdict'] = array(
							'state' => 'bad',
							'text'  => $step['text'],
						);
						break;
					}
				}
			}
			if ( null === $out['verdict'] ) {
				$warn = false;
				$info = false;
				foreach ( $out['steps'] as $step ) {
					$warn = $warn || 'warn' === $step['state'];
					$info = $info || ( 'info' === $step['state'] && in_array( $step['key'], array( 'store', 'rule' ), true ) );
				}
				$out['verdict'] = array(
					'state' => $info ? 'info' : ( $warn ? 'warn' : 'ok' ),
					'text'  => $info ? __( 'This isn’t a store item’s address, so Store links can only say where WordPress sends it.', 'wp-easycart' ) : __( 'WordPress finds this address. The live test shows what shoppers get.', 'wp-easycart' ),
				);
			}
			$keys = wp_list_pluck( $out['steps'], 'key' );
			foreach ( array(
				'server'  => __( 'Reaches WordPress', 'wp-easycart' ),
				'store'   => __( 'A store address', 'wp-easycart' ),
				'rule'    => __( 'WordPress’s rule', 'wp-easycart' ),
				'item'    => __( 'Store item page', 'wp-easycart' ),
				'product' => __( 'Product', 'wp-easycart' ),
			) as $key => $title ) {
				if ( ! in_array( $key, $keys, true ) && 'bad' === $out['verdict']['state'] ) {
					$out['steps'][] = array(
						'key'   => $key,
						'state' => 'skip',
						'title' => $title,
						'text'  => __( 'Not checked: the step above has to work first.', 'wp-easycart' ),
						'fixes' => array(),
					);
				}
			}
			return $out;
		}

		/*
		---------------------------------------------------------------------------------------------------------------
		 * live()
		 * ------------------------------------------------------------------------------------------------------------- */

		/**
		 * Fetch an address as a signed-out shopper ( D6: only when a person asks ). A 404 is fetched again with a query string that
		 * page caches skip, so a cached Page not found shows as one ( C15 ).
		 *
		 * @param string $url An address on this site ( clean_url() ).
		 * @return array state ok | redirect | bad | error, code, ms, WordPress ( WordPress drew the answer ), location, cache ( header
		 *               words ), cached ( the 404 came from a cache ), text.
		 */
		public static function live( $url ) {
			$get              = function ( $address ) {
				$start = microtime( true );
				$res   = wp_remote_get(
					$address,
					array(
						'timeout'     => 12,
						'redirection' => 0,
						'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
						'user-agent'  => 'WP EasyCart store link check; ' . home_url( '/' ),
						'headers'     => array( 'Cache-Control' => 'no-cache' ),
						'cookies'     => array(),
					)
				);
				return array( $res, (int) round( ( microtime( true ) - $start ) * 1000 ) );
			};
			list( $res, $ms ) = $get( $url );
			if ( is_wp_error( $res ) ) {
				return array(
					'state' => 'error',
					'code'  => 0,
					'ms'    => $ms,
					/* translators: %s: the error */
					'text'  => sprintf( __( 'Your site couldn’t open its own page ( %s ). Some hosts block that; open the address in a private browser window instead.', 'wp-easycart' ), $res->get_error_message() ),
				);
			}
			$code  = (int) wp_remote_retrieve_response_code( $res );
			$body  = substr( (string) wp_remote_retrieve_body( $res ), 0, 300000 );
			$wp    = false !== stripos( $body, '/wp-content/' ) || false !== stripos( $body, '/wp-includes/' ) || false !== stripos( $body, 'api.w.org' );
			$cache = array();
			foreach ( array( 'x-cache', 'cf-cache-status', 'x-litespeed-cache', 'x-proxy-cache', 'x-cache-status', 'x-sucuri-cache', 'x-kinsta-cache', 'x-wpe-cached', 'x-varnish-cache', 'x-rocket-nginx-serving-static' ) as $header ) {
				$value = wp_remote_retrieve_header( $res, $header );
				if ( '' !== (string) $value ) {
					$cache[] = $header . ': ' . ( is_array( $value ) ? implode( ', ', $value ) : $value );
				}
			}
			$out = array(
				'state'     => 'ok',
				'code'      => $code,
				'ms'        => $ms,
				'wordpress' => $wp,
				'location'  => (string) wp_remote_retrieve_header( $res, 'location' ),
				'cache'     => $cache,
				'cached'    => false,
				'text'      => '',
			);
			if ( $code >= 200 && $code < 300 ) {
				/* translators: 1: status code, 2: milliseconds */
				$out['text'] = sprintf( __( '%1$d: the page opens for shoppers ( %2$s ms ).', 'wp-easycart' ), $code, number_format_i18n( $ms ) );
			} elseif ( $code >= 300 && $code < 400 ) {
				$out['state'] = 'redirect';
				/* translators: 1: status code, 2: where it goes */
				$out['text'] = sprintf( __( '%1$d: shoppers are sent to %2$s.', 'wp-easycart' ), $code, self::shown_path( self::path_of( $out['location'] ) ) );
			} elseif ( 404 === $code ) {
				$out['state']  = 'bad';
				$sep           = false === strpos( $url, '?' ) ? '?' : '&';
				list( $fresh ) = $get( $url . $sep . 'wpec_link_check=' . time() );
				$fresh_code    = is_wp_error( $fresh ) ? 0 : (int) wp_remote_retrieve_response_code( $fresh );
				if ( $fresh_code >= 200 && $fresh_code < 400 ) {
					$out['cached'] = true;
					$out['text']   = __( '404 Page not found, from a cache: the page itself works now. Clear your page cache ( your cache plugin, your host’s panel, or Cloudflare ) so shoppers get it too.', 'wp-easycart' );
					$purge         = self::purge_fix();
					$out['fixes']  = ( $purge && self::can_fix( 'purge_cache' ) ) ? array( $purge ) : array();
				} elseif ( ! $wp ) {
					$out['text'] = __( '404 Page not found, answered by the server itself: WordPress never saw the address. The server needs WordPress’s rewrite rules ( .htaccess on Apache and LiteSpeed; your host adds them on nginx ).', 'wp-easycart' );
				} else {
					/* translators: %s: milliseconds */
					$out['text'] = sprintf( __( '404 Page not found ( %s ms ).', 'wp-easycart' ), number_format_i18n( $ms ) );
				}
			} else {
				$out['state'] = 'bad';
				/* translators: %d: status code */
				$out['text'] = sprintf( __( 'The site answered %d.', 'wp-easycart' ), $code );
			}
			return $out;
		}

		/*
		---------------------------------------------------------------------------------------------------------------
		 * scan()
		 * ------------------------------------------------------------------------------------------------------------- */

		/**
		 * Check the whole store, kept for a day ( forgotten after a fix ).
		 *
		 * @param bool $fresh Check now.
		 * @return array at, items ( store item pages checked ), problems, info: each id, state, title, text, rows ( text, fixes ), fixes.
		 */
		public static function scan( $fresh = false ) {
			if ( ! $fresh ) {
				$kept = get_transient( self::SCAN );
				if ( is_array( $kept ) && isset( $kept['at'] ) ) {
					return $kept;
				}
			}
			global $wpdb;
			$base     = self::base();
			$problems = array();
			$info     = array();
			$item     = function ( $id, $state, $title, $text, $rows = array(), $fixes = array(), $count = 1 ) {
				return array(
					'id'    => $id,
					'count' => max( 1, (int) $count ),
					'state' => $state,
					'title' => $title,
					'text'  => $text,
					'rows'  => $rows,
					'fixes' => $fixes,
				);
			};

			/* C4 the store page */
			if ( ! self::store_page_live() ) {
				$problems[] = $item( 'store_page', 'bad', __( 'No published store page', 'wp-easycart' ), __( 'WordPress doesn’t know where store items live, so every product, category and brand page says Page not found.', 'wp-easycart' ), array(), array( self::fix_store_page_link() ) );
			}

			/* Plain permalinks */
			if ( ! self::pretty() ) {
				$info[] = $item( 'plain', 'info', __( 'Plain permalinks', 'wp-easycart' ), __( 'Your store addresses end in ?ec_store= and the item’s name. They work, but addresses with words in them ( Post name ) are easier to share and rank better.', 'wp-easycart' ), array(), array( self::wp_link() ) );
			}

			if ( self::pretty() && '' !== $base && self::store_page_live() ) {
				/* C2 */
				$folder = self::folder_conflict( $base );
				if ( '' !== $folder ) {
					/* translators: %s: folder name */
					$problems[] = $item( 'folder', 'bad', __( 'A folder has your store’s address', 'wp-easycart' ), sprintf( __( 'Your site’s root folder holds a real folder or file called “%s”, so the server answers store addresses itself. Rename or remove it ( ask your host if you aren’t sure what it is ), or give your store page another address.', 'wp-easycart' ), $folder ), array(), array( self::fix_store_page_link() ) );
				}
				/* C1 */
				$ht = self::htaccess();
				if ( $ht['apache'] && ! $ht['has'] ) {
					$problems[] = $item( 'htaccess', 'warn', __( 'No WordPress rules in .htaccess', 'wp-easycart' ), $ht['exists'] ? __( 'Your .htaccess file has no WordPress rules. If every page but your home page says Page not found, the server needs them.', 'wp-easycart' ) : __( 'Your site has no .htaccess file. If every page but your home page says Page not found, the server needs WordPress’s rules in one.', 'wp-easycart' ), array(), $ht['writable'] ? array( self::fix( 'htaccess', __( 'Add WordPress’s rules', 'wp-easycart' ) ) ) : array() );
				}
				/* C3 after the automatic refresh: still missing */
				$rules = get_option( 'rewrite_rules' );
				if ( is_array( $rules ) && $rules && ! isset( $rules[ self::rule_key( $base ) ] ) ) {
					$problems[] = $item( 'rule', 'bad', __( 'WordPress isn’t keeping your store’s rule', 'wp-easycart' ), __( 'WordPress’s saved rules don’t include your store’s address, so store items can’t be found. If it comes back after a refresh, another plugin is removing it.', 'wp-easycart' ), array(), array( self::fix( 'refresh', __( 'Refresh permalinks', 'wp-easycart' ) ) ) );
				} else {
					/* C6 another rule first */
					$hit = self::match( $base . '/wpec-link-check-sample' );
					if ( is_array( $hit ) && ! isset( $hit['vars']['ec_store'] ) ) {
						/* translators: 1: the store's address, 2: who owns the matching rule */
						$problems[] = $item( 'shadow', 'bad', __( 'Another rule gets your store’s addresses first', 'wp-easycart' ), sprintf( __( 'Addresses under %1$s go to %2$s before WP EasyCart sees them. Give your store page an address nothing else uses, or change the other plugin’s setting.', 'wp-easycart' ), self::shown_path( $base ), self::rule_owner( $hit['vars'] ) ), array(), array( self::fix_store_page_link() ) );
					}
				}
				/* C5 pages under the store page ( shown since 6.0.8 ) */
				$children = get_pages(
					array(
						'child_of'    => self::store_page_id(),
						'post_status' => 'publish',
					)
				);
				if ( $children ) {
					$rows = array();
					foreach ( array_slice( $children, 0, self::SHOW ) as $child ) {
						$rows[] = array(
							'text'  => '“' . self::text( $child->post_title ) . '” ' . self::shown_path( get_page_uri( $child ) ),
							'fixes' => array(),
						);
					}
					/* translators: %d: number of pages */
					$info[] = $item( 'children', 'info', __( 'Pages under your store page', 'wp-easycart' ), sprintf( _n( '%d page sits under your store page. WP EasyCart shows it when no store item has its name ( before 6.0.8 it said Page not found ).', '%d pages sit under your store page. WP EasyCart shows them when no store item has their name ( before 6.0.8 they said Page not found ).', count( $children ), 'wp-easycart' ), count( $children ) ), $rows );
				}
			}

			/* 6.0.8: what the store owner dismissed stays out ( dismiss() ); $found = every key a check read, when it read them all */
			$dismissed = self::dismissed();
			$hidden    = array();
			$found     = array();
			$hide      = function ( $id, $state, $count ) use ( &$hidden ) {
				$hidden[] = array(
					'id'    => $id,
					'state' => $state,
					'count' => $count,
					'title' => self::problem_title( $id, $count ),
				);
			};

			/* C7 products not linked to their own page ( the 6.0.4 scan ) */
			if ( class_exists( 'wp_easycart_admin_store_status' ) && method_exists( 'wp_easycart_admin_store_status', 'instance' ) ) {
				$status = wp_easycart_admin_store_status::instance();
				if ( method_exists( $status, 'scan_product_pages' ) && method_exists( $status, 'product_page_text' ) ) {
					$pages                  = $status->scan_product_pages();
					$pages                  = $pages['problems'];
					$found['product_pages'] = array_keys( $pages );

					list( $shown, $off ) = self::split_keys( $dismissed, 'product_pages', array_keys( $pages ) );
					if ( $off ) {
						$hide( 'product_pages', 'bad', count( $off ) );
					}
					if ( $shown ) {
						$rows = array();
						foreach ( array_slice( $shown, 0, self::LIST_MAX ) as $product_id ) {
							$row    = $pages[ (int) $product_id ];
							$rows[] = array(
								'key'   => (string) $product_id,
								'text'  => $status->product_page_text( $row ),
								'fixes' => array( self::fix( 'product_page', __( 'Link it', 'wp-easycart' ), array( 'product' => (int) $row->product_id ) ) ),
							);
						}
						$problems[] = $item( 'product_pages', 'bad', self::problem_title( 'product_pages', count( $shown ) ), __( 'Their links go to another page, a page that no longer exists, or a page for another SKU.', 'wp-easycart' ), $rows, array( self::job( 'fix-product-pages', __( 'Link every product to its own page', 'wp-easycart' ) ) ), count( $shown ) );
					}
				}
			}

			/* C7 pages of switched-on items that aren't published */
			$unpublished = array();
			$read        = self::unpublished_rows( self::DISMISS_MAX );
			foreach ( $read as $row ) {
				$unpublished[ (string) (int) $row->ID ] = $row;
			}
			if ( count( $read ) < self::DISMISS_MAX ) {
				$found['unpublished'] = array_keys( $unpublished );
			}
			list( $shown, $off ) = self::split_keys( $dismissed, 'unpublished', array_keys( $unpublished ) );
			if ( $off ) {
				$hide( 'unpublished', 'bad', count( $off ) );
			}
			if ( $shown ) {
				$rows = array();
				foreach ( array_slice( $shown, 0, self::LIST_MAX ) as $post_key ) {
					$row    = $unpublished[ $post_key ];
					$rows[] = array(
						'key'   => (string) $post_key,
						'text'  => sprintf(
							/* translators: 1: the product, 2: its page's status */
							__( '%1$s: %2$s', 'wp-easycart' ),
							self::item_words(
								array(
									'type'  => 'product',
									'title' => self::text( $row->title ),
									'sku'   => (string) $row->model_number,
									'id'    => (int) $row->product_id,
								)
							),
							self::status_words( $row->post_status )
						),
						'fixes' => array( self::fix( 'publish_page', __( 'Publish it', 'wp-easycart' ), array( 'post' => (int) $row->ID ) ) ),
					);
				}
				$problems[] = $item( 'unpublished', 'bad', self::problem_title( 'unpublished', count( $shown ) ), __( 'Their pages are drafts, private or in the Trash, so shoppers get Page not found.', 'wp-easycart' ), $rows, array( self::fix( 'publish_pages', __( 'Publish them all', 'wp-easycart' ) ) ), count( $shown ) );
			}

			/* C8 two items, one address: the newest published item keeps it, every other one never shows ( D: 6.0.8 polish ) */
			$names = self::shared_names( self::DISMISS_MAX );
			if ( count( $names ) < self::DISMISS_MAX ) {
				$found['duplicates'] = $names;
			}
			list( $shared, $off ) = self::split_keys( $dismissed, 'duplicates', $names );
			if ( $off ) {
				$hide( 'duplicates', 'warn', count( $off ) );
			}
			if ( $shared ) {
				$rows    = array();
				$blocked = false;
				foreach ( array_slice( $shared, 0, self::LIST_MAX ) as $name ) {
					$group = self::name_group( $name );
					if ( ! $group ) {
						continue;
					}
					$words   = self::shared_words( $group );
					$blocked = $blocked || 'bad' === $words['state'];
					$path    = self::name_path( $name );
					$rows[]  = array(
						'key'    => (string) $name,
						/* translators: 1: address, 2: what shoppers get there */
						'text'   => sprintf( __( '%1$s: %2$s', 'wp-easycart' ), $path, $words['text'] ),
						'fixes'  => $words['fixes'],
						'shared' => array(
							'path'       => $path,
							'url'        => home_url( $path ),
							'state'      => $words['state'],
							'keep'       => $words['keep_words'],
							'keep_edit'  => $words['keep'] ? $words['keep']['edit'] : '',
							'keep_owner' => $words['keep'],
							'moved'      => $words['moved'],
						),
					);
				}
				if ( $rows ) {
					$total = count( $shared ) <= self::LIST_MAX ? count( $rows ) : ( count( $names ) < self::DISMISS_MAX ? count( $shared ) : max( count( $shared ), self::shared_names_count() - count( $off ) ) );
					$fixes = array();
					if ( $total > 1 ) {
						/* translators: %s: number of addresses */
						$fixes[] = self::fix( 'unique_names', sprintf( __( 'Fix all %s', 'wp-easycart' ), number_format_i18n( $total ) ), array(), true );
					}
					$problems[] = $item(
						'duplicates',
						$blocked ? 'bad' : 'warn',
						self::problem_title( 'duplicates', $total ),
						/* translators: %s: an example of a new address */
						sprintf( __( 'Shoppers who open one of these addresses always see the same item, so the other item’s page never shows. A fix gives that item the next free address, such as %s; the item shoppers see now keeps its address. If the other item is a copy you don’t need, you can delete it instead.', 'wp-easycart' ), $rows[0]['shared']['moved'][0]['path'] ),
						$rows,
						$fixes,
						$total
					);
				}
			}

			/* C9 odd characters */
			$odd  = array();
			$read = self::odd_names( self::DISMISS_MAX );
			foreach ( $read as $row ) {
				$odd[ (string) (int) $row->ID ] = $row;
			}
			if ( count( $read ) < self::DISMISS_MAX ) {
				$found['odd'] = array_keys( $odd );
			}
			list( $shown, $off ) = self::split_keys( $dismissed, 'odd', array_keys( $odd ) );
			if ( $off ) {
				$hide( 'odd', 'warn', count( $off ) );
			}
			if ( $shown ) {
				$rows = array();
				foreach ( array_slice( $shown, 0, self::LIST_MAX ) as $post_key ) {
					$row    = $odd[ $post_key ];
					$owner  = self::owner( (int) $row->ID );
					$rows[] = array(
						'key'   => (string) $post_key,
						'text'  => ( $owner ? self::item_words( $owner ) . ': ' : '' ) . self::shown_path( $base . '/' . rawurldecode( $row->post_name ) ),
						'fixes' => array( self::fix( 'clean_name', __( 'Clean it', 'wp-easycart' ), array( 'post' => (int) $row->ID ) ) ),
					);
				}
				$problems[] = $item( 'odd', 'warn', self::problem_title( 'odd', count( $shown ) ), __( 'Spaces, capitals or punctuation in an address get changed by some browsers and links, which then say Page not found. The old address keeps working after a clean.', 'wp-easycart' ), $rows, array( self::fix( 'clean_names', __( 'Clean them all', 'wp-easycart' ) ) ), count( $shown ) );
			}

			/* problems with the whole store are dismissed as one ( * ); a check that ran and found nothing lets its dismissal go */
			$checked = array( 'store_page' );
			if ( self::pretty() && '' !== $base && self::store_page_live() ) {
				$checked = array_merge( $checked, array( 'folder', 'htaccess', 'rule', 'shadow' ) );
			}
			foreach ( $checked as $id ) {
				$found[ $id ] = array();
			}
			foreach ( $problems as $i => $problem ) {
				if ( ! in_array( $problem['id'], self::SITE_WIDE, true ) ) {
					continue;
				}
				$found[ $problem['id'] ] = array( '*' );
				if ( in_array( '*', isset( $dismissed[ $problem['id'] ] ) ? (array) $dismissed[ $problem['id'] ] : array(), true ) ) {
					$hidden[] = array(
						'id'    => $problem['id'],
						'state' => $problem['state'],
						'count' => 1,
						'title' => $problem['title'],
					);
					unset( $problems[ $i ] );
				}
			}
			$problems = array_values( $problems );
			$kept     = $dismissed;
			foreach ( $found as $id => $keys ) {
				if ( isset( $kept[ $id ] ) ) {
					$still = array_values( array_intersect( array_map( 'strval', (array) $kept[ $id ] ), array_map( 'strval', $keys ) ) );
					if ( $still ) {
						$kept[ $id ] = $still;
					} else {
						unset( $kept[ $id ] );
					}
				}
			}
			if ( $kept !== $dismissed ) {
				update_option( self::DISMISSED, $kept, false );
			}

			/* Switched off: their pages say Page not found to shoppers, as they should ( D4 ). */
			$off = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_product WHERE activate_in_store = 0' );
			if ( $off ) {
				/* translators: %s: number of products */
				$info[] = $item( 'switched_off', 'info', sprintf( _n( '%s product is switched off', '%s products are switched off', $off, 'wp-easycart' ), number_format_i18n( $off ) ), __( 'Shoppers get Page not found at their addresses. You see those pages because you’re signed in, so test in a private browser window.', 'wp-easycart' ) );
			}

			/* C15 a page cache: after a fix it may keep showing Page not found */
			$caches = self::cache_plugins();
			if ( $caches ) {
				/* translators: %s: cache plugin names */
				$info[] = $item( 'cache', 'info', sprintf( __( 'Your site uses %s', 'wp-easycart' ), implode( ', ', $caches ) ), __( 'A page cache can keep showing Page not found after an address is fixed. Clear it after a fix if shoppers still get the old answer.', 'wp-easycart' ), array(), array( self::purge_fix() ) );
			}

			/* C16 translated sites */
			if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
				$info[] = $item( 'wpml', 'info', __( 'WPML is active', 'wp-easycart' ), __( 'If product pages say Page not found in another language, set Store Items to “Translatable – use translation if available or fallback to default language” in WPML › Settings › Post Types Translation.', 'wp-easycart' ) );
			}

			$scan = array(
				'at'        => time(),
				'items'     => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'ec_store' AND post_status IN ( 'publish', 'private' )" ),
				'problems'  => $problems,
				'info'      => $info,
				'dismissed' => $hidden,
			);
			set_transient( self::SCAN, $scan, DAY_IN_SECONDS );
			update_option( self::NEEDS, self::needs( $scan ) + array( 'at' => time() ), true );
			return $scan;
		}

		/**
		 * Published store item pages whose name WordPress's own cleaning would change ( C9 ). Read in PHP: a database REGEXP can't
		 * tell capitals apart in every MySQL and MariaDB collation.
		 *
		 * @param int $limit Rows.
		 * @return array Rows ID, post_name.
		 */
		public static function odd_names( $limit = 500 ) {
			global $wpdb;
			$odd   = array();
			$after = 0;
			$found = 0;
			for ( $round = 0; $round < 50 && $found < $limit; $round++ ) {
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_name FROM {$wpdb->posts} WHERE post_type = 'ec_store' AND post_status = 'publish' AND ID > %d ORDER BY ID LIMIT 2000", $after ) );
				if ( ! $rows ) {
					break;
				}
				foreach ( $rows as $row ) {
					$after = (int) $row->ID;
					$name  = rawurldecode( (string) $row->post_name );
					if ( '' === $name || preg_match( '/^[a-z0-9_-]+$/', $name ) ) {
						continue;
					}
					$clean = rawurldecode( sanitize_title( $name ) );
					if ( '' !== $clean && $name !== $clean ) {
						$odd[] = $row;
						++$found;
					}
				}
			}
			return array_slice( $odd, 0, $limit );
		}

		/** A post status in words. */
		private static function status_words( $status ) {
			$map = array(
				'draft'   => __( 'a draft', 'wp-easycart' ),
				'pending' => __( 'pending review', 'wp-easycart' ),
				'future'  => __( 'scheduled', 'wp-easycart' ),
				'trash'   => __( 'in the Trash', 'wp-easycart' ),
				'private' => __( 'private', 'wp-easycart' ),
			);
			return isset( $map[ $status ] ) ? $map[ $status ] : (string) $status;
		}

		/*
		---------------------------------------------------------------------------------------------------------------
		 * Fixes
		 * ------------------------------------------------------------------------------------------------------------- */

		/** A fix button: code, label, args, primary. */
		public static function fix( $code, $label, $args = array(), $primary = false ) {
			return array(
				'code'    => $code,
				'label'   => $label,
				'args'    => $args,
				'primary' => (bool) $primary,
			);
		}

		/** A link button. */
		public static function link( $label, $url ) {
			return array(
				'code'  => '',
				'label' => $label,
				'url'   => (string) $url,
			);
		}

		/** A Diagnostics repair job ( store-status-v2.js runs it ). */
		public static function job( $job, $label ) {
			return array(
				'code'  => '',
				'label' => $label,
				'job'   => $job,
				'url'   => admin_url( 'admin.php?page=wp-easycart-status&subpage=store-status&ec_admin_form_action=' . $job . '&wp_easycart_nonce=' . wp_create_nonce( 'wp-easycart-' . $job ) ),
			);
		}

		/** A link to Settings › Store details' store pages. */
		public static function fix_store_page_link() {
			return self::link( __( 'Open your store pages', 'wp-easycart' ), admin_url( 'admin.php?page=wp-easycart-settings&subpage=initial-setup&highlight=ec_option_storepage' ) );
		}

		/**
		 * A link to Settings › Permalinks.
		 *
		 * @return array
		 */
		public static function wp_link() {
			return self::link( __( 'Open Settings › Permalinks', 'wp-easycart' ), admin_url( 'options-permalink.php' ) );
		}

		/**
		 * Who may run a fix.
		 *
		 * @param string $code Fix.
		 * @return bool
		 */
		public static function can_fix( $code ) {
			if ( defined( 'WP_CLI' ) && WP_CLI && ! is_user_logged_in() ) {
				return true; /* wp easycart links fix: WP-CLI already runs with the server's own access */
			}
			if ( 'htaccess' === $code ) {
				return current_user_can( 'manage_options' );
			}
			if ( in_array( $code, array( 'refresh', 'purge_cache' ), true ) ) {
				return current_user_can( 'manage_options' ) || current_user_can( 'wpec_diagnostics' ) || current_user_can( 'wpec_manager' );
			}
			return current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) || current_user_can( 'wpec_manager' );
		}

		/**
		 * Run a fix.
		 *
		 * @param string $code refresh | htaccess | switch_on | publish_page | publish_pages | unique_name | clean_name | clean_names |
		 *                     product_page | redirect | purge_cache.
		 * @param array  $args product, post, path ( redirect: the address to send on ).
		 * @return array|WP_Error message, and log entry written.
		 */
		public static function run_fix( $code, $args = array() ) {
			global $wpdb;
			$args = is_array( $args ) ? $args : array();
			if ( ! self::can_fix( $code ) ) {
				return new WP_Error( 'cap', __( 'You don’t have permission to do that.', 'wp-easycart' ) );
			}
			$product = isset( $args['product'] ) ? (int) $args['product'] : 0;
			$post_id = isset( $args['post'] ) ? (int) $args['post'] : 0;
			$path    = isset( $args['path'] ) ? trim( (string) $args['path'], '/' ) : '';
			$message = '';
			switch ( $code ) {
				case 'refresh':
					self::forget();
					flush_rewrite_rules( false );
					$message = __( 'Permalinks refreshed.', 'wp-easycart' );
					break;

				case 'htaccess':
					$ht = self::htaccess();
					if ( ! $ht['apache'] || $ht['has'] || ! $ht['writable'] ) {
						return new WP_Error( 'htaccess', __( 'WordPress’s rules can’t be added here: the file already has them, can’t be written, or the server isn’t Apache.', 'wp-easycart' ) );
					}
					if ( ! function_exists( 'save_mod_rewrite_rules' ) ) {
						require_once ABSPATH . 'wp-admin/includes/misc.php';
					}
					flush_rewrite_rules( true );
					$ht = self::htaccess();
					if ( ! $ht['has'] ) {
						return new WP_Error( 'htaccess', __( 'WordPress couldn’t write its rules to .htaccess. Ask your host to add them.', 'wp-easycart' ) );
					}
					$message = __( 'WordPress’s rules are in .htaccess now.', 'wp-easycart' );
					break;

				case 'switch_on':
					$row = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, title, model_number FROM ec_product WHERE product_id = %d', $product ) );
					if ( ! $row ) {
						return new WP_Error( 'product', __( 'That product no longer exists.', 'wp-easycart' ) );
					}
					$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET activate_in_store = 1 WHERE product_id = %d', $product ) );
					self::sync_product_page( $product );
					do_action( 'wpeasycart_product_updated', $product );
					$message = sprintf(
						/* translators: %s: the product */
						__( '%s is switched on.', 'wp-easycart' ),
						self::item_words(
							array(
								'type'  => 'product',
								'title' => self::text( $row->title ),
								'sku'   => (string) $row->model_number,
								'id'    => $product,
							)
						)
					);
					break;

				case 'publish_page':
					$done = self::publish_item_page( $post_id );
					if ( is_wp_error( $done ) ) {
						return $done;
					}
					$message = __( 'The page is published.', 'wp-easycart' );
					break;

				case 'publish_pages':
					list( $ids ) = self::split_keys( self::dismissed(), 'unpublished', array_unique( wp_list_pluck( self::unpublished_rows( self::DISMISS_MAX ), 'ID' ) ) ); /* never what the store owner dismissed */
					$done        = 0;
					foreach ( $ids as $id ) {
						$done += is_wp_error( self::publish_item_page( (int) $id ) ) ? 0 : 1;
					}
					/* translators: %s: number of pages */
					$message = sprintf( _n( '%s page published.', '%s pages published.', $done, 'wp-easycart' ), number_format_i18n( $done ) );
					break;

				case 'unique_name':
				case 'clean_name':
					$done = self::rename_item_page( $post_id, 'clean_name' === $code );
					if ( is_wp_error( $done ) ) {
						return $done;
					}
					$owner = self::owner( $post_id );
					if ( 'unique_name' === $code ) {
						/* translators: 1: the item, 2: its new address */
						$message = $owner ? sprintf( __( '%1$s has an address of its own now: %2$s. Shoppers can open its page.', 'wp-easycart' ), ucfirst( self::item_words( $owner ) ), $done ) : sprintf( /* translators: %s: the new address */ __( 'The page has an address of its own now: %s.', 'wp-easycart' ), $done );
					} else {
						/* translators: 1: the item, 2: its new address */
						$message = $owner ? sprintf( __( '%1$s is at %2$s now.', 'wp-easycart' ), ucfirst( self::item_words( $owner ) ), $done ) : sprintf( /* translators: %s: the new address */ __( 'The page is at %s now.', 'wp-easycart' ), $done );
					}
					break;

				case 'unique_names':
					$done          = 0;
					list( $names ) = self::split_keys( self::dismissed(), 'duplicates', self::shared_names( self::DISMISS_MAX ) );
					foreach ( $names as $name ) {
						$group = self::name_group( $name );
						if ( ! $group ) {
							continue;
						}
						foreach ( $group['moved'] as $row ) {
							$done += is_wp_error( self::rename_item_page( (int) $row->ID, false ) ) ? 0 : 1;
						}
					}
					/* translators: %s: number of items */
					$message = sprintf( _n( '%s item has an address of its own now, so shoppers can open its page.', '%s items have an address of their own now, so shoppers can open their pages.', $done, 'wp-easycart' ), number_format_i18n( $done ) );
					break;

				case 'clean_names':
					$done        = 0;
					list( $ids ) = self::split_keys( self::dismissed(), 'odd', wp_list_pluck( self::odd_names( self::DISMISS_MAX ), 'ID' ) );
					foreach ( $ids as $id ) {
						$done += is_wp_error( self::rename_item_page( (int) $id, true ) ) ? 0 : 1;
					}
					/* translators: %s: number of addresses */
					$message = sprintf( _n( '%s address cleaned; the old one keeps working.', '%s addresses cleaned; the old ones keep working.', $done, 'wp-easycart' ), number_format_i18n( $done ) );
					break;

				case 'product_page':
					if ( ! class_exists( 'wp_easycart_admin_store_status' ) || ! method_exists( 'wp_easycart_admin_store_status', 'instance' ) || ! method_exists( wp_easycart_admin_store_status::instance(), 'repair_product_page' ) ) {
						return new WP_Error( 'repair', __( 'Run “Link every product to its own page” on Store links instead.', 'wp-easycart' ) );
					}
					$done = wp_easycart_admin_store_status::instance()->repair_product_page( $product );
					if ( ! $done ) {
						return new WP_Error( 'repair', __( 'That product no longer exists.', 'wp-easycart' ) );
					}
					$message = __( 'The product is linked to its own page.', 'wp-easycart' );
					break;

				case 'redirect':
					$done = self::send_to( $path, $post_id );
					if ( is_wp_error( $done ) ) {
						return $done;
					}
					$owner = self::store_page_id() === $post_id ? null : self::owner( $post_id );
					/* translators: 1: the old address, 2: the item it goes to, 3: the item's address */
					$message = sprintf( __( '%1$s goes to %2$s, at %3$s, from now on.', 'wp-easycart' ), self::shown_path( $path ), $owner ? self::item_words( $owner ) : __( 'your store page', 'wp-easycart' ), $done );
					break;

				case 'purge_cache':
					$done = self::purge_cache();
					if ( ! $done ) {
						return new WP_Error( 'cache', __( 'No page cache plugin Store links knows is active. Clear the cache in your host’s panel or Cloudflare.', 'wp-easycart' ) );
					}
					/* translators: %s: cache plugin names */
					$message = sprintf( __( 'Page cache cleared: %s.', 'wp-easycart' ), implode( ', ', $done ) );
					break;

				default:
					return new WP_Error( 'code', __( 'Unknown fix.', 'wp-easycart' ) );
			}
			self::forget();
			if ( class_exists( 'ec_db' ) && method_exists( 'ec_db', 'product_cache_changed' ) ) {
				ec_db::product_cache_changed();
			}
			/**
			 * A Store links fix ran ( the products list's counts, the menu badge ).
			 *
			 * @since 6.0.8
			 * @param string $code    The fix.
			 * @param array  $args    Its arguments.
			 * @param string $message What it did.
			 */
			do_action( 'wp_easycart_store_links_fixed', $code, $args, $message );
			if ( 'redirect' !== $code ) { /* send_to() wrote its own entry */
				self::log(
					'fix',
					array(
						'code' => $code,
						'text' => $message,
					)
				);
			}
			return array( 'message' => $message );
		}

		/** A product's page follows its switch ( publish while on, private while off ), as the product editor does. */
		private static function sync_product_page( $product_id ) {
			if ( function_exists( 'wp_easycart_admin' ) && method_exists( wp_easycart_admin(), 'wp_easycart_sync_product_post_status' ) ) {
				wp_easycart_admin()->wp_easycart_sync_product_post_status( $product_id );
				return;
			}
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT post_id FROM ec_product WHERE product_id = %d', (int) $product_id ) );
			if ( $row && function_exists( 'wp_easycart_post_sync' ) ) {
				wp_easycart_post_sync()->set_status( 'product', (int) $product_id, (int) $row->post_id, 'publish' );
			}
		}

		/**
		 * Publish a store item page ( out of the Trash too ) when its product, category or brand is switched on.
		 *
		 * @param int $post_id Store item page.
		 * @return true|WP_Error
		 */
		private static function publish_item_page( $post_id ) {
			$post = get_post( (int) $post_id );
			if ( ! $post || 'ec_store' !== $post->post_type ) {
				return new WP_Error( 'post', __( 'That page no longer exists.', 'wp-easycart' ) );
			}
			$owner = self::owner( $post->ID );
			if ( ! $owner || ! $owner['exists'] ) {
				return new WP_Error( 'owner', __( 'That page doesn’t belong to a product, category or brand any more.', 'wp-easycart' ) );
			}
			if ( ! $owner['active'] ) {
				return new WP_Error( 'off', __( 'Switch it on first: a switched-off item’s page stays private.', 'wp-easycart' ) );
			}
			if ( 'trash' === $post->post_status ) {
				wp_untrash_post( $post->ID );
			}
			if ( function_exists( 'wp_easycart_post_sync' ) && in_array( $owner['type'], array( 'product', 'category', 'manufacturer' ), true ) && $owner['id'] ) {
				if ( wp_easycart_post_sync()->set_status( $owner['type'], (int) $owner['id'], (int) $post->ID, 'publish' ) ) {
					return true;
				}
			}
			$result = wp_update_post(
				array(
					'ID'          => (int) $post->ID,
					'post_status' => 'publish',
				),
				true
			);
			return is_wp_error( $result ) ? $result : true;
		}

		/**
		 * Give a store item page a new, unique address ( C8 ) or its cleaned one ( C9 ). The old address is kept as _wp_old_slug
		 * where shoppers could open it.
		 *
		 * @param int  $post_id Store item page.
		 * @param bool $clean   Clean the address ( else make it unique ).
		 * @return string|WP_Error The new address.
		 */
		private static function rename_item_page( $post_id, $clean ) {
			global $wpdb;
			$post = get_post( (int) $post_id );
			if ( ! $post || 'ec_store' !== $post->post_type ) {
				return new WP_Error( 'post', __( 'That page no longer exists.', 'wp-easycart' ) );
			}
			if ( $clean ) {
				$want = sanitize_title( rawurldecode( $post->post_name ) );
				if ( '' === $want ) {
					$want = sanitize_title( $post->post_title );
				}
				$new = wp_unique_post_slug( $want, $post->ID, $post->post_status, 'ec_store', 0 );
				if ( $new === $post->post_name ) {
					$new = wp_unique_post_slug( $want . '-2', $post->ID, $post->post_status, 'ec_store', 0 );
				}
			} else {
				$new = self::new_name_for( $post->ID ); /* the address its fix button names */
			}
			$wpdb->update( $wpdb->posts, array( 'post_name' => $new ), array( 'ID' => (int) $post->ID ) );
			clean_post_cache( $post->ID );
			$link = get_permalink( $post->ID ); /* the guid follows, as the product editor writes it: the editor reads the page address from post_name since 6.0.8, older code from the guid */
			if ( is_string( $link ) && '' !== $link && false === strpos( $link, '?' ) ) {
				$wpdb->update( $wpdb->posts, array( 'guid' => $link ), array( 'ID' => (int) $post->ID ) );
				clean_post_cache( $post->ID );
			}
			if ( $clean ) {
				self::remember_old_slug( $post->ID, $post->post_name, $new, $post->post_status );
			}
			if ( class_exists( 'wp_easycart_cache' ) && method_exists( 'wp_easycart_cache', 'categories_changed' ) ) {
				wp_easycart_cache::categories_changed();
			}
			return self::shown_path( self::path_of( get_permalink( $post->ID ) ) );
		}

		/**
		 * admin-post wp_easycart_store_links_fix: a fix from the storefront card ( GET with a nonce ), then back to the address.
		 */
		public static function fix_link() {
			$code = isset( $_GET['code'] ) ? sanitize_key( wp_unslash( $_GET['code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below with wp_verify_nonce().
			if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::NONCE ) ) {
				wp_die( esc_html__( 'That link has expired. Go back and try again.', 'wp-easycart' ), 403 );
			}
			$args = array(
				'product' => isset( $_GET['product'] ) ? (int) $_GET['product'] : 0,
				'post'    => isset( $_GET['post'] ) ? (int) $_GET['post'] : 0,
				'path'    => isset( $_GET['path'] ) ? sanitize_text_field( wp_unslash( $_GET['path'] ) ) : '', /* PHP has decoded it ( url_args() encoded it ) */
			);
			$back = isset( $_GET['back'] ) ? esc_url_raw( wp_unslash( $_GET['back'] ) ) : home_url( '/' );
			$done = self::run_fix( $code, $args );
			wp_safe_redirect( add_query_arg( 'wpec_link_fixed', is_wp_error( $done ) ? 'no' : 'yes', wp_validate_redirect( $back, home_url( '/' ) ) ) );
			exit;
		}

		/** The storefront card's link for a fix. */
		public static function fix_url( $fix, $back ) {
			return add_query_arg(
				array_merge(
					array(
						'action'   => 'wp_easycart_store_links_fix',
						'code'     => $fix['code'],
						'_wpnonce' => wp_create_nonce( self::NONCE ),
						'back'     => rawurlencode( $back ),
					),
					self::url_args( (array) $fix['args'] )
				),
				admin_url( 'admin-post.php' )
			);
		}

		/*
		---------------------------------------------------------------------------------------------------------------
		 * Not found ( PR 2 ): the store addresses shoppers hit Page not found on, and where they go instead
		 * ------------------------------------------------------------------------------------------------------------- */

		/**
		 * A store address: under the store page's address now or an earlier one, or under an importer's old bases ( product/ … ).
		 * Not the base itself, and not a file ( an address ending in .png, .php … ).
		 *
		 * @param string $path Path below the site's home.
		 * @return bool
		 */
		public static function is_store_path( $path ) {
			$path = trim( strtolower( rawurldecode( (string) $path ) ), '/' );
			if ( '' === $path || preg_match( '/\.[a-z0-9]{2,5}$/', $path ) ) {
				return false;
			}
			$bases = array_merge( array( self::base() ), array_map( 'strval', array_keys( self::old_bases() ) ) );
			if ( class_exists( 'wp_easycart_import' ) && method_exists( 'wp_easycart_import', 'redirect_bases' ) ) {
				$bases = array_merge( $bases, (array) wp_easycart_import::redirect_bases() );
			}
			foreach ( $bases as $base ) {
				$base = trim( strtolower( (string) $base ), '/' );
				if ( '' !== $base && $path !== $base && 0 === strpos( $path . '/', $base . '/' ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Action template_redirect ( 99, after every redirect had its turn ): a shopper's Page not found on a store address goes in
		 * the Not found list ( D3: store addresses only; no IP address, cookie or other site's address is kept ).
		 */
		public static function note_not_found() {
			if ( ! is_404() || is_admin() || ! self::pretty() || self::staff() ) {
				return;
			}
			$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
			$agent  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
			if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) || 0 === strpos( $agent, 'WP EasyCart store link check' ) ) {
				return;
			}
			$path = self::request_path();
			if ( ! self::is_store_path( $path ) ) {
				return;
			}
			$from = self::came_from( $agent, $path );
			self::record_not_found( $path, $from[0], $from[1] );
		}

		/**
		 * Where the shopper came from, in one word: google, search ( another search engine ), site ( another site, never kept ),
		 * own ( a page of this site, kept: it holds the old link ) or direct.
		 *
		 * @param string $agent User agent.
		 * @param string $path  The address that said Page not found.
		 * @return array kind, own page path.
		 */
		public static function came_from( $agent, $path ) {
			$ref  = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
			$host = strtolower( (string) wp_parse_url( $ref, PHP_URL_HOST ) );
			$home = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
			if ( '' !== $host && preg_replace( '/^www\./', '', $host ) === preg_replace( '/^www\./', '', $home ) ) {
				$own = rawurldecode( self::path_of( $ref ) );
				return ( trim( $own, '/' ) === trim( (string) $path, '/' ) ) ? array( 'direct', '' ) : array( 'own', $own );
			}
			if ( preg_match( '/(^|\.)google\./', $host ) || false !== stripos( $agent, 'Googlebot' ) ) {
				return array( 'google', '' );
			}
			if ( preg_match( '/(^|\.)(bing|duckduckgo|yahoo|yandex|baidu|ecosia|startpage)\./', $host ) || preg_match( '/bingbot|duckduckbot|yandexbot|baiduspider/i', $agent ) ) {
				return array( 'search', '' );
			}
			return array( '' !== $host ? 'site' : 'direct', '' );
		}

		/**
		 * Count one Page not found ( NOT_FOUND_MAX addresses, NOT_FOUND_DAYS days ).
		 *
		 * @param string $path Path below the site's home ( decoded ).
		 * @param string $from came_from() kind.
		 * @param string $own  The own page it came from.
		 */
		public static function record_not_found( $path, $from, $own = '' ) {
			$path = trim( (string) $path, '/' );
			if ( '' === $path ) {
				return;
			}
			$list = get_option( self::NOT_FOUND );
			$list = is_array( $list ) ? $list : array();
			$now  = time();
			if ( ! isset( $list[ $path ] ) || ! is_array( $list[ $path ] ) ) {
				$list[ $path ] = array(
					'h' => 0,
					'f' => $now,
					'l' => $now,
					's' => array(),
					'o' => array(),
				);
			}
			$entry      = $list[ $path ];
			$entry['h'] = (int) $entry['h'] + 1;
			$entry['l'] = $now;
			$entry['s'] = isset( $entry['s'] ) && is_array( $entry['s'] ) ? $entry['s'] : array();
			$entry['o'] = isset( $entry['o'] ) && is_array( $entry['o'] ) ? $entry['o'] : array();
			$from       = sanitize_key( $from );

			$entry['s'][ $from ] = ( isset( $entry['s'][ $from ] ) ? (int) $entry['s'][ $from ] : 0 ) + 1;
			if ( 'own' === $from && ! in_array( (string) $own, $entry['o'], true ) ) {
				array_unshift( $entry['o'], (string) $own );
				$entry['o'] = array_slice( $entry['o'], 0, 3 );
			}
			$list[ $path ] = $entry;
			$cut           = $now - self::NOT_FOUND_DAYS * DAY_IN_SECONDS;
			foreach ( $list as $key => $row ) {
				if ( ! is_array( $row ) || (int) $row['l'] < $cut ) {
					unset( $list[ $key ] );
				}
			}
			if ( count( $list ) > self::NOT_FOUND_MAX ) {
				uasort(
					$list,
					function ( $a, $b ) {
						return (int) $b['l'] - (int) $a['l'];
					}
				);
				$list = array_slice( $list, 0, self::NOT_FOUND_MAX, true );
			}
			update_option( self::NOT_FOUND, $list, false );
		}

		/** Take an address off the Not found list ( sent on, or left as it is ). */
		public static function forget_not_found( $path ) {
			$list = get_option( self::NOT_FOUND );
			$path = trim( (string) $path, '/' );
			if ( is_array( $list ) && isset( $list[ $path ] ) ) {
				unset( $list[ $path ] );
				update_option( self::NOT_FOUND, $list, false );
			}
			delete_transient( 'wpec_store_links_summary_7' );
			delete_option( self::SUMMARY );
		}

		/**
		 * The Not found list, most hits first: what still says Page not found ( an address that works again, or that a redirect
		 * already sends on, is left out ).
		 *
		 * @param int $days  Last hit within this many days.
		 * @param int $limit Addresses.
		 * @return array Each path, hits, first, last, from ( the word most of its visitors came from ), own ( pages holding the
		 *               old link ), match ( best_match() ).
		 */
		public static function not_found( $days = 60, $limit = 50 ) {
			$list = get_option( self::NOT_FOUND );
			$out  = array();
			$cut  = time() - (int) $days * DAY_IN_SECONDS;
			$redirects = class_exists( 'ec_url_redirects' ) ? ec_url_redirects::all() : array();
			if ( ! is_array( $list ) ) {
				return $out;
			}
			uasort(
				$list,
				function ( $a, $b ) {
					return ( (int) $b['h'] - (int) $a['h'] ) ?: ( (int) $b['l'] - (int) $a['l'] );
				}
			);
			foreach ( $list as $path => $row ) {
				if ( count( $out ) >= $limit ) {
					break;
				}
				$path = (string) $path;
				if ( ! is_array( $row ) || (int) $row['l'] < $cut || ( $redirects && isset( $redirects[ ec_url_redirects::key( '/' . self::encode_path( $path ) ) ] ) ) || self::works( $path ) ) {
					continue;
				}
				$from = 'direct';
				$most = -1;
				foreach ( (array) $row['s'] as $kind => $hits ) {
					if ( (int) $hits > $most ) {
						$from = (string) $kind;
						$most = (int) $hits;
					}
				}
				$out[] = array(
					'path'  => $path,
					'hits'  => (int) $row['h'],
					'first' => (int) $row['f'],
					'last'  => (int) $row['l'],
					'from'  => $from,
					'own'   => isset( $row['o'] ) ? array_values( (array) $row['o'] ) : array(),
					'match' => self::best_match( $path ),
				);
			}
			return $out;
		}

		/** Store addresses that said Page not found in the last $days days ( for the status line and the notice ). */
		public static function not_found_count( $days = 7 ) {
			$list  = get_option( self::NOT_FOUND );
			$cut   = time() - (int) $days * DAY_IN_SECONDS;
			$count = 0;
			foreach ( is_array( $list ) ? $list : array() as $path => $row ) {
				$count += ( is_array( $row ) && (int) $row['l'] >= $cut ) ? 1 : 0;
			}
			return $count;
		}

		/** An address that opens again ( its item is back, or an earlier address sends it on ). */
		private static function works( $path ) {
			$path = trim( strtolower( (string) $path ), '/' );
			if ( '' !== self::old_base_target( $path ) ) {
				return true;
			}
			$base = self::base();
			if ( '' !== $base && 0 === strpos( $path . '/', $base . '/' ) ) {
				$parts = explode( '/', substr( $path, strlen( $base ) + 1 ) );
				return 1 === count( $parts ) && self::public_item( $parts[0] ) > 0;
			}
			return false;
		}

		/** A path with each part encoded as browsers send it ( the redirect registry compares raw addresses ). */
		public static function encode_path( $path ) {
			return implode( '/', array_map( 'rawurlencode', explode( '/', trim( (string) $path, '/' ) ) ) ) . '/';
		}

		/**
		 * The store item an address most likely meant: the item that had the name before, else the closest name ( matches() ).
		 *
		 * @param string $path Path below the site's home.
		 * @return array|null post, path, owner, words, why ( old | close ).
		 */
		public static function best_match( $path ) {
			$parts = explode( '/', trim( strtolower( (string) $path ), '/' ) );
			$name  = (string) end( $parts );
			if ( '' === $name ) {
				return null;
			}
			$id  = self::public_item( $name );
			$why = 'old';
			if ( ! $id ) {
				$found = self::matches( $name, 1 );
				$id    = $found ? (int) $found[0]['id'] : 0;
				$why   = 'close';
			}
			if ( ! $id ) {
				return null;
			}
			$owner = self::owner( $id );
			return array(
				'post'  => $id,
				'path'  => self::shown_path( self::path_of( get_permalink( $id ) ) ),
				'owner' => $owner,
				'words' => $owner ? self::item_words( $owner ) : '“' . self::text( get_the_title( $id ) ) . '”',
				'why'   => $why,
			);
		}

		/**
		 * Store items to send an address to, by name or SKU ( Choose… ).
		 *
		 * @param string $q     Typed.
		 * @param int    $limit Items.
		 * @return array Each post, words, path.
		 */
		public static function find_items( $q, $limit = 8 ) {
			global $wpdb;
			$q = trim( (string) $q );
			if ( strlen( $q ) < 2 ) {
				return array();
			}
			$like = '%' . $wpdb->esc_like( $q ) . '%';
			$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'ec_store' AND post_status = 'publish' AND ( post_title LIKE %s OR post_name LIKE %s ) ORDER BY post_title ASC LIMIT %d", $like, $like, (int) $limit ) );
			$sku  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT post_id FROM ec_product WHERE model_number = %s AND post_id > 0 LIMIT 1', $q ) );
			if ( $sku && 'publish' === get_post_status( $sku ) ) {
				array_unshift( $ids, $sku );
			}
			$out = array();
			foreach ( array_unique( array_map( 'intval', (array) $ids ) ) as $id ) {
				$owner = self::owner( $id );
				$out[] = array(
					'post'  => $id,
					'words' => $owner ? self::item_words( $owner ) : '“' . self::text( get_the_title( $id ) ) . '”',
					'path'  => self::shown_path( self::path_of( get_permalink( $id ) ) ),
				);
			}
			if ( self::store_page_live() && false !== stripos( (string) get_the_title( self::store_page_id() ), $q ) ) {
				$out[] = array(
					'post'  => self::store_page_id(),
					'words' => __( 'your store page', 'wp-easycart' ),
					'path'  => self::shown_path( self::base() ),
				);
			}
			return array_slice( $out, 0, $limit );
		}

		/**
		 * Send an address that says Page not found to a store item ( or the store page ): a 301 that follows the item when its
		 * address changes ( ec_url_redirects, item 'product:12' … ).
		 *
		 * @param string $path    Path below the site's home ( decoded ).
		 * @param int    $post_id The item's store page, or the store page.
		 * @param string $note    Where the redirect came from.
		 * @return string|WP_Error Where it goes.
		 */
		public static function send_to( $path, $post_id, $note = 'store-links' ) {
			$path    = trim( (string) $path, '/' );
			$post_id = (int) $post_id;
			if ( ! class_exists( 'ec_url_redirects' ) || ! self::pretty() ) {
				return new WP_Error( 'redirects', __( 'Addresses can be sent on only with pretty permalinks.', 'wp-easycart' ) );
			}
			if ( ! self::is_store_path( $path ) ) {
				return new WP_Error( 'path', __( 'Store links sends on store addresses only.', 'wp-easycart' ) );
			}
			$post = get_post( $post_id );
			if ( ! $post || 'publish' !== $post->post_status || ( 'ec_store' !== $post->post_type && self::store_page_id() !== $post_id ) ) {
				return new WP_Error( 'item', __( 'That item isn’t on your store any more. Choose another.', 'wp-easycart' ) );
			}
			$owner = 'ec_store' === $post->post_type ? self::owner( $post_id ) : null;
			$item  = ( $owner && $owner['exists'] && $owner['own'] && in_array( $owner['type'], array( 'product', 'category', 'manufacturer' ), true ) ) ? $owner['type'] . ':' . (int) $owner['id'] : 'post:' . $post_id;
			if ( trim( strtolower( self::path_of( get_permalink( $post_id ) ) ), '/' ) === strtolower( $path ) ) {
				return new WP_Error( 'same', __( 'That is this address itself.', 'wp-easycart' ) );
			}
			if ( ! ec_url_redirects::add_item( '/' . self::encode_path( $path ), $item, $note ) ) {
				return new WP_Error( 'add', __( 'That address can’t be sent there.', 'wp-easycart' ) );
			}
			self::forget_not_found( $path );
			self::log(
				'redirect',
				array(
					'path' => $path,
					'item' => $item,
				)
			);
			return self::shown_path( self::path_of( get_permalink( $post_id ) ) );
		}

		/**
		 * Filter wp_easycart_url_redirect_target: a redirect saved for an item goes to the item's address now ( '' while the item is
		 * switched off or gone, so the old address says Page not found rather than send shoppers to another one ).
		 *
		 * @param string $to    The address it was saved with.
		 * @param array  $entry The redirect.
		 * @return string
		 */
		public static function redirect_target( $to, $entry ) {
			if ( empty( $entry['item'] ) || ! preg_match( '/^(product|category|manufacturer|post):(\d+)$/', (string) $entry['item'], $m ) ) {
				return $to;
			}
			$post_id = self::item_post( $m[1], (int) $m[2] );
			if ( ! $post_id || 'publish' !== get_post_status( $post_id ) ) {
				return '';
			}
			$link = get_permalink( $post_id );
			return is_string( $link ) ? $link : '';
		}

		/**
		 * An item's own page while it is switched on ( 0 when not ).
		 *
		 * @param string $type product | category | manufacturer | post.
		 * @param int    $id   Its id.
		 * @return int
		 */
		public static function item_post( $type, $id ) {
			global $wpdb;
			switch ( $type ) {
				case 'product':
					return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT post_id FROM ec_product WHERE product_id = %d AND activate_in_store = 1', (int) $id ) );
				case 'category':
					return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT post_id FROM ec_category WHERE category_id = %d AND is_active = 1', (int) $id ) );
				case 'manufacturer':
					return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT post_id FROM ec_manufacturer WHERE manufacturer_id = %d', (int) $id ) );
			}
			return (int) $id;
		}

		/** "the category “Mugs”", "your store page": a redirect's item in words. */
		public static function item_label( $item ) {
			if ( ! preg_match( '/^(product|category|manufacturer|post):(\d+)$/', (string) $item, $m ) ) {
				return '';
			}
			$id = (int) $m[2];
			if ( 'post' === $m[1] ) {
				if ( self::store_page_id() === $id ) {
					return __( 'your store page', 'wp-easycart' );
				}
				$owner = self::owner( $id );
				return $owner ? self::item_words( $owner ) : '“' . self::text( get_the_title( $id ) ) . '”';
			}
			if ( 'product' === $m[1] ) {
				$owner = self::product_owner( $id );
				return $owner ? self::item_words( $owner ) : __( 'a deleted product', 'wp-easycart' );
			}
			global $wpdb;
			$name = 'category' === $m[1] ? $wpdb->get_var( $wpdb->prepare( 'SELECT category_name FROM ec_category WHERE category_id = %d', $id ) ) : $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ec_manufacturer WHERE manufacturer_id = %d', $id ) );
			if ( null === $name ) {
				return 'category' === $m[1] ? __( 'a deleted category', 'wp-easycart' ) : __( 'a deleted brand', 'wp-easycart' );
			}
			return self::item_words(
				array(
					'type'  => $m[1],
					'id'    => $id,
					'title' => self::text( $name ),
					'sku'   => '',
				)
			);
		}

		/**
		 * The saved redirects, newest first ( every category, brand and store menu address change or delete that sent its address
		 * on, deleted products, and Send there ).
		 *
		 * @return array Each from, to ( where it goes now, '' = nowhere ), item ( in words ), note ( in words ), hits, time.
		 */
		public static function redirects() {
			$out = array();
			if ( ! class_exists( 'ec_url_redirects' ) ) {
				return $out;
			}
			foreach ( ec_url_redirects::all() as $from => $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				$to    = ec_url_redirects::target( $entry );
				$out[] = array(
					'from' => rawurldecode( (string) $from ),
					'key'  => (string) $from,
					'to'   => '' === $to ? '' : self::shown_path( rawurldecode( self::path_of( $to ) ) ),
					'item' => ! empty( $entry['item'] ) ? self::item_label( $entry['item'] ) : '',
					'note' => self::note_words( isset( $entry['note'] ) ? (string) $entry['note'] : '' ),
					'hits' => isset( $entry['hits'] ) ? (int) $entry['hits'] : 0,
					'time' => isset( $entry['time'] ) ? (int) $entry['time'] : 0,
				);
			}
			usort(
				$out,
				function ( $a, $b ) {
					return $b['time'] - $a['time'];
				}
			);
			return $out;
		}

		/** Why a redirect was saved, in words. */
		private static function note_words( $note ) {
			$kind = strtok( (string) $note, ':' );
			switch ( $kind ) {
				case 'category-slug':
					return __( 'A category got a new address', 'wp-easycart' );
				case 'category-delete':
					return __( 'A category was deleted', 'wp-easycart' );
				case 'manufacturer-slug':
					return __( 'A brand got a new address', 'wp-easycart' );
				case 'manufacturer-delete':
					return __( 'A brand was deleted', 'wp-easycart' );
				case 'menu-slug':
					return __( 'A store menu item got a new address', 'wp-easycart' );
				case 'menu-delete':
					return __( 'A store menu item was deleted', 'wp-easycart' );
				case 'product-delete':
					return __( 'A product was deleted', 'wp-easycart' );
				case 'store-links':
					return __( 'Sent from Store links', 'wp-easycart' );
			}
			return '';
		}

		/**
		 * Action wpeasycart_product_deleting: the delete question's “Send its address to” ( D5: its first category, else the store
		 * page ). Only when the person deleting chose it ( wpec_send_to on the products list's delete ); other deletes ( the API,
		 * imports ) never add a redirect.
		 *
		 * @param int $product_id The product being deleted.
		 */
		public static function product_deleting( $product_id ) {
			$send = isset( $_REQUEST['wpec_send_to'] ) ? sanitize_key( wp_unslash( $_REQUEST['wpec_send_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the delete firing this action checked its own nonce; this reads the choice its question sent along.
			if ( ! in_array( $send, array( 'category', 'store' ), true ) || ! class_exists( 'ec_url_redirects' ) || ! self::pretty() ) {
				return;
			}
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
				return;
			}
			global $wpdb;
			$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, title, model_number, post_id FROM ec_product WHERE product_id = %d', (int) $product_id ) );
			$post = $row && $row->post_id ? get_post( (int) $row->post_id ) : null;
			if ( ! $post || 'ec_store' !== $post->post_type || '' === (string) $post->post_name ) {
				return;
			}
			$path = rawurldecode( self::path_of( get_permalink( $post ) ) );
			$item = '';
			if ( 'category' === $send ) {
				$cat  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT c.category_id FROM ec_categoryitem ci INNER JOIN ec_category c ON c.category_id = ci.category_id WHERE ci.product_id = %d AND c.is_active = 1 AND c.post_id > 0 ORDER BY ci.is_smart ASC, ci.categoryitem_id ASC LIMIT 1', (int) $product_id ) );
				$item = ( $cat && self::item_post( 'category', $cat ) ) ? 'category:' . $cat : '';
			}
			if ( '' === $item && self::store_page_live() ) {
				$item = 'post:' . self::store_page_id();
			}
			if ( '' === $item || '' === trim( $path, '/' ) ) {
				return;
			}
			if ( ec_url_redirects::add_item( '/' . self::encode_path( $path ), $item, 'product-delete:' . (int) $product_id ) ) {
				self::log(
					'deleted',
					array(
						'title' => self::text( $row->title ),
						'sku'   => (string) $row->model_number,
						'path'  => $path,
						'item'  => $item,
					)
				);
			}
		}

		/** Action wpeasycart_product_restored: a product put back takes its address back from the redirect its delete added. */
		public static function product_restored( $product_id ) {
			if ( class_exists( 'ec_url_redirects' ) && method_exists( 'ec_url_redirects', 'remove_note' ) ) {
				ec_url_redirects::remove_note( 'product-delete:' . (int) $product_id );
			}
		}

		/*
		---------------------------------------------------------------------------------------------------------------
		 * Page caches ( D7 )
		 * ------------------------------------------------------------------------------------------------------------- */

		/**
		 * The page cache plugins Store links can clear.
		 *
		 * @return array key => name.
		 */
		public static function cache_plugins() {
			$out = array();
			if ( function_exists( 'rocket_clean_domain' ) ) {
				$out['wp_rocket'] = 'WP Rocket';
			}
			if ( defined( 'LSCWP_V' ) ) {
				$out['litespeed'] = 'LiteSpeed Cache';
			}
			if ( function_exists( 'w3tc_flush_all' ) ) {
				$out['w3tc'] = 'W3 Total Cache';
			}
			if ( function_exists( 'wp_cache_clear_cache' ) ) {
				$out['wp_super_cache'] = 'WP Super Cache';
			}
			if ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
				$out['wpfc'] = 'WP Fastest Cache';
			}
			if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
				$out['sg'] = 'SiteGround Optimizer';
			}
			/**
			 * Page caches Store links' Clear page cache empties ( key => name; a key it doesn't know is cleared through action
			 * wp_easycart_store_links_purge_<key> ).
			 *
			 * @since 6.0.8
			 * @param array $out key => name.
			 */
			return (array) apply_filters( 'wp_easycart_store_links_cache_plugins', $out );
		}

		/**
		 * Clear every known page cache, each through its own plugin's purge.
		 *
		 * @return array The names cleared.
		 */
		public static function purge_cache() {
			$done = array();
			foreach ( self::cache_plugins() as $key => $name ) {
				switch ( $key ) {
					case 'wp_rocket':
						if ( function_exists( 'rocket_clean_domain' ) ) {
							rocket_clean_domain();
						}
						break;
					case 'litespeed':
						do_action( 'litespeed_purge_all' );
						break;
					case 'w3tc':
						if ( function_exists( 'w3tc_flush_all' ) ) {
							w3tc_flush_all();
						}
						break;
					case 'wp_super_cache':
						if ( function_exists( 'wp_cache_clear_cache' ) ) {
							wp_cache_clear_cache();
						}
						break;
					case 'wpfc':
						$GLOBALS['wp_fastest_cache']->deleteCache( true );
						break;
					case 'sg':
						if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
							sg_cachepress_purge_cache();
						}
						break;
					default:
						do_action( 'wp_easycart_store_links_purge_' . sanitize_key( $key ) );
				}
				$done[] = (string) $name;
			}
			return $done;
		}

		/** The Clear page cache fix, when a cache plugin is there ( else null ). */
		public static function purge_fix() {
			return self::cache_plugins() ? self::fix( 'purge_cache', __( 'Clear page cache', 'wp-easycart' ) ) : null;
		}

		/*
		---------------------------------------------------------------------------------------------------------------
		 * A store item page's status ( PR 3: the editors' Page address )
		 * ------------------------------------------------------------------------------------------------------------- */

		/**
		 * Whether shoppers can open a store item page, why not, and the old addresses that come to it.
		 *
		 * @param int $post_id The item's store page.
		 * @return array|null state ok | warn | bad, chip, text, url, test ( Store links with the address ), fixes ( fix(), to run in
		 *                    place ), old ( earlier addresses that come here, shown paths ); null for a page that isn't a store item page.
		 */
		public static function page_status( $post_id ) {
			$post = get_post( (int) $post_id );
			if ( ! $post || 'ec_store' !== $post->post_type ) {
				return null;
			}
			$owner = self::owner( $post->ID );
			$url   = (string) get_permalink( $post );
			$out   = array(
				'state'  => 'ok',
				'chip'   => __( 'Opens for shoppers', 'wp-easycart' ),
				'text'   => '',
				'url'    => $url,
				'test'   => self::admin_url( $url ),
				'fixes'  => array(),
				'old'    => array(),
				'others' => array(), /* 6.0.8: who else uses the address: owner, role shown | hidden | first */
			);
			$no     = __( 'Shoppers get Page not found', 'wp-easycart' );
			$active = $owner && $owner['exists'] && $owner['active'];
			$post_a = array( 'post' => (int) $post->ID );
			if ( 'trash' === $post->post_status ) {
				$out = array_merge( $out, array( 'state' => 'bad', 'chip' => $no, 'text' => __( 'Its page is in the Trash.', 'wp-easycart' ), 'fixes' => $active ? array( self::fix( 'publish_page', __( 'Restore and publish it', 'wp-easycart' ), $post_a, true ) ) : array() ) );
			} elseif ( in_array( $post->post_status, array( 'draft', 'pending', 'future', 'auto-draft' ), true ) ) {
				$out = array_merge( $out, array( 'state' => 'bad', 'chip' => $no, 'text' => __( 'Its page isn’t published.', 'wp-easycart' ), 'fixes' => $active ? array( self::fix( 'publish_page', __( 'Publish it', 'wp-easycart' ), $post_a, true ) ) : array() ) );
			} elseif ( $owner && $owner['exists'] && ! $owner['active'] ) {
				$out = array_merge( $out, array( 'state' => 'warn', 'chip' => $no, 'text' => 'product' === $owner['type'] ? __( 'This product is switched off. You can open its page because you’re signed in.', 'wp-easycart' ) : __( 'It is switched off. You can open its page because you’re signed in.', 'wp-easycart' ), 'fixes' => 'product' === $owner['type'] && $owner['own'] ? array( self::fix( 'switch_on', __( 'Switch it on', 'wp-easycart' ), array( 'product' => (int) $owner['id'] ), true ) ) : array() ) );
			} elseif ( 'private' === $post->post_status ) {
				$out = array_merge( $out, array( 'state' => 'warn', 'chip' => $no, 'text' => __( 'Its page is private. You can open it because you’re signed in.', 'wp-easycart' ), 'fixes' => $active ? array( self::fix( 'publish_page', __( 'Publish it', 'wp-easycart' ), $post_a, true ) ) : array() ) );
			} elseif ( $owner && $owner['exists'] && ! $owner['own'] ) {
				$out = array_merge( $out, array( 'state' => 'warn', 'chip' => __( 'Check its page', 'wp-easycart' ), 'text' => __( 'It links to another page, so its links don’t come here. Test this page to fix it.', 'wp-easycart' ) ) );
			} else {
				$group = self::name_group( $post->post_name );
				$moved = $group ? array_map( 'intval', wp_list_pluck( $group['moved'], 'ID' ) ) : array();
				$clean = sanitize_title( rawurldecode( $post->post_name ) );
				if ( $group && (int) $group['keep']->ID === (int) $post->ID ) {
					$words = self::shared_words( $group, $post->ID );
					if ( 'bad' === $words['state'] ) {
						/* translators: %s: the switched-off item */
						$text = sprintf( __( '%s is switched off but uses this address too, and WordPress finds it first, so shoppers get Page not found here.', 'wp-easycart' ), ucfirst( $words['moved'][0]['words'] ) );
						$out  = array_merge(
							$out,
							array(
								'state'  => 'bad',
								'chip'   => $no,
								'text'   => $text,
								'fixes'  => $words['fixes'],
								'others' => array(
									array(
										'owner' => $words['moved'][0]['owner'],
										'words' => $words['moved'][0]['words'],
										'role'  => 'first',
										'off'   => $words['moved'][0]['off'],
									),
								),
							)
						);
					} else {
						/* translators: %s: the other item or items */
						$text = sprintf( _n( '%s uses the same address, so its page never shows. Shoppers who open this address see this page.', '%s use the same address, so their pages never show. Shoppers who open this address see this page.', count( $words['moved'] ), 'wp-easycart' ), ucfirst( wp_sprintf( '%l', wp_list_pluck( $words['moved'], 'words' ) ) ) );

						$others = array();
						foreach ( $words['moved'] as $item ) {
							$others[] = array(
								'owner' => $item['owner'],
								'words' => $item['words'],
								'role'  => 'hidden',
								'off'   => $item['off'],
							);
						}
						$out = array_merge(
							$out,
							array(
								'state'  => 'warn',
								'chip'   => __( 'Shares its address', 'wp-easycart' ),
								'text'   => $text,
								'fixes'  => $words['fixes'],
								'others' => $others,
							)
						);
					}
				} elseif ( $group && in_array( (int) $post->ID, $moved, true ) ) {
					$words = self::shared_words( $group, $post->ID );
					$mine  = array();
					foreach ( $words['moved'] as $item ) {
						if ( (int) $item['post'] === (int) $post->ID ) {
							$mine[] = $item['fix'];
						}
					}
					/* translators: %s: the item shoppers see */
					$text = sprintf( __( '%s uses the same address, and shoppers who open it see that one, never this page.', 'wp-easycart' ), ucfirst( $words['keep_words'] ) );
					$out  = array_merge(
						$out,
						array(
							'state'  => 'bad',
							'chip'   => __( 'Shoppers see another item', 'wp-easycart' ),
							'text'   => $text,
							'fixes'  => $mine,
							'others' => array(
								array(
									'owner' => $words['keep'],
									'words' => $words['keep_words'],
									'role'  => 'shown',
									'off'   => false,
								),
							),
						)
					);
				} elseif ( '' !== $clean && rawurldecode( $post->post_name ) !== rawurldecode( $clean ) ) {
					$out = array_merge( $out, array( 'state' => 'warn', 'chip' => __( 'Odd characters', 'wp-easycart' ), 'text' => __( 'The address has characters some browsers and links change, which then says Page not found.', 'wp-easycart' ), 'fixes' => array( self::fix( 'clean_name', __( 'Clean the address', 'wp-easycart' ), $post_a, true ) ) ) );
				}
			}
			$base = self::base();
			foreach ( get_post_meta( $post->ID, '_wp_old_slug' ) as $old ) {
				$out['old'][] = self::shown_path( ( '' !== $base ? $base . '/' : '' ) . rawurldecode( (string) $old ) );
			}
			if ( class_exists( 'ec_url_redirects' ) ) {
				foreach ( self::redirects_to( $post, $owner, $url ) as $from ) {
					$out['old'][] = self::shown_path( rawurldecode( (string) $from ) );
				}
			}
			$out['old'] = array_values( array_unique( $out['old'] ) );
			return $out;
		}

		/**
		 * The saved redirects that come to a store item page ( 6.0.8: a few queries whatever the number of redirects; it asked one
		 * query for each, so a store with 2,000 redirects made the editors' Page address 2,000 queries and 170 ms slower ).
		 *
		 * A redirect named for this page or its item comes here; one named for another item comes here when that item's page has
		 * this page's address ( redirect_target(): a switched-on item, a published page ), found from those pages ( items_on_pages() ); one
		 * saved with a plain address comes here when that address is this page's.
		 *
		 * @param WP_Post    $post  The store item page.
		 * @param array|null $owner owner().
		 * @param string     $url   Its address.
		 * @return array The redirects' keys ( their old addresses ), as saved.
		 */
		private static function redirects_to( $post, $owner, $url ) {
			global $wpdb;
			$all = ec_url_redirects::all();
			if ( ! $all ) {
				return array();
			}
			$items = array( 'post:' . (int) $post->ID );
			if ( $owner && $owner['exists'] && in_array( $owner['type'], array( 'product', 'category', 'manufacturer' ), true ) ) {
				$items[] = $owner['type'] . ':' . (int) $owner['id'];
			}
			$here  = trim( strtolower( self::path_of( $url ) ), '/' );
			$out   = array();
			$other = array();
			foreach ( $all as $from => $entry ) {
				$entry = (array) $entry;
				$item  = isset( $entry['item'] ) ? (string) $entry['item'] : '';
				if ( '' !== $item && in_array( $item, $items, true ) ) {
					$out[] = $from;
				} elseif ( '' !== $item && preg_match( '/^(product|category|manufacturer|post):(\d+)$/', $item, $m ) ) {
					$other[ $m[1] ][ (int) $m[2] ][] = $from;
				} else {
					$to = ec_url_redirects::target( $entry );
					if ( '' !== $to && trim( strtolower( self::path_of( $to ) ), '/' ) === $here ) {
						$out[] = $from;
					}
				}
			}
			if ( $other && '' !== (string) $post->post_name ) {
				$pages = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'ec_store' AND post_status = 'publish' AND post_name = %s", $post->post_name ) ) );
				foreach ( $pages ? $other : array() as $type => $ids ) {
					foreach ( self::items_on_pages( $type, $pages ) as $id ) {
						if ( isset( $ids[ $id ] ) ) {
							$out = array_merge( $out, $ids[ $id ] );
						}
					}
				}
			}
			return $out;
		}

		/**
		 * The switched-on items of one kind whose own page is one of these pages ( item_post() the other way round: a few pages, so
		 * one small query whatever the number of items or redirects; ec_product.post_id is indexed ).
		 *
		 * @param string $type  product | category | manufacturer | post.
		 * @param array  $pages Store item pages.
		 * @return array The items' ids.
		 */
		public static function items_on_pages( $type, $pages ) {
			global $wpdb;
			$pages = array_values( array_unique( array_filter( array_map( 'intval', (array) $pages ) ) ) );
			if ( ! $pages ) {
				return array();
			}
			if ( 'post' === $type ) {
				return $pages;
			}
			$sql = array(
				'product'      => 'SELECT product_id FROM ec_product WHERE activate_in_store = 1 AND post_id IN ( %s )',
				'category'     => 'SELECT category_id FROM ec_category WHERE is_active = 1 AND post_id IN ( %s )',
				'manufacturer' => 'SELECT manufacturer_id FROM ec_manufacturer WHERE post_id IN ( %s )',
			);
			if ( ! isset( $sql[ $type ] ) ) {
				return array();
			}
			return array_map( 'intval', (array) $wpdb->get_col( sprintf( $sql[ $type ], implode( ',', $pages ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a fixed query and (int)-cast page ids.
		}

		/**
		 * Store addresses that said Page not found in the last days, for the notice: addresses, hits, how many have a likely match,
		 * the newest hit. 6.0.8: the summary built last ( an hour at most, SUMMARY ); when it is older or missing WP-Cron builds it
		 * again ( build_summary() ), so no admin page waits for it: each address's likely match searches every store page.
		 *
		 * @param int  $days  Days.
		 * @param bool $build Build it now ( WP-Cron, WP-CLI ).
		 * @return array addresses, hits, matched, last.
		 */
		public static function not_found_summary( $days = 7, $build = false ) {
			$days = (int) $days;
			$kept = get_option( self::SUMMARY );
			$have = is_array( $kept ) && isset( $kept['at'], $kept['data'] ) && (int) ( isset( $kept['days'] ) ? $kept['days'] : 0 ) === $days && is_array( $kept['data'] );
			if ( ! $build ) {
				if ( ! $have || (int) $kept['at'] < time() - HOUR_IN_SECONDS ) {
					if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( self::SUMMARY_CRON, array( $days ) ) ) {
						wp_schedule_single_event( time(), self::SUMMARY_CRON, array( $days ) );
					}
				}
				return $have ? $kept['data'] : array(
					'addresses' => 0,
					'hits'      => 0,
					'matched'   => 0,
					'last'      => 0,
				);
			}
			$out = array(
				'addresses' => 0,
				'hits'      => 0,
				'matched'   => 0,
				'last'      => 0,
			);
			foreach ( self::not_found( $days, 20 ) as $row ) {
				$out['addresses']++;
				$out['hits']   += $row['hits'];
				$out['matched'] += $row['match'] ? 1 : 0;
				$out['last']    = max( $out['last'], $row['last'] );
			}
			update_option(
				self::SUMMARY,
				array(
					'at'   => time(),
					'days' => $days,
					'data' => $out,
				),
				false
			);
			return $out;
		}

		/**
		 * WP-Cron: build the notice's summary of the Not found list.
		 *
		 * @param int $days Days.
		 */
		public static function build_summary( $days = 7 ) {
			self::not_found_summary( (int) $days ? (int) $days : 7, true );
		}

		/** A fix's args for an address: numbers, and an address encoded. */
		private static function url_args( $args ) {
			$out = array();
			foreach ( $args as $key => $value ) {
				$out[ sanitize_key( $key ) ] = 'path' === $key ? rawurlencode( (string) $value ) : (int) $value;
			}
			return $out;
		}

		/*
		---------------------------------------------------------------------------------------------------------------
		 * The log
		 * ------------------------------------------------------------------------------------------------------------- */

		/**
		 * Note what happened ( newest first ).
		 *
		 * @param string $kind base | refresh | refresh_failed | child_page | old_slug | fix | redirect | deleted.
		 * @param array  $args What it needs to be said.
		 */
		public static function log( $kind, $args = array() ) {
			$log = get_option( self::LOG );
			$log = is_array( $log ) ? $log : array();
			array_unshift(
				$log,
				array(
					't' => time(),
					'k' => (string) $kind,
					'a' => (array) $args,
					'u' => function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0,
				)
			);
			update_option( self::LOG, array_slice( $log, 0, self::LOG_MAX ), false );
		}

		/**
		 * The log in words.
		 *
		 * @param int $days Newer than this many days.
		 * @return array Each t ( time ), text, auto ( WP EasyCart did it on its own ), who.
		 */
		public static function log_entries( $days = 30 ) {
			$log  = get_option( self::LOG );
			$out  = array();
			$from = time() - $days * DAY_IN_SECONDS;
			foreach ( is_array( $log ) ? $log : array() as $entry ) {
				if ( ! is_array( $entry ) || empty( $entry['t'] ) || (int) $entry['t'] < $from ) {
					continue;
				}
				$a    = isset( $entry['a'] ) && is_array( $entry['a'] ) ? $entry['a'] : array();
				$text = '';
				switch ( isset( $entry['k'] ) ? $entry['k'] : '' ) {
					case 'base':
						/* translators: 1: old store address, 2: new one */
						$text = sprintf( __( 'Your store page moved from %1$s to %2$s. Old addresses under %1$s go to their pages now.', 'wp-easycart' ), self::shown_path( isset( $a['from'] ) ? $a['from'] : '' ), self::shown_path( isset( $a['to'] ) ? $a['to'] : '' ) );
						break;
					case 'refresh':
						$text = __( 'Permalinks refreshed: WordPress’s saved rules were missing your store’s address.', 'wp-easycart' );
						break;
					case 'refresh_failed':
						$text = __( 'Permalinks refreshed, but WordPress didn’t keep your store’s rule. Another plugin may be removing it.', 'wp-easycart' );
						break;
					case 'child_page':
						/* translators: %s: page address */
						$text = sprintf( __( 'Your page at %s sits under your store page; it is shown now instead of Page not found.', 'wp-easycart' ), self::shown_path( isset( $a['path'] ) ? $a['path'] : '' ) );
						break;
					case 'old_slug':
						$owner = isset( $a['id'] ) ? self::owner( (int) $a['id'] ) : null;
						/* translators: 1: the item, 2: old name, 3: new name */
						$text = sprintf( __( '%1$s moved from “%2$s” to “%3$s”; the old address goes to the new one.', 'wp-easycart' ), $owner ? ucfirst( self::item_words( $owner ) ) : __( 'A store item', 'wp-easycart' ), isset( $a['from'] ) ? rawurldecode( $a['from'] ) : '', isset( $a['to'] ) ? rawurldecode( $a['to'] ) : '' );
						break;
					case 'fix':
						$text = isset( $a['text'] ) ? (string) $a['text'] : '';
						break;
					case 'redirect':
						/* translators: 1: an address that said Page not found, 2: the item it goes to */
						$text = sprintf( __( '%1$s goes to %2$s now.', 'wp-easycart' ), self::shown_path( isset( $a['path'] ) ? $a['path'] : '' ), self::item_label( isset( $a['item'] ) ? $a['item'] : '' ) );
						break;
					case 'deleted':
						$what = self::item_words(
							array(
								'type'  => 'product',
								'id'    => 0,
								'title' => isset( $a['title'] ) ? (string) $a['title'] : '',
								'sku'   => isset( $a['sku'] ) ? (string) $a['sku'] : '',
							)
						);
						/* translators: 1: the product, 2: its address, 3: where the address goes */
						$text = sprintf( __( '%1$s was deleted; its address %2$s goes to %3$s.', 'wp-easycart' ), ucfirst( $what ), self::shown_path( isset( $a['path'] ) ? $a['path'] : '' ), self::item_label( isset( $a['item'] ) ? $a['item'] : '' ) );
						break;
				}
				if ( '' === $text ) {
					continue;
				}
				$user  = ! empty( $entry['u'] ) ? get_userdata( (int) $entry['u'] ) : null;
				$out[] = array(
					't'    => (int) $entry['t'],
					'kind' => (string) $entry['k'],
					'text' => $text,
					'auto' => ! in_array( $entry['k'], array( 'fix', 'redirect', 'deleted' ), true ),
					'who'  => $user ? $user->display_name : '',
				);
			}
			return $out;
		}

		/*
		---------------------------------------------------------------------------------------------------------------
		 * The storefront card
		 * ------------------------------------------------------------------------------------------------------------- */

		/** Who sees the storefront card. */
		public static function staff() {
			return is_user_logged_in() && ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_manager' ) );
		}

		/** The admin's Store links page, with an address to test. */
		public static function admin_url( $test = '' ) {
			$url = admin_url( 'admin.php?page=wp-easycart-status&subpage=store-links' );
			return '' !== $test ? add_query_arg( 'test', rawurlencode( $test ), $url ) : $url;
		}

		/**
		 * Action wp_footer: for store managers, on a store address that says Page not found ( or a switched-off product's own page,
		 * which only they can see ), why and the one fix. Replaces the red bar that refreshed the permalinks on every 404.
		 */
		public static function staff_card() {
			if ( is_admin() || ! self::staff() || ( function_exists( 'wp_easycart_elementor_is_editor' ) && wp_easycart_elementor_is_editor() ) ) {
				return;
			}
			global $wp;
			$here = remove_query_arg( array( 'wpec_link_fixed' ), self::current_url() );
			$path = self::request_path();
			$base = self::base();
			$show = false;
			if ( is_404() ) {
				$under = '' !== $base && ( $path === $base || 0 === strpos( $path . '/', $base . '/' ) );
				foreach ( array_keys( self::old_bases() ) as $old ) {
					$under = $under || 0 === strpos( $path . '/', $old . '/' );
				}
				$show = $under || isset( $_GET['ec_store'] ) || isset( $_GET['model_number'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
			} elseif ( is_singular() && isset( $wp->query_vars['ec_store'] ) ) {
				/* ec_force_page_type() draws store items as pages, so the request's own query vars say it is one. */
				$post = get_queried_object();
				$show = $post && isset( $post->post_status ) && 'private' === $post->post_status;
			}
			if ( ! $show ) {
				return;
			}
			$trace = self::trace( $here );
			$bad   = null;
			foreach ( $trace['steps'] as $step ) {
				if ( in_array( $step['state'], array( 'bad', 'warn' ), true ) ) {
					$bad = $step;
					break;
				}
			}
			$fixed = isset( $_GET['wpec_link_fixed'] ) ? sanitize_key( wp_unslash( $_GET['wpec_link_fixed'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the result of a fix, read only.
			$title = is_404() ? __( 'This store link doesn’t work', 'wp-easycart' ) : __( 'Shoppers get Page not found here', 'wp-easycart' );
			$text  = $bad ? $bad['text'] : $trace['verdict']['text'];
			?>
			<div class="wpec-link-card" id="wpec_link_card" role="region" aria-label="<?php esc_attr_e( 'Store link help for store managers', 'wp-easycart' ); ?>">
				<button type="button" class="wpec-link-card-x" onclick="this.parentNode.hidden=true;" aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>">&times;</button>
				<div class="wpec-link-card-who"><?php esc_html_e( 'Only store managers see this', 'wp-easycart' ); ?></div>
				<?php if ( 'yes' === $fixed ) { ?>
				<p class="wpec-link-card-done"><?php esc_html_e( 'Done. If shoppers still get Page not found, clear your page cache.', 'wp-easycart' ); ?></p>
				<?php } elseif ( 'no' === $fixed ) { ?>
				<p class="wpec-link-card-done"><?php esc_html_e( 'That didn’t work. Store links shows why.', 'wp-easycart' ); ?></p>
				<?php } ?>
				<b><?php echo esc_html( $title ); ?></b>
				<p><?php echo esc_html( $text ); ?></p>
				<div class="wpec-link-card-actions">
					<?php
					if ( $bad ) {
						foreach ( (array) $bad['fixes'] as $i => $fix ) {
							if ( '' !== $fix['code'] && self::can_fix( $fix['code'] ) ) {
								echo '<a class="wpec-link-card-btn' . ( 0 === $i ? ' is-primary' : '' ) . '" href="' . esc_url( self::fix_url( $fix, $here ) ) . '">' . esc_html( $fix['label'] ) . '</a>';
							} elseif ( ! empty( $fix['url'] ) && empty( $fix['job'] ) ) {
								echo '<a class="wpec-link-card-btn" href="' . esc_url( $fix['url'] ) . '">' . esc_html( $fix['label'] ) . '</a>';
							}
						}
					}
					?>
					<a class="wpec-link-card-btn" href="<?php echo esc_url( self::admin_url( $here ) ); ?>"><?php esc_html_e( 'Open Store links', 'wp-easycart' ); ?></a>
				</div>
			</div>
			<style>
			.wpec-link-card{position:fixed;right:16px;bottom:16px;z-index:999998;max-width:420px;width:calc(100% - 32px);box-sizing:border-box;background:#fff;color:#1e293b;border:1px solid #c7d2fe;border-left:4px solid #4338ca;border-radius:10px;padding:14px 40px 14px 16px;font:14px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;box-shadow:0 10px 30px rgba(15,23,42,.18);text-align:left}
			.wpec-link-card[hidden]{display:none}
			.wpec-link-card b{display:block;font-size:15px;margin:2px 0 4px;color:#0f172a}
			.wpec-link-card p{margin:0 0 10px;color:#334155}
			.wpec-link-card-who{font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#4338ca}
			.wpec-link-card-done{background:#ecfdf5;color:#065f46!important;border-radius:6px;padding:6px 8px;margin:6px 0!important}
			.wpec-link-card-actions{display:flex;flex-wrap:wrap;gap:8px}
			.wpec-link-card .wpec-link-card-btn{display:inline-block;padding:6px 12px;border:1px solid #cbd5e1;border-radius:6px;background:#fff;color:#1e293b;text-decoration:none;font-weight:600;font-size:13px;line-height:1.4}
			.wpec-link-card .wpec-link-card-btn.is-primary{background:#4338ca;border-color:#4338ca;color:#fff}
			.wpec-link-card .wpec-link-card-btn:hover,.wpec-link-card .wpec-link-card-btn:focus-visible{filter:brightness(.95);outline:2px solid #4338ca;outline-offset:1px}
			.wpec-link-card-x{position:absolute;top:6px;right:8px;border:0;background:none;font-size:20px;line-height:1;color:#64748b;cursor:pointer;padding:4px}
			</style>
			<?php
		}
	}

	wp_easycart_store_links::init();

endif;
