<?php
/**
 * WP EasyCart Admin — V2 settings page renderer + AJAX.
 *
 * Renders any page declared in the settings registry: header with docs link
 * and the settings search, sticky section list, one card per section, rows per
 * field, advanced fold, PRO-locked rows, and a sticky save bar for typed
 * fields. Toggles / selects save on change; everything else batches.
 *
 * @since 6.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'ecv2_settings_guard' ) ) {
	/** Capability + nonce guard for every settings V2 AJAX handler. Dies on failure. */
	function ecv2_settings_guard() {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_settings' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
		}
		check_ajax_referer( wp_easycart_admin_settings_registry::NONCE, 'nonce' );
	}
}

if ( ! class_exists( 'wp_easycart_admin_settings_page_v2' ) ) :

class wp_easycart_admin_settings_page_v2 {

	/** Transient ( per user ) holding the store-page problems the merchant dismissed from the admin notice. */
	const STORE_NOTICE_TRANSIENT = 'wp_easycart_store_pages_notice_';

	/**
	 * 6.0.7: option ( the whole store ) holding the store-page problems the merchant said not to show again, as "key:id:status".
	 * A page without its shortcode said to show the store another way ( a page builder, a template file ) counts as fine
	 * everywhere; any other problem only leaves the admin notice. Choosing another page brings the check back.
	 */
	const STORE_PAGES_QUIET = 'wp_easycart_store_pages_quiet';

	/** Problems reported by the page being rendered, keyed by field key ( see page_problems() ). */
	private static $problems = array();

	/**
	 * The settings slug being viewed ( 'home', a declared page, or the owner of a
	 * legacy slug ), or '' when this request is not a V2 settings page.
	 */
	public static function current_slug() {
		/* 6.0.2: an extension's settings declaration ( 'host' => 'extensions' ) is served under EasyCart › Extensions. */
		if ( is_admin() && isset( $_GET['page'], $_GET['subpage'] ) && 'wp-easycart-extensions' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
			$ext_page = wp_easycart_admin_settings_registry::page( sanitize_key( wp_unslash( $_GET['subpage'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
			return ( $ext_page && 'extensions' === $ext_page['host'] ) ? $ext_page['slug'] : '';
		}
		if ( ! is_admin() || ! isset( $_GET['page'] ) || 'wp-easycart-settings' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
			return '';
		}
		$sub = isset( $_GET['subpage'] ) ? sanitize_key( wp_unslash( $_GET['subpage'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		$wizard_done = (bool) get_option( 'ec_option_setup_wizard_done' );
		if ( '' === $sub ) {
			return $wizard_done ? 'home' : '';
		}
		if ( 'home' === $sub ) {
			return 'home';
		}
		if ( 'initial-setup' === $sub && ! $wizard_done ) {
			return '';
		}
		if ( wp_easycart_admin_settings_registry::has( $sub ) ) {
			return $sub;
		}
		return wp_easycart_admin_settings_registry::page_for_legacy( $sub );
	}

	/**
	 * A settings subpage that is not a declared page, the home or the setup wizard.
	 *
	 * @since 6.0.0
	 */
	public static function is_classic_settings_screen() {
		if ( ! is_admin() || ! isset( $_GET['page'] ) || 'wp-easycart-settings' !== $_GET['page'] || ! isset( $_GET['subpage'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
			return false;
		}
		$sub = sanitize_key( wp_unslash( $_GET['subpage'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		if ( in_array( $sub, array( '', 'home', 'setup-wizard' ), true ) || ! get_option( 'ec_option_setup_wizard_done' ) ) {
			return false;
		}
		return '' === self::current_slug();
	}

	/**
	 * Enqueue everything a settings page needs from admin_enqueue_scripts, so
	 * styles print in <head> instead of the footer ( no flash of unstyled rows ).
	 * Pages and sections may declare 'enqueue' => callable for their own assets.
	 */
	public static function enqueue_early() {
		$slug = self::current_slug();
		if ( '' === $slug ) {
			/* Classic settings pages ( Shipping rates, Countries, Logs … ) still get the search bar printed above them. */
			if ( self::is_classic_settings_screen() ) {
				self::enqueue();
			}
			return;
		}
		self::enqueue();
		if ( 'home' === $slug ) {
			add_filter( 'wp_easycart_setup_wizard_assets_needed', '__return_true' );
			return;
		}
		$page = wp_easycart_admin_settings_registry::page( $slug );
		if ( ! $page ) {
			return;
		}
		if ( isset( $page['enqueue'] ) && is_callable( $page['enqueue'] ) ) {
			call_user_func( $page['enqueue'], $page );
		}
		foreach ( $page['sections'] as $section ) {
			if ( isset( $section['enqueue'] ) && is_callable( $section['enqueue'] ) ) {
				call_user_func( $section['enqueue'], $page, $section );
			}
			/* 6.0.1: only a page with an image setting pays for the media library. */
			foreach ( $section['fields'] as $field ) {
				if ( ! empty( $field['media'] ) ) {
					wp_enqueue_media();
					break 2;
				}
			}
		}
		do_action( 'wp_easycart_settings_page_enqueue', $slug, $page );
	}

	public static function enqueue() {
		$css = plugins_url( '/admin/css/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
		$js  = plugins_url( '/admin/js/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
		wp_enqueue_style( 'wp_easycart_admin_v2_css', $css . 'admin-v2.css', array(), EC_CURRENT_VERSION );
		wp_enqueue_style( 'wp_easycart_admin_details_v2_css', $css . 'admin-details-v2.css', array( 'wp_easycart_admin_v2_css' ), EC_CURRENT_VERSION );
		wp_enqueue_style( 'wp_easycart_admin_catalog_v2_css', $css . 'catalog-v2.css', array( 'wp_easycart_admin_details_v2_css' ), EC_CURRENT_VERSION );
		wp_enqueue_style( 'wp_easycart_admin_settings_page_v2_css', $css . 'settings-page-v2.css', array( 'wp_easycart_admin_catalog_v2_css' ), EC_CURRENT_VERSION );
		wp_enqueue_script( 'wp_easycart_admin_catalog_v2_js', $js . 'catalog-v2.js', array( 'jquery' ), EC_CURRENT_VERSION, true );
		wp_enqueue_script( 'wp_easycart_admin_settings_page_v2_js', $js . 'settings-page-v2.js', array( 'jquery', 'wp_easycart_admin_catalog_v2_js' ), EC_CURRENT_VERSION, true );
		wp_localize_script( 'wp_easycart_admin_settings_page_v2_js', 'ecst_vars', array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( wp_easycart_admin_settings_registry::NONCE ),
			'i18n'  => array(
				'saved'        => __( 'Saved', 'wp-easycart' ),
				'saving'       => __( 'Saving…', 'wp-easycart' ),
				'save_failed'  => __( 'Could not save. Retry', 'wp-easycart' ),
				'all_saved'    => __( 'All changes saved', 'wp-easycart' ),
				'unsaved_one'  => __( '1 unsaved change', 'wp-easycart' ),
				'unsaved_many' => __( '%d unsaved changes', 'wp-easycart' ),
				'leave'        => __( 'You have unsaved changes.', 'wp-easycart' ),
				'show_adv'     => __( 'Show %d advanced settings', 'wp-easycart' ),
				'show_adv_one' => __( 'Show 1 advanced setting', 'wp-easycart' ),
				'hide_adv'     => __( 'Hide advanced settings', 'wp-easycart' ),
				'no_match'     => __( 'No settings match. Try a different word, or search all settings from the Settings home.', 'wp-easycart' ),
				'match_count'  => __( '%1$d of %2$d settings', 'wp-easycart' ),
				'searching'    => __( 'Searching…', 'wp-easycart' ),
				'no_results'   => __( 'Nothing found. Try another word, such as a gateway, carrier or page name.', 'wp-easycart' ),
				'locked'       => self::locked_text( array( 'pro' => true ) ),
				'on'           => __( 'On', 'wp-easycart' ),
				'off'          => __( 'Off', 'wp-easycart' ),
				'picker_count' => __( '%1$d of %2$d selected', 'wp-easycart' ),
				'picker_none'  => __( 'None selected', 'wp-easycart' ),
				'picker_n'     => __( '%d selected', 'wp-easycart' ),
				'picker_more'  => __( 'Showing the first %d matches. Keep typing to narrow the list.', 'wp-easycart' ),
				'remove'       => __( 'Remove %s', 'wp-easycart' ),
				'working'      => __( 'Working…', 'wp-easycart' ),
				'req_failed'   => __( 'The request failed. Reload the page and try again.', 'wp-easycart' ),
				'confirm'      => __( 'Confirm', 'wp-easycart' ),
				/* translators: %d: number of store pages with a problem */
				'banner_title' => __( '%d store page needs attention', 'wp-easycart' ),
				/* translators: %d: number of store pages with a problem */
				'banner_title_many' => __( '%d store pages need attention', 'wp-easycart' ),
				'banner_sub'   => __( 'Shoppers cannot reach the store, cart or account until every page below is published and carries its shortcode.', 'wp-easycart' ),
				'fix'          => __( 'Fix', 'wp-easycart' ),
				'edit_page'    => __( 'Edit page', 'wp-easycart' ),
				'pick_page'    => __( 'Search pages and posts…', 'wp-easycart' ),
			),
		) );
	}

	/* ------------------------------------------------------------------ */
	/* Store page health ( store / cart / account pages )                  */
	/* ------------------------------------------------------------------ */

	/**
	 * The three pages the store runs on and the shortcode each must carry.
	 *
	 * @since 6.0.0
	 * @return array option key => array( 'label', 'shortcode', 'what' )
	 */
	public static function store_pages() {
		return array(
			'ec_option_storepage'   => array( 'label' => __( 'Store page', 'wp-easycart' ), 'shortcode' => '[ec_store]', 'what' => __( 'the product catalog', 'wp-easycart' ) ),
			'ec_option_cartpage'    => array( 'label' => __( 'Cart and checkout page', 'wp-easycart' ), 'shortcode' => '[ec_cart]', 'what' => __( 'the cart and checkout', 'wp-easycart' ) ),
			'ec_option_accountpage' => array( 'label' => __( 'Account page', 'wp-easycart' ), 'shortcode' => '[ec_account]', 'what' => __( 'the customer account', 'wp-easycart' ) ),
		);
	}

	/**
	 * Does this content carry the shortcode? Same rule as wp_easycart_check_for_shortcode()
	 * on the storefront ( a case-insensitive match anywhere in post_content, so a shortcode
	 * block or attributes such as [ec_store groups="1"] count ), tightened so [ec_account]
	 * is not satisfied by [ec_account_login] and [ec_cart] not by [ec_cart_icon].
	 *
	 * @since 6.0.0
	 */
	public static function has_shortcode( $content, $shortcode ) {
		$tag = preg_quote( rtrim( (string) $shortcode, ']' ), '/' );
		return (bool) preg_match( '/' . $tag . '(\s|\]|\/)/i', (string) $content );
	}

	/**
	 * Does the page deliver the store / cart / account, whichever way it was built?
	 *
	 * The shortcode in the content is the classic way. Pages built with the block editor can use the
	 * EasyCart "store" block instead of shortcode text, and pages built with Elementor keep their layout
	 * in the _elementor_data meta ( the EasyCart store / account widgets, or Elementor's shortcode widget
	 * holding the shortcode ), with an empty post_content. All of those count; only a page with none of
	 * them is a real problem.
	 *
	 * @since 6.0.0
	 * @param WP_Post $post      The page.
	 * @param string  $key       Option key ( ec_option_storepage, ec_option_cartpage, ec_option_accountpage ).
	 * @param string  $shortcode e.g. [ec_store].
	 * @return bool
	 */
	public static function page_has_store_content( $post, $key, $shortcode ) {
		$content = (string) $post->post_content;
		if ( self::has_shortcode( $content, $shortcode ) ) {
			return true;
		}
		/* Block editor: the EasyCart store block renders the store without shortcode text. */
		if ( 'ec_option_storepage' === $key && false !== stripos( $content, 'wp:wp-easycart/storecat' ) ) {
			return true;
		}
		/* Elementor: the layout lives in meta. One meta read, only for pages that have it. */
		$elementor = get_post_meta( $post->ID, '_elementor_data', true );
		if ( is_string( $elementor ) && '' !== $elementor ) {
			if ( self::has_shortcode( wp_unslash( $elementor ), $shortcode ) ) {
				return true; /* Elementor's shortcode widget holding the shortcode */
			}
			foreach ( self::elementor_page_widgets( $key ) as $widget ) {
				if ( false !== stripos( $elementor, '"widgetType":"' . $widget ) ) {
					return true;
				}
			}
		}
		/* 6.0.7: other page builders keep the layout in post meta too ( Beaver Builder, Bricks, Oxygen, SiteOrigin, Breakdance,
		 * Thrive … ): the shortcode anywhere in the page's own meta counts. One query, only for a page that failed the rest. */
		global $wpdb;
		$tag  = rtrim( (string) $shortcode, ']' );
		$meta = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key NOT IN ( '_edit_lock', '_edit_last', '_wp_old_slug', '_elementor_data' ) AND ( meta_value LIKE %s OR meta_value LIKE %s ) LIMIT 5",
				(int) $post->ID,
				'%' . $wpdb->esc_like( $tag . ']' ) . '%',
				'%' . $wpdb->esc_like( $tag . ' ' ) . '%'
			)
		);
		foreach ( (array) $meta as $value ) {
			if ( self::has_shortcode( wp_unslash( (string) $value ), $shortcode ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The quiet store-page problems ( "key:id:status", see STORE_PAGES_QUIET ).
	 *
	 * @since 6.0.7
	 * @return array
	 */
	public static function store_pages_quiet() {
		$quiet = get_option( self::STORE_PAGES_QUIET, array() );
		return is_array( $quiet ) ? array_values( array_filter( array_map( 'strval', $quiet ) ) ) : array();
	}

	/**
	 * Does the merchant say this store page shows its store another way ( built without the shortcode, with a page builder
	 * or a template file )? Then it is not a problem anywhere until another page is chosen.
	 *
	 * @since 6.0.7
	 * @param string $key Option key.
	 * @param int    $id  Page.
	 * @return bool
	 */
	public static function store_page_built_another_way( $key, $id ) {
		return (int) $id > 0 && in_array( $key . ':' . (int) $id . ':no_shortcode', self::store_pages_quiet(), true );
	}

	/**
	 * Don't show a store page's problem again ( for the whole store ), or show it again ( $quiet false ).
	 *
	 * @since 6.0.7
	 * @param string $key    Option key.
	 * @param int    $id     Page.
	 * @param string $status Problem ( no_shortcode, unpublished, missing, none ).
	 * @param bool   $quiet  True to stop showing it.
	 */
	public static function set_store_page_quiet( $key, $id, $status, $quiet = true ) {
		$sig   = sanitize_key( $key ) . ':' . (int) $id . ':' . sanitize_key( $status );
		$list  = array_diff( self::store_pages_quiet(), array( $sig ) );
		if ( $quiet ) {
			$list[] = $sig;
		}
		update_option( self::STORE_PAGES_QUIET, array_values( array_slice( $list, -20 ) ), false );
	}

	/**
	 * The WP EasyCart Elementor widgets that deliver a store page, written as the text that follows "widgetType":" in
	 * _elementor_data: a name ending in a double quote matches that one widget ( so the Cart widget is not the Cart Icon ),
	 * a name without matches every widget whose name starts with it ( the older account widgets, My Account and its parts ).
	 * Store Status looks for pages the same way ( wp_easycart_admin_store_status::find_store_content_page() ).
	 *
	 * 6.0.2: the widgets of the Elementor upgrade: Shop and Products ( store page ), My Account and its parts ( account
	 * page ), Cart and Checkout ( cart page ), next to the older Store and account widgets.
	 *
	 * @since 6.0.2
	 * @param string $key Option key ( ec_option_storepage, ec_option_cartpage, ec_option_accountpage ).
	 * @return array
	 */
	public static function elementor_page_widgets( $key ) {
		$widgets = array(
			'ec_option_storepage'   => array( 'wp_easycart_store', 'wp_easycart_shop"', 'wp_easycart_products"' ),
			'ec_option_accountpage' => array( 'wp_easycart_account', 'wp_easycart_my_account' ),
			'ec_option_cartpage'    => array( 'wp_easycart_cart"', 'wp_easycart_checkout"' ),
		);
		return isset( $widgets[ $key ] ) ? $widgets[ $key ] : array();
	}

	/**
	 * What is wrong with one store page, or false when it is fine. One get_post() per
	 * page id ( served by the object cache afterwards ); the answer is kept for the
	 * request so the row, the banner and the notice never repeat the lookup.
	 *
	 * @since 6.0.0
	 * @param string $key Option key ( ec_option_storepage, ec_option_cartpage, ec_option_accountpage ).
	 * @param mixed  $id  The page id to check ( the stored option, or a value about to be stored ).
	 * @return array|false array( key, label, shortcode, id, title, status, text, edit_url )
	 */
	public static function store_page_problem( $key, $id ) {
		static $seen = array();
		$pages = self::store_pages();
		if ( ! isset( $pages[ $key ] ) ) {
			return false;
		}
		$id        = (int) $id;
		$cache_key = $key . ':' . $id;
		if ( isset( $seen[ $cache_key ] ) ) {
			return $seen[ $cache_key ];
		}
		$spec   = $pages[ $key ];
		$status = '';
		$text   = '';
		$title  = '';
		$edit   = '';
		if ( $id <= 0 ) {
			$status = 'none';
			/* translators: %s: shortcode such as [ec_store] */
			$text = sprintf( __( 'No page is selected. Choose a page that contains %s or create one.', 'wp-easycart' ), $spec['shortcode'] );
		} else {
			$post = get_post( $id );
			if ( ! $post || 'trash' === $post->post_status ) {
				$status = 'missing';
				/* translators: %d: page id */
				$text = sprintf( __( 'The selected page (#%d) no longer exists. Choose another or create one.', 'wp-easycart' ), $id );
			} else {
				$title = trim( (string) get_the_title( $post ) );
				if ( '' === $title ) {
					/* translators: %d: page id */
					$title = sprintf( __( '(no title) #%d', 'wp-easycart' ), $id );
				}
				if ( current_user_can( 'edit_post', $id ) ) {
					$edit = admin_url( 'post.php?post=' . $id . '&action=edit' );
				}
				if ( 'publish' !== $post->post_status ) {
					$status = 'unpublished';
					/* translators: 1: page title, 2: post status such as draft */
					$text = sprintf( __( '“%1$s” is not published (status: %2$s), so shoppers cannot open it.', 'wp-easycart' ), $title, $post->post_status );
				} elseif ( ! self::store_page_built_another_way( $key, $id ) && ! self::page_has_store_content( $post, $key, $spec['shortcode'] ) ) {
					/* 6.0.7: unless the merchant said this page shows it another way ( store_page_built_another_way() ). */
					$status = 'no_shortcode';
					/* translators: 1: page title, 2: shortcode such as [ec_store], 3: what the shortcode shows */
					$text = sprintf( __( '“%1$s” does not contain the %2$s shortcode, so it will not show %3$s. Add the shortcode to the page or pick a different one.', 'wp-easycart' ), $title, $spec['shortcode'], $spec['what'] );
				}
			}
		}
		$seen[ $cache_key ] = ( '' === $status ) ? false : array(
			'key'       => $key,
			'label'     => $spec['label'],
			'shortcode' => $spec['shortcode'],
			'id'        => $id,
			'title'     => $title,
			'status'    => $status,
			'text'      => $text,
			'edit_url'  => $edit,
		);
		return $seen[ $cache_key ];
	}

	/**
	 * Every store page with a problem, keyed by option, from the stored options.
	 * Computed once per request; pass $refresh after an option changed.
	 *
	 * @since 6.0.0
	 */
	public static function store_pages_health( $refresh = false ) {
		static $cache = null;
		if ( null !== $cache && ! $refresh ) {
			return $cache;
		}
		$cache = array();
		foreach ( array_keys( self::store_pages() ) as $key ) {
			$problem = self::store_page_problem( $key, get_option( $key ) );
			if ( $problem ) {
				$cache[ $key ] = $problem;
			}
		}
		return $cache;
	}

	/**
	 * Problems a page reports through its 'health' callable ( page => list of
	 * array( key, label, text, edit_url ) ), keyed by field key. Empty for pages without one.
	 *
	 * @since 6.0.0
	 */
	public static function page_problems( $page ) {
		$out = array();
		if ( empty( $page['health'] ) || ! is_callable( $page['health'] ) ) {
			return $out;
		}
		$list = call_user_func( $page['health'], $page );
		foreach ( (array) $list as $problem ) {
			if ( ! is_array( $problem ) || empty( $problem['key'] ) ) {
				continue;
			}
			$out[ $problem['key'] ] = wp_parse_args( $problem, array( 'label' => $problem['key'], 'text' => '', 'edit_url' => '', 'fix_url' => '' ) );
		}
		return $out;
	}

	/**
	 * The red banner listing broken store pages, printed at the top of the Store details
	 * page ( "Fix" scrolls to the row ) and on the Settings home ( "Fix" opens the row ).
	 * Prints an empty, hidden shell on the page so settings-page-v2.js can fill it after a save.
	 *
	 * @since 6.0.0
	 * @param array  $problems List of problems ( see page_problems() ).
	 * @param string $context  'page' or 'home'.
	 */
	public static function print_store_pages_banner( $problems, $context = 'page' ) {
		$problems = array_values( (array) $problems );
		$n        = count( $problems );
		if ( 0 === $n && 'page' !== $context ) {
			return;
		}
		?>
		<div class="ecst-banner is-error" id="ecst_banner" role="alert"<?php echo $n ? '' : ' hidden'; ?>>
			<span class="ecst-banner-ic dashicons dashicons-warning" aria-hidden="true"></span>
			<div class="ecst-banner-body">
				<b class="ecst-banner-title"><?php
					/* translators: %d: number of store pages with a problem */
					echo esc_html( sprintf( _n( '%d store page needs attention', '%d store pages need attention', $n, 'wp-easycart' ), $n ) );
				?></b>
				<span class="ecst-banner-sub"><?php esc_html_e( 'Shoppers cannot reach the store, cart or account until every page below is published and carries its shortcode.', 'wp-easycart' ); ?></span>
				<ul class="ecst-banner-list">
					<?php foreach ( $problems as $problem ) : ?>
						<li>
							<b><?php echo esc_html( $problem['label'] ); ?></b>
							<span><?php echo esc_html( $problem['text'] ); ?></span>
							<?php if ( 'home' === $context ) : ?>
								<a class="ecst-banner-fix" href="<?php echo esc_url( wp_easycart_admin_settings_registry::page_url( 'initial-setup', $problem['key'] ) ); ?>"><?php esc_html_e( 'Fix', 'wp-easycart' ); ?> →</a>
							<?php else : ?>
								<a class="ecst-banner-fix" href="#ecst-<?php echo esc_attr( $problem['key'] ); ?>" data-key="<?php echo esc_attr( $problem['key'] ); ?>"><?php esc_html_e( 'Fix', 'wp-easycart' ); ?> →</a>
							<?php endif; ?>
							<?php if ( ! empty( $problem['edit_url'] ) ) : ?>
								<a class="ecst-banner-edit" href="<?php echo esc_url( $problem['edit_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Edit page', 'wp-easycart' ); ?> ↗</a>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>
		<?php
	}

	/**
	 * Admin notice for every EasyCart admin screen ( fired from wp_easycart_admin_messages,
	 * the in-shell notice position ): which store page is broken, with a link to Store details.
	 * Administrators only; dismissible per broken page per user for a day. Skipped on the
	 * Store details page and the Settings home, which print the full banner instead.
	 *
	 * @since 6.0.0
	 */
	public static function print_store_pages_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! get_option( 'ec_option_setup_wizard_done' ) ) {
			return;
		}
		if ( in_array( self::current_slug(), array( 'home', 'initial-setup' ), true ) ) {
			return;
		}
		$problems = self::store_pages_health();
		if ( empty( $problems ) ) {
			return;
		}
		$dismissed = get_transient( self::STORE_NOTICE_TRANSIENT . get_current_user_id() );
		$dismissed = is_array( $dismissed ) ? $dismissed : array();
		$quiet     = self::store_pages_quiet();
		$pending   = array();
		$built     = false;
		foreach ( $problems as $problem ) {
			$sig = $problem['key'] . ':' . (int) $problem['id'];
			/* 6.0.7: "Don't show this again" keeps a problem out of the notice for the whole store ( STORE_PAGES_QUIET ). */
			if ( ! in_array( $sig, $dismissed, true ) && ! in_array( $sig . ':' . $problem['status'], $quiet, true ) ) {
				$pending[ $sig ] = $problem;
				$built           = $built || 'no_shortcode' === $problem['status'];
			}
		}
		if ( empty( $pending ) ) {
			return;
		}
		$url = wp_easycart_admin_settings_registry::page_url( 'initial-setup', key( array_slice( $problems, 0, 1, true ) ) );
		?>
		<div id="ec_store_pages_notice" class="wpec-pro-notice wpec-pro-notice--danger wpec-pro-notice--stacked" data-sigs="<?php echo esc_attr( implode( ',', array_keys( $pending ) ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( wp_easycart_admin_settings_registry::NONCE ) ); ?>">
			<span class="wpec-pro-notice-icon dashicons dashicons-warning"></span>
			<div class="wpec-pro-notice-body">
				<p><strong><?php
					/* translators: %d: number of store pages with a problem */
					echo esc_html( sprintf( _n( '%d store page needs attention: shoppers cannot use your store until it is fixed.', '%d store pages need attention: shoppers cannot use your store until they are fixed.', count( $pending ), 'wp-easycart' ), count( $pending ) ) );
				?></strong></p>
				<ul>
					<?php foreach ( $pending as $problem ) : ?>
						<li><b><?php echo esc_html( $problem['label'] ); ?>:</b> <?php echo esc_html( $problem['text'] ); ?></li>
					<?php endforeach; ?>
				</ul>
				<?php if ( $built ) : ?>
					<p><?php esc_html_e( 'Built your page with a page builder or a template that shows the store another way? Choose Don’t show this again and EasyCart stops checking that page until you choose a different one.', 'wp-easycart' ); ?></p>
				<?php endif; ?>
				<p style="display:flex;flex-wrap:wrap;gap:4px 16px;">
					<button type="button" id="ec_store_pages_notice_forever" style="border:0;background:none;padding:0;margin:0;cursor:pointer;font-size:12px;color:#646970;text-decoration:underline;"><?php esc_html_e( 'Don’t show this again', 'wp-easycart' ); ?></button>
					<button type="button" id="ec_store_pages_notice_dismiss" style="border:0;background:none;padding:0;margin:0;cursor:pointer;font-size:12px;color:#646970;text-decoration:underline;"><?php esc_html_e( 'Dismiss for today', 'wp-easycart' ); ?></button>
				</p>
			</div>
			<a class="wpec-pro-notice-button" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Open Store details', 'wp-easycart' ); ?></a>
		</div>
		<script>
		( function() {
			var box = document.getElementById( 'ec_store_pages_notice' );
			if ( ! box || ! window.jQuery ) { return; }
			function dismiss( forever ) {
				box.style.display = 'none';
				window.jQuery.post( <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { action: 'ecv2_settings_dismiss_store_notice', nonce: box.getAttribute( 'data-nonce' ), sigs: box.getAttribute( 'data-sigs' ), forever: forever ? 1 : 0 } );
			}
			document.getElementById( 'ec_store_pages_notice_dismiss' ).addEventListener( 'click', function() { dismiss( false ); } );
			document.getElementById( 'ec_store_pages_notice_forever' ).addEventListener( 'click', function() { dismiss( true ); } );
		} )();
		</script>
		<?php
	}

	/**
	 * 6.0.5: the line on the Settings home that opens the one admin search ( wp_easycart_admin_search, which finds every
	 * setting with its value ). The settings search boxes of 6.0.0 ( large on the home, compact in every page header ) are
	 * gone; 'compact' prints nothing.
	 *
	 * @since 6.0.0
	 * @param string $variant 'large' ( home ) or 'compact' ( nothing ).
	 * @param string $current Not used since 6.0.5.
	 */
	public static function print_search( $variant = 'compact', $current = '' ) {
		/* 6.0.5: one search for the whole admin ( wp_easycart_admin_search ): the Settings home says how to open it, and a
		   settings page has the header's box. $current is no longer used. */
		unset( $current );
		if ( 'large' !== $variant ) {
			return;
		}
		$mac = isset( $_SERVER['HTTP_USER_AGENT'] ) && false !== stripos( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 'Mac' );
		?>
		<div class="ecst-search-hint">
			<button type="button" data-wpec-search-open="" aria-haspopup="dialog">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
				<span><?php esc_html_e( 'Search every setting, page and order…', 'wp-easycart' ); ?></span>
				<kbd data-wpec-search-kbd><?php echo esc_html( $mac ? '⌘ K' : 'Ctrl K' ); ?></kbd>
			</button>
			<span>
			<?php
			/* translators: 1: the search key ( ⌘K or Ctrl K ), 2: the slash key. */
			echo esc_html( sprintf( __( 'Press %1$s or %2$s anywhere in WP EasyCart.', 'wp-easycart' ), $mac ? '⌘K' : 'Ctrl K', '/' ) );
			?>
			</span>
		</div>
		<?php
	}

	/** Render a declared page. $slug must exist in the registry. */
	public static function render( $slug ) {
		$page = wp_easycart_admin_settings_registry::page( $slug );
		if ( ! $page ) {
			echo '<div class="ecv2-wrap"><p>' . esc_html__( 'This settings page is not available.', 'wp-easycart' ) . '</p></div>';
			return;
		}
		self::enqueue();
		$docs = '';
		if ( ! empty( $page['docs'] ) && is_array( $page['docs'] ) && isset( wp_easycart_admin()->helpsystem ) ) {
			$docs = call_user_func_array( array( wp_easycart_admin()->helpsystem, 'print_docs_url' ), $page['docs'] );
		}
		$highlight = isset( $_GET['highlight'] ) ? sanitize_key( wp_unslash( $_GET['highlight'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only deep link into the page.
		$page_locked = wp_easycart_admin_settings_registry::is_locked( $page );
		/* Problems the page reports on every render ( e.g. a store page without its shortcode ): a red banner up top and a red note under each affected row. */
		self::$problems = self::page_problems( $page );
		$has_health     = ! empty( $page['health'] ) && is_callable( $page['health'] );
		?>
		<div class="ecv2-wrap ecst-wrap" id="ecst" data-page="<?php echo esc_attr( $page['slug'] ); ?>" data-highlight="<?php echo esc_attr( $highlight ); ?>" data-upsell="<?php echo esc_attr( $page['upsell'] ); ?>"<?php echo $has_health ? ' data-health="1"' : ''; ?>>
			<div class="ecv2-page-header ecst-header">
				<div class="ecv2-page-header-left">
					<?php
					/* 6.0.2: where the page sits in Settings ( its group, as the sidebar shows it ). */
					$crumb = ( 'settings' === $page['host'] && class_exists( 'wp_easycart_admin_settings_home' ) && method_exists( 'wp_easycart_admin_settings_home', 'group_of' ) ) ? wp_easycart_admin_settings_home::group_of( $page['slug'] ) : array();
					?>
					<?php if ( $crumb ) : ?>
						<nav class="ecst-crumb" aria-label="<?php esc_attr_e( 'Breadcrumb', 'wp-easycart' ); ?>"><a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=home' ) ); ?>"><?php esc_html_e( 'Settings', 'wp-easycart' ); ?></a><span aria-hidden="true"> › </span><a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=home' ) . '#ecst-group-' . $crumb['slug'] ); ?>"><?php echo esc_html( $crumb['label'] ); ?></a></nav>
					<?php endif; ?>
					<h1 class="ecv2-page-title"><?php echo esc_html( $page['title'] ); ?></h1>
					<?php if ( '' !== $page['description'] || '' !== $docs ) : ?>
						<div class="ecst-desc"><?php echo esc_html( $page['description'] ); ?><?php if ( '' !== $docs ) : ?> <a href="<?php echo esc_url( $docs ); ?>" target="_blank" rel="noopener noreferrer" class="ecst-docs"><?php esc_html_e( 'Docs', 'wp-easycart' ); ?> ↗</a><?php endif; ?></div>
					<?php endif; ?>
				</div>
				<div class="ecv2-page-header-right ecst-header-right">
					<span class="ecv2-chip ecv2-chip-green ecst-status" id="ecst_status"><?php esc_html_e( 'All changes saved', 'wp-easycart' ); ?></span>
				</div>
			</div>

			<?php if ( $has_health ) { self::print_store_pages_banner( self::$problems, 'page' ); } ?>

			<?php do_action( 'wp_easycart_settings_page_before', $page ); ?>

			<div class="ecst-body">
				<?php
				/* 6.0.5: sections declared with 'fold' => true come last, inside one closed group ( the page's 'fold_title' ): the Taxes page
				   folds the tax systems a store does not use. */
				$lead_sections = array();
				$fold_sections = array();
				foreach ( $page['sections'] as $section ) {
					if ( ! empty( $section['fold'] ) ) {
						$fold_sections[] = $section;
					} else {
						$lead_sections[] = $section;
					}
				}
				$fold_title = ! empty( $page['fold_title'] ) ? (string) $page['fold_title'] : __( 'More settings', 'wp-easycart' );
				$fold_hint  = ! empty( $page['fold_hint'] ) ? (string) $page['fold_hint'] : '';
				?>
				<nav class="ecst-secnav" id="ecst_secnav" aria-label="<?php esc_attr_e( 'Sections', 'wp-easycart' ); ?>">
					<?php foreach ( array_merge( $lead_sections, $fold_sections ) as $nav_i => $section ) : ?>
						<?php if ( $fold_sections && count( $lead_sections ) === $nav_i ) : ?><span class="ecst-secnav-more"><?php echo esc_html( $fold_title ); ?></span><?php endif; ?>
						<?php $glyph = wp_easycart_admin_settings_icons::for_section( $page, $section, 'ecst-ic-svg' ); ?>
						<a href="#ecst-sec-<?php echo esc_attr( $section['slug'] ); ?>" data-sec="<?php echo esc_attr( $section['slug'] ); ?>">
							<span class="ecst-secnav-ic<?php echo 'mark' === $glyph['type'] ? ' is-mark' : ''; ?>"><?php echo $glyph['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG / escaped lettermark from wp_easycart_admin_settings_icons. ?></span>
							<span class="ecst-secnav-label"><?php echo esc_html( $section['title'] ); ?></span>
							<?php $nav_lock = self::section_lock( $section ); ?>
							<?php if ( $nav_lock ) : ?><span class="ecst-secnav-lock" title="<?php echo esc_attr( self::locked_text( $nav_lock ) ); ?>"><?php echo ( 'update' === self::lock_state( $nav_lock ) ) ? self::update_icon() : self::lock_icon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><span class="screen-reader-text"><?php echo esc_html( self::locked_badge( $nav_lock ) ); ?></span></span><?php endif; ?>
							<?php if ( $section['count'] > 0 ) : ?><span class="ecst-secnav-n"><?php echo (int) $section['count']; ?></span><?php endif; ?>
						</a>
					<?php endforeach; ?>
				</nav>

				<div class="ecst-content">
					<?php foreach ( $lead_sections as $section ) : ?>
						<?php self::render_section( $page, $section, $page_locked ); ?>
					<?php endforeach; ?>
					<?php if ( $fold_sections ) : ?>
						<details class="ecst-more" id="ecst_more">
							<summary class="ecst-more-summary"><span class="ecst-more-title"><?php echo esc_html( $fold_title ); ?></span><?php if ( '' !== $fold_hint ) : ?><span class="ecst-more-hint"><?php echo esc_html( $fold_hint ); ?></span><?php endif; ?><span class="ecst-more-n"><?php echo esc_html( number_format_i18n( count( $fold_sections ) ) ); ?></span></summary>
							<?php foreach ( $fold_sections as $section ) : ?>
								<?php self::render_section( $page, $section, $page_locked ); ?>
							<?php endforeach; ?>
						</details>
					<?php endif; ?>
					<?php do_action( 'wp_easycart_settings_page_after_sections', $page ); ?>
				</div>
			</div>

			<div class="ecst-savebar" id="ecst_savebar" hidden>
				<b id="ecst_savebar_count"></b>
				<span class="ecst-savebar-names" id="ecst_savebar_names"></span>
				<span class="ecst-grow"></span>
				<button type="button" class="ecv2-btn ecst-btn-ghost" id="ecst_discard"><?php esc_html_e( 'Discard', 'wp-easycart' ); ?></button>
				<button type="button" class="ecv2-btn ecv2-btn-primary" id="ecst_save"><?php esc_html_e( 'Save changes', 'wp-easycart' ); ?></button>
			</div>
		</div>
		<?php
	}

	private static function render_section( $page, $section, $page_locked ) {
		$section_locked = $page_locked || wp_easycart_admin_settings_registry::is_locked( $section );
		/* 6.0.2: rows declared with 'drawer' => id open in a side drawer ( the section's 'drawers' name each one ); an html
		 * row in the section opens it with a button carrying data-ecst-drawer-open="<id>". The rest render inline. */
		$inline_fields = array();
		$drawer_fields = array();
		foreach ( $section['fields'] as $field_key => $field ) {
			$drawer_id = isset( $field['drawer'] ) ? sanitize_key( (string) $field['drawer'] ) : '';
			if ( '' === $drawer_id ) {
				$inline_fields[ $field_key ] = $field;
			} else {
				$drawer_fields[ $drawer_id ][ $field_key ] = $field;
			}
		}
		/* The fold counts and names the advanced settings that appear when it opens, which means every
		 * advanced row that is not hidden by a parent switched off. 6.0.1: a row nested under another
		 * advanced row used to be left out on the grounds that it shows inside that row's group, but it is
		 * a row of its own once its parent is on ( Vatlayer API key under Verify VAT numbers ), so the fold
		 * promised fewer settings than it opened. settings-page-v2.js keeps the count current as toggles change.
		 * 6.0.2: rows in a drawer are not counted ( a drawer shows its advanced rows ). */
		$advanced_all   = array();
		$advanced_names = array();
		foreach ( $inline_fields as $field ) {
			if ( $field['advanced'] && 'html' !== $field['type'] ) {
				$advanced_all[ $field['key'] ] = true;
			}
		}
		foreach ( $inline_fields as $field ) {
			if ( ! isset( $advanced_all[ $field['key'] ] ) ) {
				continue;
			}
			if ( self::is_hidden_by_parents( $page, $field ) ) {
				continue;
			}
			$advanced_names[] = $field['label'];
		}
		$advanced = count( $advanced_names );
		?>
		<section class="ecdv2-card ecst-section<?php echo $section_locked ? ' is-locked' : ''; ?>" id="ecst-sec-<?php echo esc_attr( $section['slug'] ); ?>" data-sec="<?php echo esc_attr( $section['slug'] ); ?>">
			<?php $glyph = wp_easycart_admin_settings_icons::for_section( $page, $section, 'ecst-ic-svg' ); ?>
			<div class="ecdv2-card-header ecst-section-head">
				<span class="ecst-sec-ic<?php echo 'mark' === $glyph['type'] ? ' is-mark' : ''; ?>"><?php echo $glyph['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG / escaped lettermark from wp_easycart_admin_settings_icons. ?></span>
				<div class="ecst-sec-titles">
					<h3 class="ecdv2-card-title"><?php echo esc_html( $section['title'] ); ?><?php $head_lock = $section['pro'] ? $section : self::section_lock( $section ); ?><?php if ( $head_lock ) : ?><?php $head_badge = self::locked_badge( $head_lock ); ?> <span class="ecst-pro-chip <?php echo esc_attr( class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::chip_state( $head_badge ) : '' ); ?>"><?php echo esc_html( $head_badge ); ?></span><?php endif; ?></h3>
					<?php if ( '' !== $section['hint'] ) : ?><span class="ecdv2-card-hint"><?php echo esc_html( $section['hint'] ); ?></span><?php endif; ?>
				</div>
				<span class="ecst-grow"></span>
				<?php if ( $section_locked ) : ?>
					<?php if ( 'update' === self::lock_state( $section ) ) : ?>
						<a class="ecst-link" href="<?php echo esc_url( self_admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'Update WP EasyCart PRO →', 'wp-easycart' ); ?></a>
					<?php else : ?>
						<button type="button" class="ecst-link" onclick="ecst.upsell( '<?php echo esc_js( $section['slug'] ); ?>' ); return false;"><?php esc_html_e( 'See what’s included →', 'wp-easycart' ); ?></button>
					<?php endif; ?>
				<?php endif; ?>
			</div>
			<div class="ecst-rows">
				<?php self::render_rows( $page, $section, $inline_fields, $section_locked ); ?>
			</div>
			<?php if ( $drawer_fields ) : ?>
				<?php foreach ( $drawer_fields as $drawer_id => $fields_in_drawer ) : ?>
					<?php
					$drawer_decl  = ( isset( $section['drawers'][ $drawer_id ] ) && is_array( $section['drawers'][ $drawer_id ] ) ) ? $section['drawers'][ $drawer_id ] : array();
					$drawer_title = isset( $drawer_decl['title'] ) ? (string) $drawer_decl['title'] : $section['title'];
					$drawer_hint  = isset( $drawer_decl['hint'] ) ? (string) $drawer_decl['hint'] : '';
					$drawer_dom   = 'ecst-drawer-' . $section['slug'] . '-' . $drawer_id;
					?>
					<div class="ecst-drawer" id="<?php echo esc_attr( $drawer_dom ); ?>" data-drawer="<?php echo esc_attr( $drawer_id ); ?>" role="dialog" aria-modal="true" aria-labelledby="<?php echo esc_attr( $drawer_dom ); ?>-title" hidden>
						<div class="ecst-drawer-h">
							<div class="ecst-drawer-titles">
								<h3 id="<?php echo esc_attr( $drawer_dom ); ?>-title"><?php echo esc_html( $drawer_title ); ?></h3>
								<?php if ( '' !== $drawer_hint ) : ?><span><?php echo esc_html( $drawer_hint ); ?></span><?php endif; ?>
							</div>
							<button type="button" class="ecst-drawer-x" data-ecst-drawer-close aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>">&times;</button>
						</div>
						<div class="ecst-drawer-b"><div class="ecst-rows"><?php self::render_rows( $page, $section, $fields_in_drawer, $section_locked ); ?></div><?php self::render_actions( $page, $section, $section_locked, $drawer_id ); ?></div>
						<div class="ecst-drawer-f">
							<span class="ecst-grow"></span>
							<button type="button" class="ecv2-btn ecst-btn-ghost" data-ecst-drawer-close><?php esc_html_e( 'Done', 'wp-easycart' ); ?></button>
							<?php if ( ! $section_locked ) : ?><button type="button" class="ecv2-btn ecv2-btn-primary" data-ecst-drawer-save><?php esc_html_e( 'Save changes', 'wp-easycart' ); ?></button><?php endif; ?>
						</div>
					</div>
				<?php endforeach; ?>
				<div class="ecst-drawer-backdrop" data-ecst-drawer-close hidden></div>
			<?php endif; ?>
			<?php if ( $advanced_all ) : ?>
				<div class="ecst-fold"<?php echo $advanced ? '' : ' hidden'; ?>>
					<button type="button" class="ecst-link ecst-fold-btn" data-count="<?php echo (int) $advanced; ?>" aria-expanded="false"><?php
						/* translators: %d: number of advanced settings */
						echo esc_html( sprintf( _n( 'Show %d advanced setting', 'Show %d advanced settings', $advanced, 'wp-easycart' ), $advanced ) );
					?></button>
					<span class="ecst-fold-names"><?php echo esc_html( implode( ' · ', array_slice( $advanced_names, 0, 4 ) ) . ( count( $advanced_names ) > 4 ? '…' : '' ) ); ?></span>
				</div>
			<?php endif; ?>
			<?php if ( is_callable( $section['render'] ) ) : ?>
				<div class="ecst-custom"><?php call_user_func( $section['render'], $page, $section ); ?></div>
			<?php endif; ?>
			<?php self::render_actions( $page, $section, $section_locked, '', array_keys( $drawer_fields ) ); ?>
		</section>
		<?php
	}

	/**
	 * A section's action buttons: those for one drawer ( $drawer ), or with '' the section's own, which also takes an action
	 * whose drawer has no rows to draw ( $drawers lists the drawn ones ).
	 *
	 * @since 6.0.2 ( drawer actions )
	 * @param array  $page           Page.
	 * @param array  $section        Section.
	 * @param bool   $section_locked The section is locked.
	 * @param string $drawer         Drawer id, or '' for the section.
	 * @param array  $drawers        Drawers drawn in the section ( with $drawer '' ).
	 */
	private static function render_actions( $page, $section, $section_locked, $drawer, $drawers = array() ) {
		foreach ( $section['actions'] as $action ) {
			$in = isset( $action['drawer'] ) ? (string) $action['drawer'] : '';
			if ( '' === $drawer ? ( '' !== $in && in_array( $in, $drawers, true ) ) : ( $in !== $drawer ) ) {
				continue;
			}
			if ( ! empty( $action['inline'] ) ) { // 6.0.5: the section's render prints it.
				continue;
			}
			$action_locked = $section_locked || wp_easycart_admin_settings_registry::is_locked( $action );
			?>
			<div class="ecst-action<?php echo $action['danger'] ? ' is-danger' : ''; ?><?php echo $action_locked ? ' is-locked' : ''; ?><?php echo '' !== $drawer ? ' is-in-drawer' : ''; ?>">
				<div class="ecst-action-text"><b><?php echo esc_html( $action['label'] ); ?></b><?php if ( '' !== $action['desc'] ) : ?><span><?php echo esc_html( $action['desc'] ); ?></span><?php endif; ?></div>
				<?php if ( $action_locked ) : ?>
					<?php self::print_lock_button( $action['id'], self::lock_source( $action, $section, $page ) ); ?>
				<?php else : ?>
					<?php
					/* 'confirm' alone is the dialog title ( classic ). With 'confirm_title' it becomes the one-line body and
					 * 'confirm_button' names the primary button; settings-page-v2.js opens the V2 confirm dialog with them. */
					$confirm_title  = isset( $action['confirm_title'] ) ? (string) $action['confirm_title'] : '';
					$confirm_button = isset( $action['confirm_button'] ) ? (string) $action['confirm_button'] : '';
					?>
					<?php if ( ! empty( $action['input'] ) && is_array( $action['input'] ) ) : ?>
						<input type="text" class="ecv2-input ecst-action-input" maxlength="100" autocomplete="off" aria-label="<?php echo esc_attr( '' !== $action['input']['label'] ? $action['input']['label'] : $action['label'] ); ?>" placeholder="<?php echo esc_attr( $action['input']['placeholder'] ); ?>" />
					<?php endif; ?>
					<button type="button" class="ecv2-btn<?php echo $action['danger'] ? ' ecst-btn-danger' : ''; ?>" data-action="<?php echo esc_attr( $action['id'] ); ?>" data-sec="<?php echo esc_attr( $section['slug'] ); ?>" data-confirm="<?php echo esc_attr( $action['confirm'] ); ?>"<?php if ( '' !== $confirm_title ) : ?> data-confirm-title="<?php echo esc_attr( $confirm_title ); ?>"<?php endif; ?><?php if ( '' !== $confirm_button ) : ?> data-confirm-ok="<?php echo esc_attr( $confirm_button ); ?>"<?php endif; ?>><?php echo esc_html( '' !== $action['button'] ? $action['button'] : $action['label'] ); ?></button>
				<?php endif; ?>
			</div>
			<?php
		}
	}

	/**
	 * Rows, grouped: a top-level row and the rows that depend on it ( children, grandchildren ) share one .ecst-group,
	 * so the group can be drawn as a unit while its children are showing. 6.0.2: shared by the section and its drawers.
	 */
	private static function render_rows( $page, $section, $fields, $section_locked ) {
		$group_keys = array();
		$cluster    = ''; // 6.0.7: rows declared with the same 'cluster' are one row, a cell each ( Design's columns by screen size ).
		foreach ( $fields as $field ) {
			$in = ( '' !== $field['cluster'] && '' === $field['parent'] ) ? sanitize_key( (string) $field['cluster'] ) : '';
			if ( '' !== $in ) {
				if ( $in !== $cluster ) {
					if ( $group_keys || '' !== $cluster ) {
						echo '' !== $cluster ? '</div></div>' : '</div>';
					}
					$group_keys = array();
					$cluster    = $in;
					$decl       = ( isset( $section['clusters'][ $in ] ) && is_array( $section['clusters'][ $in ] ) ) ? $section['clusters'][ $in ] : array();
					$head_id    = 'ecst-cluster-' . $section['slug'] . '-' . $in;
					echo '<div class="ecst-group ecst-cluster" data-cluster="' . esc_attr( $in ) . '">';
					echo '<div class="ecst-cluster-head"><span class="ecst-label" id="' . esc_attr( $head_id ) . '">' . esc_html( isset( $decl['title'] ) ? (string) $decl['title'] : $section['title'] ) . '</span>';
					if ( ! empty( $decl['hint'] ) ) {
						echo '<span class="ecst-row-desc">' . esc_html( (string) $decl['hint'] ) . '</span>';
					}
					echo '</div><div class="ecst-cluster-cells" role="group" aria-labelledby="' . esc_attr( $head_id ) . '">';
				}
				self::render_row( $page, $section, $field, $section_locked, true );
				continue;
			}
			if ( '' !== $cluster ) {
				echo '</div></div>';
				$cluster = '';
			}
			$joins = ( '' !== $field['parent'] && isset( $group_keys[ $field['parent'] ] ) );
			if ( ! $joins ) {
				if ( $group_keys ) {
					echo '</div>';
				}
				echo '<div class="ecst-group">';
				$group_keys = array();
			}
			$group_keys[ $field['key'] ] = true;
			self::render_row( $page, $section, $field, $section_locked );
		}
		if ( '' !== $cluster ) {
			echo '</div></div>';
		} elseif ( $group_keys ) {
			echo '</div>';
		}
	}

	/**
	 * One row. 6.0.7: as a cell of a cluster ( $cell ) it shows its short label ( 'cell' ) above its control and leaves its
	 * description to the cluster's line.
	 */
	private static function render_row( $page, $section, $field, $section_locked, $cell = false ) {
		$key    = $field['key'];
		$locked = $section_locked || wp_easycart_admin_settings_registry::is_locked( $field );
		$value  = wp_easycart_admin_settings_registry::value( $field );
		$mode   = wp_easycart_admin_settings_registry::save_mode( $field );
		$hidden = self::is_hidden_by_parents( $page, $field );
		$classes = array( 'ecst-row', 'ecst-type-' . $field['type'] );
		if ( 'toggle' === $field['type'] ) { $classes[] = $value ? 'is-on' : 'is-off'; }
		if ( $locked ) { $classes[] = 'is-locked'; }
		if ( $field['advanced'] ) { $classes[] = 'is-advanced'; }
		if ( '' !== $field['parent'] ) { $classes[] = 'is-child'; }
		if ( ! empty( $field['attach'] ) ) { $classes[] = 'has-attach'; }
		if ( $cell ) { $classes[] = 'is-cell'; }
		$shown_label = ( $cell && '' !== (string) $field['cell'] ) ? (string) $field['cell'] : $field['label'];
		$problem = isset( self::$problems[ $key ] ) ? self::$problems[ $key ] : false;
		if ( $problem ) { $classes[] = 'has-error'; }
		$search_text = strtolower( $field['label'] . ' ' . $field['desc'] . ' ' . implode( ' ', $field['keywords'] ) . ' ' . $key );
		?>
		<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" id="ecst-<?php echo esc_attr( $key ); ?>" data-key="<?php echo esc_attr( $key ); ?>" data-type="<?php echo esc_attr( $field['type'] ); ?>" data-mode="<?php echo esc_attr( $mode ); ?>" data-label="<?php echo esc_attr( $field['label'] ); ?>" data-search="<?php echo esc_attr( $search_text ); ?>"<?php if ( '' !== $field['parent'] ) : ?> data-parent="<?php echo esc_attr( $field['parent'] ); ?>" data-show-when="<?php echo esc_attr( implode( '|', (array) $field['show_when'] ) ); ?>"<?php endif; ?><?php if ( $hidden ) : ?> hidden<?php endif; ?>>
			<?php if ( 'html' === $field['type'] ) : ?>
				<div class="ecst-row-html"><?php if ( is_callable( $field['render'] ) ) { call_user_func( $field['render'], $field, $page ); } ?></div>
			<?php else : ?>
				<?php if ( 'toggle' === $field['type'] ) : ?><span class="ecst-bar" aria-hidden="true"></span><?php endif; ?>
				<div class="ecst-row-text">
					<label class="ecst-label" for="ecst_f_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $shown_label ); ?><?php if ( '' !== $field['help'] ) : ?> <span class="ecst-help" title="<?php echo esc_attr( $field['help'] ); ?>" tabindex="0">ⓘ</span><?php endif; ?></label>
					<?php if ( '' !== $field['desc'] && ! $cell ) : ?><span class="ecst-row-desc"><?php echo esc_html( $field['desc'] ); ?></span><?php endif; ?>
					<span class="ecst-row-msg<?php echo $problem ? ' is-error' : ''; ?>" id="ecst_msg_<?php echo esc_attr( $key ); ?>"<?php echo $problem ? '' : ' hidden'; ?>><?php if ( $problem ) { echo esc_html( $problem['text'] ); } ?></span>
				</div>
				<div class="ecst-row-control">
					<span class="ecst-state" id="ecst_state_<?php echo esc_attr( $key ); ?>"></span>
					<?php if ( 'toggle' === $field['type'] && ! $locked ) : ?><span class="ecst-onoff"><?php echo esc_html( $value ? __( 'On', 'wp-easycart' ) : __( 'Off', 'wp-easycart' ) ); ?></span><?php endif; ?>
					<?php if ( $locked ) : ?>
						<?php self::print_lock_button( $key, self::lock_source( $field, $section, $page ) ); ?>
						<?php if ( 'toggle' === $field['type'] ) : ?><span class="ecst-toggle is-disabled" aria-hidden="true"></span><?php endif; ?>
					<?php else : ?>
						<?php self::render_control( $field, $value ); ?>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * A row is hidden when its parent's value does not match show_when, or when
	 * any ancestor is hidden ( a grandchild must not show while the grandparent
	 * is off ). Walks up at most 8 levels to be safe against cycles.
	 */
	private static function is_hidden_by_parents( $page, $field ) {
		$depth = 0;
		while ( '' !== $field['parent'] && $depth < 8 ) {
			$parent = wp_easycart_admin_settings_registry::field( $page['slug'], $field['parent'] );
			if ( ! $parent ) {
				return false;
			}
			$parent_value = (string) wp_easycart_admin_settings_registry::value( $parent );
			if ( ! in_array( $parent_value, array_map( 'strval', (array) $field['show_when'] ), true ) ) {
				return true;
			}
			$field = $parent;
			$depth++;
		}
		return false;
	}

	/** One removable chip in a picker box. */
	private static function print_chip( $value, $label, $hint = '' ) {
		?>
		<span class="ecst-chip" data-value="<?php echo esc_attr( $value ); ?>"><span class="ecst-chip-name"><?php echo esc_html( $label ); ?></span><?php if ( '' !== $hint ) : ?><span class="ecst-chip-hint"><?php echo esc_html( $hint ); ?></span><?php endif; ?><button type="button" class="ecst-chip-x" aria-label="<?php /* translators: %s: option name */ echo esc_attr( sprintf( __( 'Remove %s', 'wp-easycart' ), $label ) ); ?>">×</button></span>
		<?php
	}

	/**
	 * Search-as-you-type picker for lists too long to print ( thousands of categories,
	 * every WordPress page ): only the chosen values are rendered as chips; typing asks
	 * ecv2_settings_option_search for matches. $max = 1 makes it a single-value control
	 * ( a 'select' with a 'search_callback' ). The hidden .ecst-input carries the joined
	 * value like every other picker, so batch save, autosave and discard are unchanged.
	 *
	 * @since 6.0.0
	 */
	private static function render_remote_picker( $field, $chosen, $sep, $max = 0 ) {
		$key     = $field['key'];
		$menu_id = 'ecst_pm_' . $key;
		$known   = wp_easycart_admin_settings_registry::labels( $field, $chosen );
		$placeholder = '' !== $field['placeholder'] ? $field['placeholder'] : __( 'Type to search…', 'wp-easycart' );
		?>
		<div class="ecst-picker is-remote<?php echo 1 === $max ? ' is-single' : ''; ?>" data-sep="<?php echo esc_attr( $sep ); ?>" data-exclusive="<?php echo esc_attr( implode( '|', (array) $field['exclusive'] ) ); ?>" data-max="<?php echo (int) $max; ?>" data-limit="<?php echo (int) wp_easycart_admin_settings_registry::SEARCH_LIMIT; ?>">
			<input type="hidden" class="ecst-input" data-key="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( implode( $sep, array_keys( $known ) ) ); ?>" />
			<div class="ecst-picker-box">
				<span class="ecst-picker-chips">
					<?php foreach ( $known as $row ) { self::print_chip( $row['value'], $row['label'], $row['hint'] ); } ?>
				</span>
				<input type="text" id="ecst_f_<?php echo esc_attr( $key ); ?>" class="ecst-picker-search" placeholder="<?php echo esc_attr( $placeholder ); ?>" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="<?php echo esc_attr( $menu_id ); ?>" />
			</div>
			<ul class="ecst-picker-menu" id="<?php echo esc_attr( $menu_id ); ?>" role="listbox"<?php echo 1 === $max ? '' : ' aria-multiselectable="true"'; ?> aria-label="<?php echo esc_attr( $field['label'] ); ?>" hidden>
				<li class="ecst-picker-status" role="presentation" hidden><?php esc_html_e( 'Searching…', 'wp-easycart' ); ?></li>
				<li class="ecst-picker-empty" role="presentation" hidden><?php esc_html_e( 'No matches', 'wp-easycart' ); ?></li>
			</ul>
			<?php if ( 1 !== $max ) : ?>
				<div class="ecst-picker-foot">
					<span class="ecst-picker-count" data-total="0"><?php
						/* translators: %d: number chosen */
						echo esc_html( $known ? sprintf( __( '%d selected', 'wp-easycart' ), count( $known ) ) : __( 'None selected', 'wp-easycart' ) );
					?></span>
					<button type="button" class="ecst-link ecst-picker-clear"<?php echo $known ? '' : ' hidden'; ?>><?php esc_html_e( 'Clear all', 'wp-easycart' ); ?></button>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Long multiselect: chosen values as removable chips, plus a search box that
	 * filters a listbox of every option. The hidden .ecst-input carries the joined
	 * value exactly like the pill version, so saving and discard are unchanged.
	 *
	 * @since 6.0.0
	 */
	private static function render_picker( $field, $chosen, $sep, $all ) {
		$key     = $field['key'];
		$menu_id = 'ecst_pm_' . $key;
		$hints   = wp_easycart_admin_settings_registry::option_hints( $field );
		$counts  = array_count_values( array_map( 'strtolower', array_map( 'strval', array_values( $all ) ) ) );
		$options = array();
		foreach ( $all as $opt_value => $opt_label ) {
			$opt_value = (string) $opt_value;
			$hint      = isset( $hints[ $opt_value ] ) ? (string) $hints[ $opt_value ] : '';
			if ( '' === $hint && $counts[ strtolower( (string) $opt_label ) ] > 1 ) {
				/* translators: %s: option id, shown to tell apart options that share a name */
				$hint = sprintf( __( 'ID %s', 'wp-easycart' ), $opt_value );
			}
			$options[] = array(
				'value' => $opt_value,
				'label' => (string) $opt_label,
				'hint'  => $hint,
				'on'    => in_array( $opt_value, $chosen, true ),
			);
		}
		$chosen_count = count( wp_list_filter( $options, array( 'on' => true ) ) );
		$placeholder  = '' !== $field['placeholder'] ? $field['placeholder'] : __( 'Search to add…', 'wp-easycart' );
		?>
		<div class="ecst-picker" data-sep="<?php echo esc_attr( $sep ); ?>" data-exclusive="<?php echo esc_attr( implode( '|', (array) $field['exclusive'] ) ); ?>">
			<input type="hidden" class="ecst-input" data-key="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( implode( $sep, wp_list_pluck( wp_list_filter( $options, array( 'on' => true ) ), 'value' ) ) ); ?>" />
			<div class="ecst-picker-box">
				<span class="ecst-picker-chips">
					<?php foreach ( $options as $opt ) { if ( $opt['on'] ) { self::print_chip( $opt['value'], $opt['label'], $opt['hint'] ); } } ?>
				</span>
				<input type="text" id="ecst_f_<?php echo esc_attr( $key ); ?>" class="ecst-picker-search" placeholder="<?php echo esc_attr( $placeholder ); ?>" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="<?php echo esc_attr( $menu_id ); ?>" />
			</div>
			<ul class="ecst-picker-menu" id="<?php echo esc_attr( $menu_id ); ?>" role="listbox" aria-multiselectable="true" aria-label="<?php echo esc_attr( $field['label'] ); ?>" hidden>
				<?php foreach ( $options as $i => $opt ) : ?>
					<li class="ecst-picker-opt<?php echo $opt['on'] ? ' is-on' : ''; ?>" id="<?php echo esc_attr( $menu_id . '_' . $i ); ?>" role="option" aria-selected="<?php echo $opt['on'] ? 'true' : 'false'; ?>" data-value="<?php echo esc_attr( $opt['value'] ); ?>" data-search="<?php echo esc_attr( strtolower( $opt['label'] . ' ' . $opt['hint'] ) ); ?>"><span class="ecst-picker-check" aria-hidden="true"></span><span class="ecst-picker-name"><?php echo esc_html( $opt['label'] ); ?></span><?php if ( '' !== $opt['hint'] ) : ?><span class="ecst-picker-hint"><?php echo esc_html( $opt['hint'] ); ?></span><?php endif; ?></li>
				<?php endforeach; ?>
				<li class="ecst-picker-empty" role="presentation" hidden><?php esc_html_e( 'No matches', 'wp-easycart' ); ?></li>
			</ul>
			<div class="ecst-picker-foot">
				<span class="ecst-picker-count" data-total="<?php echo (int) count( $options ); ?>"><?php
					/* translators: 1: number chosen, 2: number available */
					echo esc_html( $chosen_count ? sprintf( __( '%1$d of %2$d selected', 'wp-easycart' ), $chosen_count, count( $options ) ) : __( 'None selected', 'wp-easycart' ) );
				?></span>
				<button type="button" class="ecst-link ecst-picker-clear"<?php echo $chosen_count ? '' : ' hidden'; ?>><?php esc_html_e( 'Clear all', 'wp-easycart' ); ?></button>
			</div>
		</div>
		<?php
	}

	/**
	 * List editor for key=value entries ( e.g. EUR=0.92 ): one row per entry with
	 * remove buttons and an add button. The hidden .ecst-input carries the joined
	 * string, so saving, validation and discard work like a text field.
	 *
	 * @since 6.0.0
	 */
	private static function render_pairs( $field, $value ) {
		$key  = $field['key'];
		$pair = $field['pair'];
		$sep  = (string) $field['separator'];
		$rows = array();
		foreach ( preg_split( '/[\r\n' . preg_quote( $sep, '/' ) . ']+/', (string) $value ) as $entry ) {
			$entry = trim( $entry );
			if ( '' === $entry ) {
				continue;
			}
			$parts  = explode( $pair['join'], $entry, 2 );
			$rows[] = array( trim( $parts[0] ), isset( $parts[1] ) ? trim( $parts[1] ) : '' );
		}
		$print_row = function ( $k, $v ) use ( $pair ) {
			?>
			<li class="ecst-pair">
				<input type="text" class="ecv2-input ecst-pair-k" value="<?php echo esc_attr( $k ); ?>" placeholder="<?php echo esc_attr( $pair['key']['placeholder'] ); ?>" aria-label="<?php echo esc_attr( $pair['key']['label'] ); ?>"<?php if ( $pair['key']['maxlength'] ) : ?> maxlength="<?php echo (int) $pair['key']['maxlength']; ?>"<?php endif; ?><?php if ( $pair['key']['upper'] ) : ?> data-upper="1"<?php endif; ?> autocomplete="off" />
				<span class="ecst-pair-join" aria-hidden="true"><?php echo esc_html( $pair['join'] ); ?></span>
				<input type="text" class="ecv2-input ecst-pair-v" value="<?php echo esc_attr( $v ); ?>" placeholder="<?php echo esc_attr( $pair['value']['placeholder'] ); ?>" aria-label="<?php echo esc_attr( $pair['value']['label'] ); ?>" inputmode="<?php echo esc_attr( $pair['value']['inputmode'] ); ?>" autocomplete="off" />
				<button type="button" class="ecst-pair-x" aria-label="<?php esc_attr_e( 'Remove', 'wp-easycart' ); ?>" title="<?php esc_attr_e( 'Remove', 'wp-easycart' ); ?>">×</button>
			</li>
			<?php
		};
		?>
		<div class="ecst-pairs" data-sep="<?php echo esc_attr( $sep ); ?>" data-join="<?php echo esc_attr( $pair['join'] ); ?>">
			<input type="hidden" class="ecst-input" data-key="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" />
			<?php if ( '' !== $pair['key']['label'] || '' !== $pair['value']['label'] ) : ?>
				<div class="ecst-pairs-head" aria-hidden="true"><span><?php echo esc_html( $pair['key']['label'] ); ?></span><span></span><span><?php echo esc_html( $pair['value']['label'] ); ?></span><span></span></div>
			<?php endif; ?>
			<ul class="ecst-pairs-list">
				<?php foreach ( $rows as $row ) { $print_row( $row[0], $row[1] ); } ?>
			</ul>
			<template class="ecst-pair-tpl"><?php $print_row( '', '' ); ?></template>
			<button type="button" class="ecst-link ecst-pairs-add">+ <?php echo esc_html( '' !== $pair['add'] ? $pair['add'] : __( 'Add', 'wp-easycart' ) ); ?></button>
		</div>
		<?php
	}

	private static function render_control( $field, $value ) {
		$key = $field['key'];
		$id  = 'ecst_f_' . $key;
		switch ( $field['type'] ) {
			case 'toggle':
				?>
				<label class="ecst-toggle<?php echo $value ? ' is-on' : ''; ?>" for="<?php echo esc_attr( $id ); ?>">
					<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" class="ecst-input" data-key="<?php echo esc_attr( $key ); ?>" value="1"<?php checked( (bool) $value ); ?> />
					<span class="ecst-toggle-track"><span class="ecst-toggle-knob"></span></span>
				</label>
				<?php
				break;
			case 'select':
				if ( wp_easycart_admin_settings_registry::is_remote( $field ) ) {
					/* One value found by search ( e.g. a WordPress page ): never prints the list. */
					self::render_remote_picker( $field, array( (string) $value ), ',', 1 );
					break;
				}
				?>
				<select id="<?php echo esc_attr( $id ); ?>" class="ecv2-select ecst-input" data-key="<?php echo esc_attr( $key ); ?>">
					<?php foreach ( wp_easycart_admin_settings_registry::options( $field ) as $opt_value => $opt_label ) : ?>
						<option value="<?php echo esc_attr( $opt_value ); ?>"<?php selected( (string) $value, (string) $opt_value ); ?>><?php echo esc_html( $opt_label ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php
				break;
			case 'pills':
				?>
				<div class="ecst-pills" role="radiogroup" id="<?php echo esc_attr( $id ); ?>">
					<?php foreach ( wp_easycart_admin_settings_registry::options( $field ) as $opt_value => $opt_label ) : ?>
						<label class="ecst-pill<?php echo ( (string) $value === (string) $opt_value ) ? ' is-on' : ''; ?>"><input type="radio" name="<?php echo esc_attr( $id ); ?>" class="ecst-input" data-key="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $opt_value ); ?>"<?php checked( (string) $value, (string) $opt_value ); ?> /><?php echo esc_html( $opt_label ); ?></label>
					<?php endforeach; ?>
				</div>
				<?php
				break;
			case 'multiselect':
				$sep    = ( 'array' === $field['separator'] ) ? ',' : $field['separator'];
				$chosen = is_array( $value ) ? array_map( 'strval', $value ) : array_map( 'trim', explode( $sep, (string) $value ) );
				/* A remote row never resolves its option list; everything else resolves it once here. */
				$all     = wp_easycart_admin_settings_registry::is_remote( $field ) ? array() : wp_easycart_admin_settings_registry::options( $field );
				$display = wp_easycart_admin_settings_registry::multiselect_display( $field, $all );
				if ( 'remote' === $display ) {
					self::render_remote_picker( $field, $chosen, $sep );
					break;
				}
				if ( 'picker' === $display ) {
					self::render_picker( $field, $chosen, $sep, $all );
					break;
				}
				?>
				<div class="ecst-pills ecst-multi" id="<?php echo esc_attr( $id ); ?>" data-sep="<?php echo esc_attr( $sep ); ?>" data-exclusive="<?php echo esc_attr( implode( '|', (array) $field['exclusive'] ) ); ?>">
					<input type="hidden" class="ecst-input" data-key="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( implode( $sep, $chosen ) ); ?>" />
					<?php foreach ( $all as $opt_value => $opt_label ) : ?>
						<?php $on = in_array( (string) $opt_value, $chosen, true ); ?>
						<label class="ecst-pill<?php echo $on ? ' is-on' : ''; ?>"><input type="checkbox" class="ecst-multi-opt" value="<?php echo esc_attr( $opt_value ); ?>"<?php checked( $on ); ?> /><?php echo esc_html( $opt_label ); ?></label>
					<?php endforeach; ?>
				</div>
				<?php /* 6.0.2: these pills look like the switches around them, which save at once; they wait for Save changes. */ ?>
				<span class="ecst-multi-hint"><?php esc_html_e( 'Saves with Save changes.', 'wp-easycart' ); ?></span>
				<?php
				break;
			case 'pairs':
				self::render_pairs( $field, $value );
				break;
			case 'textarea':
				?>
				<textarea id="<?php echo esc_attr( $id ); ?>" class="ecv2-input ecst-input ecst-textarea" data-key="<?php echo esc_attr( $key ); ?>" rows="<?php echo (int) $field['rows']; ?>" placeholder="<?php echo esc_attr( $field['placeholder'] ); ?>"><?php echo esc_textarea( (string) $value ); ?></textarea>
				<?php
				break;
			case 'color':
				?>
				<span class="ecst-color"><input type="color" id="<?php echo esc_attr( $id ); ?>" class="ecst-input ecst-color-pick" data-key="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( '' !== (string) $value ? $value : '#ffffff' ); ?>" /><input type="text" class="ecv2-input ecst-color-hex" value="<?php echo esc_attr( (string) $value ); ?>" placeholder="#000000" aria-label="<?php echo esc_attr( $field['label'] ); ?>" /></span>
				<?php
				break;
			case 'number':
				?>
				<span class="ecst-in<?php echo '' !== $field['prefix'] ? ' has-prefix' : ''; ?><?php echo '' !== $field['unit'] ? ' has-unit' : ''; ?>">
					<?php if ( '' !== $field['prefix'] ) : ?><span class="ecst-affix"><?php echo esc_html( $field['prefix'] ); ?></span><?php endif; ?>
					<input type="number" id="<?php echo esc_attr( $id ); ?>" class="ecv2-input ecst-input ecst-number" data-key="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" placeholder="<?php echo esc_attr( $field['placeholder'] ); ?>"<?php if ( null !== $field['min'] ) : ?> min="<?php echo esc_attr( $field['min'] ); ?>"<?php endif; ?><?php if ( null !== $field['max'] ) : ?> max="<?php echo esc_attr( $field['max'] ); ?>"<?php endif; ?><?php if ( null !== $field['step'] ) : ?> step="<?php echo esc_attr( $field['step'] ); ?>"<?php endif; ?> />
					<?php if ( '' !== $field['unit'] ) : ?><span class="ecst-affix ecst-unit"><?php echo esc_html( $field['unit'] ); ?></span><?php endif; ?>
				</span>
				<?php
				break;
			default: // text, url, email, password
				$input_type = in_array( $field['type'], array( 'url', 'email', 'password' ), true ) ? $field['type'] : 'text';
				?>
				<span class="ecst-in<?php echo '' !== $field['prefix'] ? ' has-prefix' : ''; ?><?php echo '' !== $field['unit'] ? ' has-unit' : ''; ?>">
					<?php if ( '' !== $field['prefix'] ) : ?><span class="ecst-affix"><?php echo esc_html( $field['prefix'] ); ?></span><?php endif; ?>
					<input type="<?php echo esc_attr( $input_type ); ?>" id="<?php echo esc_attr( $id ); ?>" class="ecv2-input ecst-input" data-key="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" placeholder="<?php echo esc_attr( $field['placeholder'] ); ?>" autocomplete="off"<?php if ( ! empty( $field['suggestions'] ) ) : ?> list="<?php echo esc_attr( $id . '_list' ); ?>"<?php endif; ?> />
					<?php if ( '' !== $field['unit'] ) : ?><span class="ecst-affix ecst-unit"><?php echo esc_html( $field['unit'] ); ?></span><?php endif; ?>
				</span>
				<?php if ( ! empty( $field['suggestions'] ) ) : ?>
					<datalist id="<?php echo esc_attr( $id . '_list' ); ?>">
						<?php foreach ( (array) $field['suggestions'] as $sug_value => $sug_label ) : ?>
							<option value="<?php echo esc_attr( $sug_value ); ?>"><?php echo esc_html( $sug_label ); ?></option>
						<?php endforeach; ?>
					</datalist>
				<?php endif; ?>
				<?php if ( ! empty( $field['attach'] ) && 'page_picker' === $field['attach'] && wp_easycart_admin_settings_registry::is_remote( $field ) ) { self::render_attach_picker( $field, $value ); } ?>
				<?php /* 6.0.1: a policy URL can start from a draft page written here. */ ?>
				<?php if ( ! empty( $field['create_page'] ) ) : ?>
				<span class="ecst-newpage">
					<button type="button" class="ecv2-btn ecv2-btn-sm ecst-newpage-btn" data-target="<?php echo esc_attr( $id ); ?>" data-type="<?php echo esc_attr( $field['create_page'] ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> <?php esc_html_e( 'Create a draft page', 'wp-easycart' ); ?></button>
					<span class="ecst-newpage-done" hidden></span>
				</span>
				<?php endif; ?>
				<?php /* 6.0.1: an image setting can pick from the Media Library instead of asking for a pasted URL. */ ?>
				<?php if ( ! empty( $field['media'] ) ) : ?>
				<span class="ecst-media" data-key="<?php echo esc_attr( $key ); ?>">
					<button type="button" class="ecv2-btn ecv2-btn-sm ecst-media-pick" data-target="<?php echo esc_attr( $id ); ?>" data-title="<?php esc_attr_e( 'Choose an image', 'wp-easycart' ); ?>" data-button="<?php esc_attr_e( 'Use this image', 'wp-easycart' ); ?>"><span class="dashicons dashicons-format-image" aria-hidden="true"></span> <?php esc_html_e( 'Choose image', 'wp-easycart' ); ?></button>
					<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-ghost ecst-media-clear" data-target="<?php echo esc_attr( $id ); ?>"<?php echo '' === (string) $value ? ' hidden' : ''; ?>><?php esc_html_e( 'Remove', 'wp-easycart' ); ?></button>
					<span class="ecst-media-preview"<?php echo '' === (string) $value ? ' hidden' : ''; ?>><img src="<?php echo esc_url( (string) $value ); ?>" alt="" /></span>
				</span>
				<?php endif; ?>
				<?php
		}
	}

	/**
	 * Page picker attached to a URL field ( 'attach' => 'page_picker' with a 'search_callback' ):
	 * the stored value stays the typed URL, and picking a page or post from the search
	 * writes its permalink into the field. The chip names the page the URL currently
	 * resolves to ( 'validate_callback' answers for the stored value ) and disappears as
	 * soon as the URL is edited by hand. Unlike the other pickers there is no hidden
	 * .ecst-input here: the URL input is the field's value.
	 *
	 * @since 6.0.0
	 */
	private static function render_attach_picker( $field, $value ) {
		$key         = $field['key'];
		$menu_id     = 'ecst_pm_' . $key;
		$known       = wp_easycart_admin_settings_registry::labels( $field, array( (string) $value ) );
		$placeholder = ! empty( $field['attach_placeholder'] ) ? $field['attach_placeholder'] : __( 'Search pages and posts…', 'wp-easycart' );
		?>
		<div class="ecst-picker is-remote is-single is-attach" data-sep="," data-exclusive="" data-max="1" data-limit="<?php echo (int) wp_easycart_admin_settings_registry::SEARCH_LIMIT; ?>">
			<div class="ecst-picker-box">
				<span class="ecst-picker-chips">
					<?php foreach ( $known as $row ) { self::print_chip( $row['value'], $row['label'], $row['hint'] ); } ?>
				</span>
				<input type="text" id="<?php echo esc_attr( 'ecst_a_' . $key ); ?>" class="ecst-picker-search" placeholder="<?php echo esc_attr( $placeholder ); ?>" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="<?php echo esc_attr( $menu_id ); ?>" aria-label="<?php echo esc_attr( $placeholder ); ?>" />
			</div>
			<ul class="ecst-picker-menu" id="<?php echo esc_attr( $menu_id ); ?>" role="listbox" aria-label="<?php echo esc_attr( $field['label'] ); ?>" hidden>
				<li class="ecst-picker-status" role="presentation" hidden><?php esc_html_e( 'Searching…', 'wp-easycart' ); ?></li>
				<li class="ecst-picker-empty" role="presentation" hidden><?php esc_html_e( 'No matches', 'wp-easycart' ); ?></li>
			</ul>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* AJAX                                                                */
	/* ------------------------------------------------------------------ */

	/** POST page, changes = JSON { key: value }. Saves every valid key; reports per-key errors and warnings. */
	/**
	 * Write one setting the way a save does: the option, then the field's own save side effects ( on_save ), then
	 * wp_easycart_settings_saved. The value must already be clean ( sanitized, or a value this engine saved before: the settings
	 * history's Undo puts one back through here ).
	 *
	 * @since 6.0.7
	 * @param string     $slug  Settings page slug.
	 * @param string     $key   Setting key.
	 * @param mixed      $value Clean value.
	 * @param array|null $field The field, when the caller has it.
	 * @return true|WP_Error
	 */
	public static function apply_value( $slug, $key, $value, $field = null ) {
		if ( null === $field ) {
			$field = wp_easycart_admin_settings_registry::field( $slug, $key );
		}
		if ( ! $field || 'html' === $field['type'] ) {
			return new WP_Error( 'unknown', __( 'This setting cannot be saved from here.', 'wp-easycart' ) );
		}
		$old = get_option( $key );
		update_option( $key, $value );
		if ( is_callable( $field['on_save'] ) ) {
			call_user_func( $field['on_save'], $value, $old, $field );
		}
		do_action( 'wp_easycart_settings_saved', $key, $value, $old, $slug );
		return true;
	}

	/**
	 * Rows of a declared settings page drawn inside another screen ( 6.0.7: a setup page's Fine-tune ), saved by the same script
	 * and AJAX as the page itself. One embed per screen ( the script binds #ecst ). Rows keep their locks, children and drawers'
	 * inline parts; a row whose key the page does not declare is skipped.
	 *
	 * @since 6.0.7
	 * @param string $slug Settings page slug.
	 * @param array  $keys Setting keys, in the order to draw them.
	 * @param array  $args source ( setup-<area>: saves are listed under it in the settings history ), empty ( text when no row is drawn ),
	 *                     groups ( 6.0.7: rows for some stores only, each a closed box above the rows: id, title, text, state, tone ok | warn |
	 *                     off | plan, open, keys, actions ( a section whose actions the box shows ) ), groups_head and rows_head ( markup the
	 *                     caller escaped, printed above the boxes and above the rows ).
	 * @return int Rows drawn.
	 */
	public static function render_embedded( $slug, $keys, $args = array() ) {
		$page = wp_easycart_admin_settings_registry::page( $slug );
		if ( ! $page ) {
			return 0;
		}
		$args        = wp_parse_args( (array) $args, array( 'source' => '', 'empty' => '', 'groups' => array(), 'groups_head' => '', 'rows_head' => '' ) );
		$page_locked = wp_easycart_admin_settings_registry::is_locked( $page );
		self::$problems = self::page_problems( $page );
		$rows = array();
		foreach ( (array) $keys as $key ) {
			$section = self::section_of( $page, $key );
			if ( $section ) {
				$rows[] = array( $section, $section['fields'][ $key ] );
			}
		}
		/* 6.0.7: a deep link ( &highlight=<key> ) to a row in a box under the page opens the box and points the row out. */
		$highlight = ( ! wp_doing_ajax() && isset( $_GET['highlight'] ) ) ? sanitize_key( wp_unslash( $_GET['highlight'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only deep link into the page.
		?>
		<div class="ecst-wrap ecst-embed" id="ecst" data-page="<?php echo esc_attr( $page['slug'] ); ?>" data-highlight="<?php echo esc_attr( $highlight ); ?>" data-upsell="<?php echo esc_attr( $page['upsell'] ); ?>" data-source="<?php echo esc_attr( sanitize_key( (string) $args['source'] ) ); ?>">
			<span class="ecst-status" id="ecst_status" hidden></span>
			<div class="ecst-embed-body">
			<?php self::render_embedded_groups( $page, (array) $args['groups'], (string) $args['groups_head'], $page_locked ); ?>
			<?php echo (string) $args['rows_head']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup the caller escaped. ?>
			<?php if ( ! $rows && '' !== (string) $args['empty'] ) : ?>
				<p class="ecst-desc"><?php echo esc_html( $args['empty'] ); ?></p>
			<?php endif; ?>
			<div class="ecst-rows ecst-rows-fine">
				<?php foreach ( $rows as $pair ) : ?>
					<?php self::render_row( $page, $pair[0], $pair[1], $page_locked || wp_easycart_admin_settings_registry::is_locked( $pair[0] ) ); ?>
				<?php endforeach; ?>
			</div>
			</div>
			<div class="ecst-savebar ecst-savebar-embed" id="ecst_savebar" hidden>
				<b id="ecst_savebar_count"></b>
				<span class="ecst-savebar-names" id="ecst_savebar_names"></span>
				<span class="ecst-grow"></span>
				<button type="button" class="ecv2-btn ecst-btn-ghost" id="ecst_discard"><?php esc_html_e( 'Discard', 'wp-easycart' ); ?></button>
				<button type="button" class="ecv2-btn ecv2-btn-primary" id="ecst_save"><?php esc_html_e( 'Save changes', 'wp-easycart' ); ?></button>
			</div>
		</div>
		<?php
		return count( $rows );
	}

	/**
	 * The boxes of an embed's groups ( render_embedded() 'groups' ): rows for some stores only, one closed box each, open when the
	 * caller says the group applies ( 6.0.7: Store setup › Checkout's withdrawal button, pickup times and text messages ).
	 *
	 * @param array  $page        Page declaration.
	 * @param array  $groups      Groups.
	 * @param string $head        Markup above the boxes ( escaped by the caller ).
	 * @param bool   $page_locked Whether the page is locked.
	 */
	private static function render_embedded_groups( $page, $groups, $head, $page_locked ) {
		if ( ! $groups ) {
			return;
		}
		/* 6.0.7: a group may be a side drawer ( 'drawer' => true: Carriers & labels' carrier details ), a <dialog> inside the embed, so the
		   settings engine's listeners on #ecst reach its rows; a button with data-ecsu-open="ecst_group_<id>" opens it. Drawers alone draw
		   no heading. */
		$drawers_only = true;
		foreach ( $groups as $group ) {
			if ( empty( $group['drawer'] ) ) {
				$drawers_only = false;
			}
		}
		echo '<div class="ecst-embed-groups' . ( $drawers_only ? ' is-drawers' : '' ) . '">' . ( $drawers_only ? '' : $head ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup the caller escaped.
		foreach ( $groups as $group ) {
			$group = wp_parse_args(
				(array) $group,
				array(
					'id'      => '',
					'title'   => '',
					'text'    => '',
					'state'   => '',
					'tone'    => 'off',
					'open'    => false,
					'keys'     => array(),
					'actions'  => '',
					'drawer'   => false,
					'sections' => array(),
					'skip'     => array(),
				)
			);
			$id = sanitize_key( (string) $group['id'] );
			if ( $group['drawer'] ) {
				self::render_embedded_drawer( $page, $group, $id, $page_locked );
				continue;
			}
			echo '<details class="ecst-embed-group" id="ecst_group_' . esc_attr( $id ) . '" data-group="' . esc_attr( $id ) . '"' . ( $group['open'] ? ' open' : '' ) . '>';
			echo '<summary class="ecst-embed-group-head"><span class="ecst-embed-group-text"><b>' . esc_html( $group['title'] ) . '</b>' . ( '' !== (string) $group['text'] ? '<span>' . esc_html( $group['text'] ) . '</span>' : '' ) . '</span>';
			if ( '' !== (string) $group['state'] ) {
				echo '<span class="ecst-embed-group-state is-' . esc_attr( sanitize_key( (string) $group['tone'] ) ) . '">' . esc_html( $group['state'] ) . '</span>';
			}
			echo '<span class="ecst-embed-group-chev" aria-hidden="true"></span></summary>';
			/* 6.0.7 ( Settings › Email marketing ): whole declared sections in one box, each as the declared page draws it: every row ( none
			   behind advanced ), the section's own panel ( 'render', e.g. WP EasyCart PRO's connection status ) and its actions. */
			foreach ( (array) $group['sections'] as $section_key ) {
				if ( ! isset( $page['sections'][ $section_key ] ) ) {
					continue;
				}
				$section        = $page['sections'][ $section_key ];
				$section_locked = $page_locked || wp_easycart_admin_settings_registry::is_locked( $section );
				echo '<div class="ecst-group-section" data-section="' . esc_attr( $section_key ) . '">';
				/* A section named as its box needs no heading of its own. */
				if ( (string) $section['title'] !== (string) $group['title'] ) {
					echo '<h3 class="ecst-group-section-title">' . esc_html( $section['title'] ) . '</h3>';
				}
				echo '<div class="ecst-rows ecst-group-rows">';
				foreach ( (array) $section['fields'] as $field_key => $field ) {
					/* A row the page's own card draws ( 'skip' ) is not drawn twice. */
					if ( in_array( (string) $field_key, (array) $group['skip'], true ) ) {
						continue;
					}
					self::render_row( $page, $section, $field, $section_locked );
				}
				echo '</div>';
				if ( isset( $section['render'] ) && is_callable( $section['render'] ) ) {
					echo '<div class="ecst-custom">';
					call_user_func( $section['render'], $page, $section );
					echo '</div>';
				}
				if ( ! empty( $section['actions'] ) ) {
					self::render_actions( $page, $section, $section_locked, '' );
				}
				echo '</div>';
			}
			echo '<div class="ecst-rows ecst-group-rows">';
			foreach ( (array) $group['keys'] as $key ) {
				$section = self::section_of( $page, $key );
				if ( $section ) {
					self::render_row( $page, $section, $section['fields'][ $key ], $page_locked || wp_easycart_admin_settings_registry::is_locked( $section ) );
				}
			}
			echo '</div>';
			if ( '' !== (string) $group['actions'] && isset( $page['sections'][ $group['actions'] ] ) ) {
				$section = $page['sections'][ $group['actions'] ];
				if ( ! empty( $section['actions'] ) ) {
					self::render_actions( $page, $section, $page_locked || wp_easycart_admin_settings_registry::is_locked( $section ), '' );
				}
			}
			echo '</details>';
		}
		echo '</div>';
	}

	/**
	 * One embed group drawn as a side drawer ( render_embedded_groups() ).
	 *
	 * @param array  $page        Page declaration.
	 * @param array  $group       Group.
	 * @param string $id          Its id.
	 * @param bool   $page_locked Whether the page is locked.
	 */
	private static function render_embedded_drawer( $page, $group, $id, $page_locked ) {
		$locked = $page_locked;
		echo '<dialog class="ecsu-dialog ecst-embed-drawer" id="ecst_group_' . esc_attr( $id ) . '" data-group="' . esc_attr( $id ) . '" aria-labelledby="ecst_group_' . esc_attr( $id ) . '_title">';
		echo '<div class="ecsu-dialog-head"><h2 id="ecst_group_' . esc_attr( $id ) . '_title">' . esc_html( $group['title'] ) . '</h2>';
		if ( '' !== (string) $group['state'] ) {
			echo '<span class="ecst-embed-group-state is-' . esc_attr( sanitize_key( (string) $group['tone'] ) ) . '">' . esc_html( $group['state'] ) . '</span>';
		}
		echo '<button type="button" class="ecsu-dialog-x" data-ecst-drawer-close aria-label="' . esc_attr__( 'Close', 'wp-easycart' ) . '">&times;</button></div>';
		echo '<div class="ecsu-dialog-body">';
		if ( '' !== (string) $group['text'] ) {
			echo '<p class="ecsu-dialog-intro">' . esc_html( $group['text'] ) . '</p>';
		}
		echo '<div class="ecst-rows ecst-group-rows">';
		foreach ( (array) $group['keys'] as $key ) {
			$section = self::section_of( $page, $key );
			if ( $section ) {
				$row_locked = $page_locked || wp_easycart_admin_settings_registry::is_locked( $section );
				$locked     = $locked || $row_locked;
				self::render_row( $page, $section, $section['fields'][ $key ], $row_locked );
			}
		}
		echo '</div>';
		if ( '' !== (string) $group['actions'] && isset( $page['sections'][ $group['actions'] ] ) ) {
			$section = $page['sections'][ $group['actions'] ];
			if ( ! empty( $section['actions'] ) ) {
				self::render_actions( $page, $section, $page_locked || wp_easycart_admin_settings_registry::is_locked( $section ), '' );
			}
		}
		echo '</div>';
		echo '<div class="ecsu-dialog-foot ecst-embed-drawer-foot"><button type="button" class="ecv2-btn ecst-btn-ghost" data-ecst-drawer-close>' . esc_html__( 'Done', 'wp-easycart' ) . '</button>';
		if ( ! $locked ) {
			echo '<button type="button" class="ecv2-btn ecv2-btn-primary" data-ecst-drawer-save>' . esc_html__( 'Save changes', 'wp-easycart' ) . '</button>';
		}
		echo '</div></dialog>';
	}
	public static function ajax_save() {
		ecv2_settings_guard();
		$slug = isset( $_POST['page'] ) ? sanitize_key( wp_unslash( $_POST['page'] ) ) : '';
		$page = wp_easycart_admin_settings_registry::page( $slug );
		if ( ! $page ) {
			wp_send_json_error( array( 'message' => __( 'Unknown settings page.', 'wp-easycart' ) ) );
		}
		$changes = isset( $_POST['changes'] ) ? json_decode( wp_unslash( $_POST['changes'] ), true ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON payload; every key and value is validated against the registry below.
		if ( ! is_array( $changes ) || empty( $changes ) ) {
			wp_send_json_error( array( 'message' => __( 'Nothing to save.', 'wp-easycart' ) ) );
		}
		if ( count( $changes ) > 200 ) {
			wp_send_json_error( array( 'message' => __( 'Too many changes in one request.', 'wp-easycart' ) ) );
		}
		$saved = array();
		$errors = array();
		$warnings = array();
		$to_validate = array();
		$page_locked = wp_easycart_admin_settings_registry::is_locked( $page );
		foreach ( $changes as $raw_key => $raw_value ) {
			$key = sanitize_key( $raw_key );
			$field = wp_easycart_admin_settings_registry::field( $slug, $key );
			if ( ! $field || 'html' === $field['type'] ) {
				$errors[ $key ] = __( 'This setting cannot be saved from here.', 'wp-easycart' );
				continue;
			}
			$section = self::section_of( $page, $key );
			if ( $page_locked || wp_easycart_admin_settings_registry::is_locked( $field ) || ( $section && wp_easycart_admin_settings_registry::is_locked( $section ) ) ) {
				$errors[ $key ] = self::locked_text( $field['pro'] ? $field : $section );
				continue;
			}
			$clean = wp_easycart_admin_settings_registry::sanitize( $field, is_scalar( $raw_value ) ? (string) $raw_value : '' );
			if ( is_wp_error( $clean ) ) {
				$errors[ $key ] = $clean->get_error_message();
				continue;
			}
			/* 6.0.7: the value and its words before the change, for the settings history ( read as the page shows it: a row kept in
			   ec_setting has no option of its own ). */
			$history_field = array_merge( $field, array( 'key' => $key ) );
			$before        = wp_easycart_admin_settings_registry::value( $history_field );
			$before_text   = wp_easycart_admin_settings_registry::value_text( $history_field );
			self::apply_value( $slug, $key, $clean, $field );
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::note(
					array(
						'page'     => $slug,
						'key'      => $key,
						'label'    => $field['label'],
						'old'      => $before,
						'new'      => $clean,
						'old_text' => $before_text,
						'new_text' => wp_easycart_admin_settings_registry::value_text( array_merge( $history_field, array( 'default' => $clean, 'current' => null ) ) ),
						'secret'   => wp_easycart_settings_history::is_secret( $key, $field ),
					)
				);
			}
			if ( is_callable( $field['validate'] ) ) {
				$to_validate[ $key ] = array( $clean, $field );
			}
			$saved[ $key ] = array( 'value' => $clean, 'text' => wp_easycart_admin_settings_registry::value_text( array_merge( $field, array( 'key' => $key ) ) ) );
			if ( wp_easycart_admin_settings_registry::is_remote( $field ) ) {
				/* Search pickers redraw their chip from this ( a URL field's attached page picker names the page the new URL points at ). */
				$saved[ $key ]['chips'] = array_values( wp_easycart_admin_settings_registry::labels( $field, is_array( $clean ) ? $clean : array( (string) $clean ) ) );
			}
		}
		/* 6.0.0: validate after every change in the request is written, so a check that reads several settings ( a carrier
		   connection probe ) sees the complete new set once, not a half-saved one per field. */
		foreach ( $to_validate as $key => $pair ) {
			$warning = call_user_func( $pair[1]['validate'], $pair[0], $pair[1] );
			if ( is_string( $warning ) && '' !== $warning ) {
				$warnings[ $key ] = $warning;
			}
		}
		$history_source = ( isset( $_POST['source'] ) && preg_match( '/^setup-[a-z]+$/', sanitize_key( wp_unslash( $_POST['source'] ) ) ) ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : 'settings'; // 6.0.7: Fine-tune rows on a setup page say so.
		$history_batch  = class_exists( 'wp_easycart_settings_history' ) ? wp_easycart_settings_history::commit( $history_source ) : '';
		/* translators: %d: number of settings saved. */
		$reply = array( 'saved' => $saved, 'errors' => $errors, 'warnings' => $warnings, 'message' => count( $saved ) === 1 ? __( 'Saved.', 'wp-easycart' ) : sprintf( __( 'Saved %d settings.', 'wp-easycart' ), count( $saved ) ), 'history' => $history_batch );
		/**
		 * Filter the save reply, e.g. to return state the page redraws without a reload ( Shipping settings sends the
		 * carriers' fresh connection status ).
		 *
		 * @since 6.0.0
		 * @param array  $reply      saved, errors, warnings, message.
		 * @param string $slug       Settings page slug.
		 * @param array  $saved_keys Keys that were saved.
		 */
		$reply = apply_filters( 'wp_easycart_settings_save_reply', $reply, $slug, array_keys( $saved ) );
		if ( ! empty( $page['health'] ) && is_callable( $page['health'] ) ) {
			/* Re-checked after the options changed, so the banner and the row notes follow the new selection. */
			$reply['problems'] = array_values( self::page_problems( $page ) );
		}
		wp_send_json_success( $reply );
	}

	/**
	 * POST sigs = "key:id,key:id" → hides the store-pages admin notice for those pages for
	 * this user for a day ( see print_store_pages_notice() ). Only the pages currently
	 * broken can be dismissed, so a stale request cannot silence a future problem.
	 *
	 * @since 6.0.0
	 */
	public static function ajax_dismiss_store_notice() {
		ecv2_settings_guard();
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
		}
		$raw   = isset( $_POST['sigs'] ) ? sanitize_text_field( wp_unslash( $_POST['sigs'] ) ) : '';
		$valid = array();
		foreach ( self::store_pages_health() as $problem ) {
			$valid[ $problem['key'] . ':' . (int) $problem['id'] ] = $problem;
		}
		$wanted = array_values( array_intersect( array_map( 'trim', explode( ',', $raw ) ), array_keys( $valid ) ) );
		if ( empty( $wanted ) ) {
			wp_send_json_error( array( 'message' => __( 'Nothing to dismiss.', 'wp-easycart' ) ) );
		}
		/* 6.0.7: Don't show this again, for the whole store ( a page built another way is then fine everywhere ). */
		if ( ! empty( $_POST['forever'] ) ) {
			foreach ( $wanted as $sig ) {
				self::set_store_page_quiet( $valid[ $sig ]['key'], $valid[ $sig ]['id'], $valid[ $sig ]['status'] );
			}
			wp_send_json_success( array( 'quiet' => $wanted ) );
		}
		$name      = self::STORE_NOTICE_TRANSIENT . get_current_user_id();
		$dismissed = get_transient( $name );
		$dismissed = is_array( $dismissed ) ? $dismissed : array();
		set_transient( $name, array_values( array_unique( array_merge( $dismissed, $wanted ) ) ), DAY_IN_SECONDS );
		wp_send_json_success( array( 'dismissed' => $wanted ) );
	}

	/** GET term → ranked matches across every declared page. */
	public static function ajax_search() {
		ecv2_settings_guard();
		$term = isset( $_REQUEST['term'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['term'] ) ) : '';
		wp_send_json_success( array( 'results' => wp_easycart_admin_settings_registry::search( $term, 20 ) ) );
	}

	/**
	 * GET page, key, term → matches for a search picker: at most SEARCH_LIMIT rows of
	 * { id, label, hint }. The field's 'search_callback' answers when declared; otherwise
	 * its resolved option list is filtered. Locked rows answer nothing.
	 *
	 * @since 6.0.0
	 */
	public static function ajax_option_search() {
		ecv2_settings_guard();
		$slug = isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( $_REQUEST['page'] ) ) : '';
		$key  = isset( $_REQUEST['key'] ) ? sanitize_key( wp_unslash( $_REQUEST['key'] ) ) : '';
		$term = isset( $_REQUEST['term'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['term'] ) ) : '';
		$page = wp_easycart_admin_settings_registry::page( $slug );
		$field = $page ? wp_easycart_admin_settings_registry::field( $slug, $key ) : false;
		/* Option rows, plus any row with a 'search_callback' ( a URL field's attached page picker ). */
		if ( ! $page || ! $field || ( ! in_array( $field['type'], array( 'select', 'pills', 'multiselect' ), true ) && ! wp_easycart_admin_settings_registry::is_remote( $field ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown setting.', 'wp-easycart' ) ) );
		}
		$section = self::section_of( $page, $key );
		if ( wp_easycart_admin_settings_registry::is_locked( $page ) || wp_easycart_admin_settings_registry::is_locked( $field ) || ( $section && wp_easycart_admin_settings_registry::is_locked( $section ) ) ) {
			wp_send_json_error( array( 'message' => self::locked_text( $field['pro'] ? $field : $section ) ) );
		}
		$results = array();
		foreach ( wp_easycart_admin_settings_registry::option_search( $field, $term, wp_easycart_admin_settings_registry::SEARCH_LIMIT ) as $row ) {
			$results[] = array( 'id' => $row['value'], 'label' => $row['label'], 'hint' => $row['hint'] );
		}
		wp_send_json_success( array( 'results' => $results, 'term' => $term, 'limit' => wp_easycart_admin_settings_registry::SEARCH_LIMIT ) );
	}

	/**
	 * The declaration a section's lock comes from: the section itself when it is locked, else its first field when every
	 * main setting in it is locked ( Integrations declares 'pro' per field, so a section can be all locked without being
	 * 'pro' ). Advanced rows are skipped: a locked service may still carry a free leftover behind the fold, such as the
	 * retired Universal Analytics id or DecoNetwork's blank-item toggle. False when a main setting can be used.
	 *
	 * @since 6.0.0
	 * @param array $section Section declaration.
	 * @return array|false
	 */
	public static function section_lock( $section ) {
		if ( wp_easycart_admin_settings_registry::is_locked( $section ) ) {
			return $section;
		}
		$first = false;
		foreach ( $section['fields'] as $field ) {
			if ( 'html' === $field['type'] || ! empty( $field['advanced'] ) ) {
				continue;
			}
			if ( ! wp_easycart_admin_settings_registry::is_locked( $field ) ) {
				return false;
			}
			if ( ! $first ) {
				$first = $field;
			}
		}
		return $first;
	}

	/**
	 * Small padlock for locked section links ( the plan name is in the title and screen-reader text ).
	 *
	 * @since 6.0.0
	 * @return string
	 */
	public static function lock_icon() {
		return '<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>';
	}

	/**
	 * Circular arrows for a section that only needs a newer WP EasyCart PRO ( 6.0.1: a padlock there read as "buy this" ).
	 *
	 * @since 6.0.1
	 * @return string
	 */
	public static function update_icon() {
		return '<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M21 12a9 9 0 0 1-15.5 6.2L3 16"/><path d="M3 21v-5h5"/><path d="M3 12a9 9 0 0 1 15.5-6.2L21 8"/><path d="M21 3v5h-5"/></svg>';
	}

	/**
	 * The declaration whose lock a row or action shows: its own, its section's or its page's, and an update first.
	 * 6.0.1: a row locked by a section that needs a newer WP EasyCart PRO showed its own plan chip and opened the upgrade
	 * popup ( the row itself only asks for PRO 6.0.0 ), as if a store that has the plan had to buy it again.
	 *
	 * @since 6.0.1
	 * @param array       $item    Field or action declaration.
	 * @param array|false $section Its section.
	 * @param array|false $page    Its page.
	 * @return array
	 */
	public static function lock_source( $item, $section = false, $page = false ) {
		$locked = array();
		foreach ( array( $item, $section, $page ) as $candidate ) {
			if ( ! is_array( $candidate ) || empty( $candidate['pro'] ) || ! wp_easycart_admin_settings_registry::is_locked( $candidate ) ) {
				continue;
			}
			if ( 'update' === self::lock_state( $candidate ) ) {
				return $candidate;
			}
			$locked[] = $candidate;
		}
		return $locked ? $locked[0] : $item;
	}

	/**
	 * The chip on a locked row or action. 6.0.1: Update, going to the Plugins screen, when only a newer WP EasyCart PRO is
	 * missing; otherwise the plan, opening the upgrade popup.
	 *
	 * @since 6.0.1
	 * @param string $key       Field key or action id ( the popup's feature ).
	 * @param array  $lock_item Declaration from lock_source().
	 */
	public static function print_lock_button( $key, $lock_item ) {
		if ( 'update' === self::lock_state( $lock_item ) ) {
			echo '<a class="ecst-pro-btn is-update" href="' . esc_url( self_admin_url( 'plugins.php' ) ) . '" title="' . esc_attr( self::locked_text( $lock_item ) ) . '">' . self::update_icon() . ' ' . esc_html( self::locked_badge( $lock_item ) ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- update_icon() is a static SVG.
			return;
		}
		echo '<button type="button" class="ecst-pro-btn" onclick="ecst.upsell( \'' . esc_js( $key ) . '\' ); return false;" title="' . esc_attr( self::locked_text( $lock_item ) ) . '">🔒 ' . esc_html( self::locked_badge( $lock_item ) ) . '</button>';
	}

	/**
	 * Chip text for a locked page, section, field or action ( its 'pro' flag: true or 'premium' ).
	 *
	 * @since 6.0.0
	 * @param array|false $item Declaration.
	 * @return string
	 */
	public static function locked_badge( $item ) {
		if ( 'update' === self::lock_state( $item ) ) {
			return __( 'Update', 'wp-easycart' );
		}
		$plan = ( is_array( $item ) && isset( $item['pro'] ) && 'premium' === $item['pro'] ) ? 'premium' : 'pro';
		/* 6.0.2: a Premium row on a lapsed Premium license ( an extension's settings ) is the store's own; it asks to renew. */
		if ( 'premium' === $plan && class_exists( 'wp_easycart_admin_edition' ) && wp_easycart_admin_edition::is_premium() && wp_easycart_admin_edition::is_lapsed() ) {
			return __( 'Renew', 'wp-easycart' );
		}
		if ( class_exists( 'wp_easycart_admin_edition' ) ) {
			return wp_easycart_admin_edition::badge( $plan );
		}
		return 'premium' === $plan ? __( 'Premium', 'wp-easycart' ) : __( 'Pro/Premium', 'wp-easycart' );
	}

	/**
	 * Tooltip / refusal sentence for a locked declaration.
	 *
	 * @since 6.0.0
	 * @param array|false $item Declaration.
	 * @return string
	 */
	public static function locked_text( $item ) {
		if ( 'update' === self::lock_state( $item ) ) {
			return __( 'Update WP EasyCart PRO to use this.', 'wp-easycart' );
		}
		$plan = ( is_array( $item ) && isset( $item['pro'] ) && 'premium' === $item['pro'] ) ? 'premium' : 'pro';
		if ( 'premium' === $plan && class_exists( 'wp_easycart_admin_edition' ) && wp_easycart_admin_edition::is_premium() && wp_easycart_admin_edition::is_lapsed() ) {
			return __( 'Your Premium license expired. This keeps working as it is; renew Premium to change it.', 'wp-easycart' );
		}
		if ( class_exists( 'wp_easycart_admin_edition' ) ) {
			return wp_easycart_admin_edition::included_text( $plan );
		}
		return 'premium' === $plan ? __( 'Included with a Premium license.', 'wp-easycart' ) : __( 'Included with Pro and Premium licenses.', 'wp-easycart' );
	}

	/**
	 * The PRO gate's state for a PRO declaration: 'update' when WP EasyCart PRO is active but older than the declaration's
	 * pro_min_version ( or older than WP EasyCart needs ), '' for anything that is not PRO.
	 *
	 * @since 6.0.1
	 * @param array|false $item Declaration.
	 * @return string
	 */
	public static function lock_state( $item ) {
		if ( ! is_array( $item ) || empty( $item['pro'] ) || ! class_exists( 'wp_easycart_admin_pro_gate' ) ) {
			return '';
		}
		$gate = wp_easycart_admin_pro_gate::evaluate( array( 'min_version' => isset( $item['pro_min_version'] ) ? $item['pro_min_version'] : '6.0.0' ) );
		return isset( $gate['state'] ) ? (string) $gate['state'] : '';
	}

	/** POST page, section, action → runs the declared callback. */
	public static function ajax_action() {
		ecv2_settings_guard();
		$slug = isset( $_POST['page'] ) ? sanitize_key( wp_unslash( $_POST['page'] ) ) : '';
		$sec  = isset( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : '';
		$id   = isset( $_POST['action_id'] ) ? sanitize_key( wp_unslash( $_POST['action_id'] ) ) : '';
		$page = wp_easycart_admin_settings_registry::page( $slug );
		if ( ! $page || ! isset( $page['sections'][ $sec ]['actions'][ $id ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown action.', 'wp-easycart' ) ) );
		}
		$action = $page['sections'][ $sec ]['actions'][ $id ];
		if ( wp_easycart_admin_settings_registry::is_locked( $page ) || wp_easycart_admin_settings_registry::is_locked( $page['sections'][ $sec ] ) || wp_easycart_admin_settings_registry::is_locked( $action ) ) {
			wp_send_json_error( array( 'message' => self::locked_text( $action['pro'] ? $action : $page['sections'][ $sec ] ) ) );
		}
		if ( ! is_callable( $action['callback'] ) ) {
			wp_send_json_error( array( 'message' => __( 'This action is not available.', 'wp-easycart' ) ) );
		}
		/* 6.0.2: what was typed in the action's text box ( 'input' ), for a callback that takes a third argument. */
		$input  = ( ! empty( $action['input'] ) && isset( $_POST['input'] ) ) ? substr( sanitize_text_field( wp_unslash( $_POST['input'] ) ), 0, 100 ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ecv2_settings_guard() checks the nonce above.
		$result = call_user_func( $action['callback'], $action, $page, $input );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		$message = is_string( $result ) ? $result : ( ( is_array( $result ) && ! empty( $result['message'] ) ) ? (string) $result['message'] : __( 'Done.', 'wp-easycart' ) );
		$reply   = array( 'message' => $message, 'reload' => ( is_array( $result ) && ! empty( $result['reload'] ) ) );
		/* 'fields' => key => new value: the rows the action changed, redrawn in place ( with chip labels for search pickers ) instead of reloading. */
		if ( is_array( $result ) && ! empty( $result['fields'] ) && is_array( $result['fields'] ) ) {
			$reply['fields'] = array();
			foreach ( $result['fields'] as $key => $value ) {
				$field = wp_easycart_admin_settings_registry::field( $slug, $key );
				if ( ! $field ) {
					continue;
				}
				$row = array( 'value' => is_array( $value ) ? $value : (string) $value, 'text' => wp_easycart_admin_settings_registry::value_text( $field ) );
				if ( wp_easycart_admin_settings_registry::is_remote( $field ) ) {
					$row['chips'] = array_values( wp_easycart_admin_settings_registry::labels( $field, is_array( $value ) ? $value : array( (string) $value ) ) );
				}
				$reply['fields'][ $key ] = $row;
			}
		}
		if ( ! empty( $page['health'] ) && is_callable( $page['health'] ) ) {
			$reply['problems'] = array_values( self::page_problems( $page ) );
		}
		wp_send_json_success( $reply );
	}

	private static function section_of( $page, $key ) {
		foreach ( $page['sections'] as $section ) {
			if ( isset( $section['fields'][ $key ] ) ) {
				return $section;
			}
		}
		return false;
	}
}

/**
 * Create the draft terms or privacy page from a URL setting and hand back its address.
 *
 * @since 6.0.1
 */
add_action( 'wp_ajax_ecv2_settings_create_page', 'ecv2_settings_create_page' );
function ecv2_settings_create_page() {
	ecv2_settings_guard();
	if ( ! class_exists( 'wp_easycart_admin_setup_wizard' ) && file_exists( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_setup_wizard.php' ) ) {
		require_once EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_setup_wizard.php';
	}
	if ( ! method_exists( 'wp_easycart_admin_setup_wizard', 'create_policy_page' ) ) {
		wp_send_json_error( array( 'message' => __( 'This page cannot be created here.', 'wp-easycart' ) ) );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- ecv2_settings_guard() checks the settings nonce above.
	$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
	$made = wp_easycart_admin_setup_wizard::create_policy_page( $type );
	if ( is_wp_error( $made ) ) {
		wp_send_json_error( array( 'message' => $made->get_error_message() ) );
	}
	wp_send_json_success( $made );
}
add_action( 'admin_enqueue_scripts', array( 'wp_easycart_admin_settings_page_v2', 'enqueue_early' ), 5 );

/*
 * Declaration files are loaded lazily by the registry, so wp_ajax_* handlers a page
 * registers from its declaration ( or from a file it requires ) would never exist on
 * admin-ajax requests. Load every declaration early for any ecv2_* AJAX action.
 */
add_action( 'admin_init', function() {
	if ( ! wp_doing_ajax() || ! isset( $_REQUEST['action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only; each handler verifies its own nonce.
		return;
	}
	$action = sanitize_key( wp_unslash( $_REQUEST['action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only.
	if ( 0 === strpos( $action, 'ecv2_' ) && class_exists( 'wp_easycart_admin_settings_registry' ) ) {
		wp_easycart_admin_settings_registry::pages();
	}
}, 1 );
add_action( 'wp_ajax_ecv2_settings_save', array( 'wp_easycart_admin_settings_page_v2', 'ajax_save' ) );
add_action( 'wp_ajax_ecv2_settings_search', array( 'wp_easycart_admin_settings_page_v2', 'ajax_search' ) );
add_action( 'wp_ajax_ecv2_settings_option_search', array( 'wp_easycart_admin_settings_page_v2', 'ajax_option_search' ) );
add_action( 'wp_ajax_ecv2_settings_action', array( 'wp_easycart_admin_settings_page_v2', 'ajax_action' ) );
add_action( 'wp_ajax_ecv2_settings_dismiss_store_notice', array( 'wp_easycart_admin_settings_page_v2', 'ajax_dismiss_store_notice' ) );

endif;
