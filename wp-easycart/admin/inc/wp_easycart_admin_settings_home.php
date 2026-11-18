<?php
/**
 * WP EasyCart Admin — Settings home.
 *
 * Landing page for Settings: a search across every V2 settings page, the
 * setup wizard's state, and the settings pages grouped the same way the
 * sidebar groups them. Pages still on the classic layout are listed too,
 * so the home page is complete from day one.
 *
 * 6.0.2: this catalog is also the sidebar's Settings menu ( navigation() ): eight groups
 * ( wp_easycart_admin_settings_registry::groups() ), each page in its group by 'order'. A new page
 * only declares its group and order; the sidebar, this page and search pick it up.
 *
 * @since 6.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_settings_home' ) ) :

class wp_easycart_admin_settings_home {

	/** 6.0.7: list pages that left the menu => the page that now holds them ( the sidebar marks it on their old addresses ). */
	const MOVED = array(
		'perpage'    => 'products',
		'pricepoint' => 'products',
	);

	/**
	 * Every settings page, converted or not. Converted pages are overridden by
	 * their registry declaration ( title, description, count, url, group, order ).
	 * Each entry: group, order, icon, title, description, plan ( '' | pro | premium ),
	 * aliases ( other subpage slugs that open it ), legacy, count, url.
	 */
	public static function catalog() {
		$pages = array(
			'products'          => array( 'group' => 'store', 'order' => 20, 'icon' => 'products', 'title' => __( 'Products', 'wp-easycart' ), 'description' => __( 'Product pages, lists, reviews, inventory and store defaults.', 'wp-easycart' ) ),
			'checkout'          => array( 'group' => 'cart-checkout', 'order' => 10, 'icon' => 'cart', 'title' => __( 'Checkout', 'wp-easycart' ), 'description' => __( 'Cart behavior, checkout form fields, order statuses and stock control.', 'wp-easycart' ) ),
			'account'           => array( 'group' => 'store', 'order' => 30, 'icon' => 'admin-users', 'title' => __( 'Accounts', 'wp-easycart' ), 'description' => __( 'Registration requirements, account page and spam protection.', 'wp-easycart' ) ),
			'payment'           => array( 'group' => 'payments-taxes', 'order' => 10, 'icon' => 'money-alt', 'title' => __( 'Payments', 'wp-easycart' ), 'description' => __( 'Who takes your card payments, every other way to pay, live or test.', 'wp-easycart' ) ),
			'tax'               => array( 'group' => 'payments-taxes', 'order' => 20, 'icon' => 'media-spreadsheet', 'title' => __( 'Taxes', 'wp-easycart' ), 'description' => __( 'Global, state, country, VAT, duty and Canada tax.', 'wp-easycart' ) ),
			'fee'               => array( 'group' => 'payments-taxes', 'order' => 30, 'icon' => 'tag', 'title' => __( 'Flex-Fees', 'wp-easycart' ), 'description' => __( 'Percentage or flat fees and discounts by location, role or payment type.', 'wp-easycart' ), 'plan' => 'pro' ),
			'shipping-settings' => array( 'group' => 'shipping', 'order' => 10, 'icon' => 'car', 'title' => __( 'Shipping settings', 'wp-easycart' ), 'description' => __( 'Shipping method, zones, packing slip and live-rate carriers.', 'wp-easycart' ) ),
			'shipping-rates'    => array( 'group' => 'shipping', 'order' => 20, 'icon' => 'list-view', 'title' => __( 'Shipping rates', 'wp-easycart' ), 'description' => __( 'The rate tables for your chosen shipping method.', 'wp-easycart' ) ),
			'miscellaneous'     => array( 'group' => 'advanced', 'order' => 10, 'icon' => 'admin-settings', 'title' => __( 'Additional settings', 'wp-easycart' ), 'description' => __( 'Admin options, storefront search, cart icon and newsletter popup.', 'wp-easycart' ) ),
			'design'            => array( 'group' => 'appearance', 'order' => 10, 'icon' => 'art', 'title' => __( 'Design', 'wp-easycart' ), 'description' => __( 'Store colors, layout options and custom CSS.', 'wp-easycart' ) ),
			'language-editor'   => array( 'group' => 'appearance', 'order' => 20, 'icon' => 'translation', 'title' => __( 'Language', 'wp-easycart' ), 'description' => __( 'Every storefront phrase, editable.', 'wp-easycart' ) ),
			'email-setup'       => array( 'group' => 'emails-documents', 'order' => 10, 'icon' => 'email', 'title' => __( 'Email', 'wp-easycart' ), 'description' => __( 'Sender, order receipts, account emails and a test send.', 'wp-easycart' ) ),
			'country'           => array( 'group' => 'store', 'order' => 40, 'icon' => 'admin-site-alt3', 'title' => __( 'Countries & Regions', 'wp-easycart' ), 'description' => __( 'Where you ship, and the regions shoppers can pick.', 'wp-easycart' ), 'aliases' => array( 'states' ) ),
			/* 6.0.7 ( D15 ): Per page options and Price points left the menu: Settings › Products › Store page opens them in dialogs.
			   Their addresses still open the lists ( MOVED marks Products in the sidebar there ). */
			'schedule'          => array( 'group' => 'store', 'order' => 50, 'icon' => 'clock', 'title' => __( 'Schedule & locations', 'wp-easycart' ), 'description' => __( 'Opening hours, holidays and pickup windows, plus the store locations shoppers pick up from.', 'wp-easycart' ), 'plan' => 'pro', 'aliases' => array( 'location' ) ),
			'third-party'       => array( 'group' => 'advanced', 'order' => 20, 'icon' => 'admin-plugins', 'title' => __( 'Third party', 'wp-easycart' ), 'description' => __( 'Google Analytics, Amazon, DecoNetwork.', 'wp-easycart' ) ),
			'cart-importer'     => array( 'group' => 'advanced', 'order' => 30, 'icon' => 'download', 'title' => __( 'Import products', 'wp-easycart' ), 'description' => __( 'Bring products in from WooCommerce, Square or a CSV file.', 'wp-easycart' ), 'url' => admin_url( 'admin.php?page=wp-easycart-products&subpage=import' ) ), /* 6.0.3: Products › Import */
			'logs'              => array( 'group' => 'advanced', 'order' => 90, 'icon' => 'editor-ul', 'title' => __( 'Log entries', 'wp-easycart' ), 'description' => __( 'Gateway and webhook responses for troubleshooting.', 'wp-easycart' ) ),
		);
		$pages = apply_filters( 'wp_easycart_settings_home_catalog', $pages );
		foreach ( $pages as $slug => $entry ) {
			$entry = wp_parse_args( $entry, array( 'group' => 'advanced', 'order' => 100, 'plan' => '', 'aliases' => array(), 'legacy' => true, 'count' => 0, 'url' => admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . $slug ) ) );
			if ( '' === $entry['plan'] && ! empty( $entry['pro'] ) ) {
				$entry['plan'] = ( 'premium' === $entry['pro'] ) ? 'premium' : 'pro'; /* entries added before 6.0.2 said 'pro' => true */
			}
			$entry['group'] = wp_easycart_admin_settings_registry::group_for( $entry['group'] );
			$pages[ $slug ] = $entry;
		}
		foreach ( wp_easycart_admin_settings_registry::pages() as $slug => $page ) {
			if ( 'extensions' === $page['host'] ) {
				continue; // 6.0.2: an extension's settings live under EasyCart › Extensions
			}
			$pages[ $slug ] = array(
				'group'       => $page['group'],
				'order'       => $page['order'],
				'icon'        => $page['icon'],
				'title'       => $page['title'],
				'description' => $page['description'],
				'plan'        => $page['plan'],
				'aliases'     => array_values( array_diff( $page['legacy'], array( $slug ) ) ),
				'legacy'      => false,
				'count'       => $page['count'],
				'url'         => $page['url'],
			);
			foreach ( $page['legacy'] as $old ) {
				if ( $old !== $slug ) {
					unset( $pages[ $old ] );
				}
			}
		}
		return $pages;
	}

	/**
	 * The settings pages by group, in order ( 6.0.2 ): the Settings home and the sidebar's Settings menu.
	 *
	 * @return array group slug => array( label, hint, pages => array( slug => catalog entry ) ); empty groups left out.
	 */
	public static function build_navigation() {
		$groups = wp_easycart_admin_settings_registry::groups();
		$out    = array();
		foreach ( $groups as $slug => $group ) {
			$out[ $slug ] = array(
				'label' => (string) $group['label'],
				'hint'  => (string) $group['hint'],
				'pages' => array(),
			);
		}
		foreach ( self::catalog() as $slug => $entry ) {
			if ( isset( $out[ $entry['group'] ] ) ) {
				$out[ $entry['group'] ]['pages'][ $slug ] = $entry;
			}
		}
		foreach ( $out as $slug => $group ) {
			if ( ! $group['pages'] ) {
				unset( $out[ $slug ] );
				continue;
			}
			uasort( $out[ $slug ]['pages'], array( __CLASS__, 'compare' ) );
		}
		/**
		 * The settings pages by group, in order ( the Settings home and the sidebar ).
		 *
		 * @since 6.0.2
		 * @param array $out group slug => array( label, hint, pages ).
		 */
		return (array) apply_filters( 'wp_easycart_settings_navigation', $out );
	}

	/**
	 * Pages in a group: by 'order', then by title.
	 *
	 * @param array $a Entry.
	 * @param array $b Entry.
	 * @return int
	 */
	public static function compare( $a, $b ) {
		$order = (int) $a['order'] - (int) $b['order'];
		return ( 0 !== $order ) ? $order : strcasecmp( (string) $a['title'], (string) $b['title'] );
	}

	/**
	 * The settings menu for the sidebar, on every EasyCart screen ( 6.0.2 ). Reading every declaration is only worth it on a
	 * settings screen, so other screens use a saved copy ( option wp_easycart_settings_nav, one per admin language ), made
	 * again whenever WP EasyCart, WP EasyCart PRO or the active plugins change, and refreshed by any request that read the
	 * declarations anyway.
	 *
	 * @return array See build_navigation().
	 */
	public static function navigation() {
		static $nav = null;
		if ( null !== $nav ) {
			return $nav;
		}
		$locale    = function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale();
		$signature = md5( ( defined( 'EC_CURRENT_VERSION' ) ? EC_CURRENT_VERSION : '' ) . '|' . ( defined( 'WP_EASYCART_ADMIN_PRO_VERSION' ) ? WP_EASYCART_ADMIN_PRO_VERSION : '' ) . '|' . wp_json_encode( (array) get_option( 'active_plugins', array() ) ) . '|' . admin_url() . '|' . implode( ',', array_keys( wp_easycart_admin_settings_registry::groups() ) ) );
		$saved     = get_option( 'wp_easycart_settings_nav' );
		$saved     = is_array( $saved ) ? $saved : array();
		if ( ! wp_easycart_admin_settings_registry::loaded() && isset( $saved[ $locale ]['sig'], $saved[ $locale ]['nav'] ) && $signature === $saved[ $locale ]['sig'] && is_array( $saved[ $locale ]['nav'] ) ) {
			$nav = $saved[ $locale ]['nav'];
			return $nav;
		}
		$nav = self::build_navigation();
		if ( ! isset( $saved[ $locale ]['nav'], $saved[ $locale ]['sig'] ) || $saved[ $locale ]['nav'] !== $nav || $signature !== $saved[ $locale ]['sig'] ) {
			$saved            = array_slice( $saved, -4, 4, true ); /* a few admin languages at most */
			$saved[ $locale ] = array(
				'sig' => $signature,
				'nav' => $nav,
			);
			update_option( 'wp_easycart_settings_nav', $saved, false );
		}
		return $nav;
	}

	/**
	 * The catalog entry a settings subpage opens ( its own slug or an old one that lands there ), or ''.
	 *
	 * @param string $subpage Subpage slug.
	 * @param array  $nav     navigation().
	 * @return string Page slug.
	 */
	public static function current_page( $subpage, $nav ) {
		$subpage = sanitize_key( (string) $subpage );
		if ( isset( self::MOVED[ $subpage ] ) ) {
			$subpage = self::MOVED[ $subpage ];
		}
		foreach ( $nav as $group ) {
			foreach ( $group['pages'] as $slug => $entry ) {
				if ( $subpage === $slug || in_array( $subpage, (array) $entry['aliases'], true ) ) {
					return (string) $slug;
				}
			}
		}
		return '';
	}

	/**
	 * The group a settings page is in ( for the page's breadcrumb ), or an empty array.
	 *
	 * @param string $slug Page slug.
	 * @return array array( slug, label ) or array().
	 */
	public static function group_of( $slug ) {
		foreach ( self::navigation() as $group_slug => $group ) {
			if ( isset( $group['pages'][ $slug ] ) ) {
				return array(
					'slug'  => (string) $group_slug,
					'label' => (string) $group['label'],
				);
			}
		}
		return array();
	}

	/**
	 * The wizard's checklist partial, captured so a failure inside it can never
	 * truncate the Settings home. On failure the error is logged and a plain
	 * link to the wizard is shown instead.
	 */
	private static function checklist_html( $wizard ) {
		$level = ob_get_level();
		ob_start();
		try {
			// The wizard only registers its stylesheet on its own screens; the checklist partial needs it here too.
			if ( ! wp_style_is( 'wp_easycart_setup_wizard_v2_css', 'registered' ) ) {
				wp_register_style( 'wp_easycart_setup_wizard_v2_css', plugins_url( 'wp-easycart/admin/css/setup-wizard-v2.css', EC_PLUGIN_DIRECTORY ), array( 'wp_easycart_admin_css' ), EC_CURRENT_VERSION );
			}
			wp_enqueue_style( 'wp_easycart_setup_wizard_v2_css' );
			$wizard->render_checklist( 'settings' );
			return ob_get_clean();
		} catch ( Throwable $e ) {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			error_log( 'WP EasyCart settings home: checklist failed to render: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() );
			return '<p class="ecst-desc">' . esc_html__( 'The launch checklist could not be shown here.', 'wp-easycart' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=setup-wizard&step=5' ) ) . '">' . esc_html__( 'Open it in the setup wizard', 'wp-easycart' ) . '</a></p>';
		}
	}

	/**
	 * The wizard's cart importer checklist item when it applies and is neither done nor dismissed.
	 *
	 * @since 6.0.0
	 *
	 * @param object|false $wizard wp_easycart_admin_setup_wizard instance.
	 * @return array|null
	 */
	private static function importer_suggestion( $wizard ) {
		if ( ! $wizard || ! method_exists( $wizard, 'get_cart_importer_suggestion' ) ) {
			return null;
		}
		try {
			$item = $wizard->get_cart_importer_suggestion();
		} catch ( Throwable $e ) {
			error_log( 'WP EasyCart settings home: cart importer suggestion failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- mirrors checklist_html(); never break the Settings home.
			return null;
		}
		if ( ! $item || ! empty( $item['done'] ) ) {
			return null;
		}
		$state = method_exists( $wizard, 'get_checklist_state' ) ? $wizard->get_checklist_state() : array();
		return empty( $state['dismissed_importer'] ) ? $item : null;
	}

	/**
	 * The setup wizard while it is not finished ( 6.0.7, Matt's review: on All settings a new store could miss it, and with it
	 * what Store details holds ): the four steps with what each sets and where the store is, one button to go on, and what
	 * Store details adds once setup is done. Replaces the one-line "Finish setting up your store" card.
	 *
	 * @since 6.0.7
	 * @param object $wizard     wp_easycart_admin_setup_wizard().
	 * @param string $wizard_url The wizard's address ( resumes where the store left it ).
	 */
	private static function print_setup_hero( $wizard, $wizard_url ) {
		$steps = method_exists( $wizard, 'get_steps' ) ? (array) $wizard->get_steps() : array();
		if ( ! $steps ) {
			return;
		}
		$done  = method_exists( $wizard, 'completed_through' ) ? (int) $wizard->completed_through() : 0;
		$keys  = array_keys( $steps );
		$last  = (int) end( $keys );
		$next  = min( $last, $done + 1 );
		$count = 0;
		foreach ( $keys as $key ) {
			$count += ( (int) $key <= $done ) ? 1 : 0;
		}
		$url      = function ( $step ) use ( $wizard, $wizard_url ) {
			return method_exists( $wizard, 'step_url' ) ? $wizard->step_url( $step ) : $wizard_url;
		};
		$importer = self::importer_suggestion( $wizard );
		/* Dismiss = the wizard's own Skip setup ( finished; Run the setup wizard again brings it back ), back to this page. */
		$dismiss = method_exists( $wizard, 'skip_url' ) ? $wizard->skip_url( 'home' ) : '';
		?>
		<section class="ecst-setup-hero" id="ecst_setup_hero" aria-labelledby="ecst_setup_hero_title">
			<?php if ( $dismiss ) : ?>
				<a class="ecst-setup-hero-dismiss" href="<?php echo esc_url( $dismiss ); ?>" aria-label="<?php esc_attr_e( 'Dismiss setup', 'wp-easycart' ); ?>" title="<?php esc_attr_e( 'Dismiss setup ( you can run it again any time )', 'wp-easycart' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></a>
			<?php endif; ?>
			<div class="ecst-setup-hero-main">
				<span class="ecst-setup-hero-kicker">
					<?php
					echo esc_html(
						$count
							/* translators: 1: steps done, 2: steps in all */
							? sprintf( __( '%1$d of %2$d steps done', 'wp-easycart' ), $count, count( $steps ) )
							/* translators: %d: number of steps */
							: sprintf( _n( '%d short step, about five minutes', '%d short steps, about five minutes', count( $steps ), 'wp-easycart' ), count( $steps ) )
					);
					?>
				</span>
				<h2 class="ecst-setup-hero-title" id="ecst_setup_hero_title"><?php echo esc_html( $count ? __( 'Finish setting up your store', 'wp-easycart' ) : __( 'Set up your store', 'wp-easycart' ) ); ?></h2>
				<p class="ecst-setup-hero-text"><?php esc_html_e( 'Answer a few questions and WP EasyCart sets the basics: your currency, units and tax, how shoppers pay you, starter shipping rates, then your store pages and emails. Every other setting is below and in the Settings menu, whenever you want it.', 'wp-easycart' ); ?></p>
				<div class="ecst-setup-hero-actions">
					<a class="ecv2-btn ecv2-btn-primary ecst-setup-hero-go" href="<?php echo esc_url( $url( $next ) ); ?>">
						<?php
						echo esc_html(
							$count
								/* translators: %s: the next step's name, such as Payments & checkout */
								? sprintf( __( 'Continue: %s', 'wp-easycart' ), isset( $steps[ $next ]['label'] ) ? $steps[ $next ]['label'] : '' )
								: __( 'Start setup', 'wp-easycart' )
						);
						?>
					</a>
					<a class="ecst-setup-hero-all" href="#ecsu_all_settings"><?php esc_html_e( 'See every setting', 'wp-easycart' ); ?></a>
					<?php if ( $dismiss ) : ?>
						<a class="ecst-setup-hero-skip" href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Dismiss setup', 'wp-easycart' ); ?></a>
					<?php endif; ?>
				</div>
			</div>
			<ol class="ecst-setup-hero-steps">
				<?php foreach ( $steps as $n => $step ) : ?>
					<?php
					$state = ( (int) $n <= $done ) ? 'done' : ( (int) $n === $next ? 'next' : 'todo' );
					$words = array(
						'done' => __( 'Done', 'wp-easycart' ),
						'next' => __( 'Next', 'wp-easycart' ),
						'todo' => __( 'To do', 'wp-easycart' ),
					);
					?>
					<li class="ecst-setup-hero-step is-<?php echo esc_attr( $state ); ?>"<?php echo 'next' === $state ? ' aria-current="step"' : ''; ?>>
						<a href="<?php echo esc_url( $url( $n ) ); ?>">
							<span class="ecst-setup-hero-mark" aria-hidden="true"><?php echo 'done' === $state ? '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>' : (int) $n; ?></span>
							<span class="ecst-setup-hero-step-t"><b><?php echo esc_html( $step['label'] ); ?></b><small><?php echo esc_html( isset( $step['sub'] ) ? $step['sub'] : '' ); ?></small></span>
							<span class="ecst-setup-hero-state"><?php echo esc_html( $words[ $state ] ); ?></span>
						</a>
					</li>
				<?php endforeach; ?>
			</ol>
			<div class="ecst-setup-hero-foot">
				<span><?php esc_html_e( 'After setup, Store details holds your business name and address for receipts, your logo, your store pages and a monthly sales goal.', 'wp-easycart' ); ?></span>
				<?php if ( $importer ) : ?>
					<span><b><?php echo esc_html( $importer['label'] ); ?></b> &middot; <?php echo esc_html( $importer['sub'] ); ?> <a href="<?php echo esc_url( $importer['action_url'] ); ?>"><?php echo esc_html( $importer['action_label'] ); ?></a></span>
				<?php endif; ?>
			</div>
		</section>
		<?php
	}

	public static function render() {
		wp_easycart_admin_settings_page_v2::enqueue();
		$groups  = class_exists( 'wp_easycart_admin_features' ) ? wp_easycart_admin_features::nav( self::build_navigation(), '' ) : self::build_navigation(); /* 6.0.8: a feature's pages wait until it is on */
		$wizard  = function_exists( 'wp_easycart_admin_setup_wizard' ) ? wp_easycart_admin_setup_wizard() : false;
		$wizard_done = (bool) get_option( 'ec_option_setup_wizard_done' );
		$remaining = ( $wizard && method_exists( $wizard, 'count_checklist_remaining' ) ) ? (int) $wizard->count_checklist_remaining() : 0;
		$wizard_url = admin_url( 'admin.php?page=wp-easycart-settings&subpage=setup-wizard' );
		?>
		<div class="ecv2-wrap ecst-wrap ecst-home" id="ecst_home">
			<div class="ecv2-page-header ecst-header">
				<div class="ecv2-page-header-left">
					<h1 class="ecv2-page-title"><?php esc_html_e( 'Settings', 'wp-easycart' ); ?></h1>
					<div class="ecst-desc"><?php esc_html_e( 'What your store does now, and every setting, in one place.', 'wp-easycart' ); ?></div>
					<?php echo class_exists( 'wp_easycart_admin_ai_assistants' ) && method_exists( 'wp_easycart_admin_ai_assistants', 'home_line' ) ? wp_easycart_admin_ai_assistants::home_line() : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built ( 6.0.7 D11 ). ?>
				</div>
				<?php if ( $wizard_done ) : ?>
					<div class="ecv2-page-header-right">
						<a class="ecv2-btn" href="<?php echo esc_url( $wizard_url ); ?>"><?php esc_html_e( 'Run the setup wizard again', 'wp-easycart' ); ?></a>
					</div>
				<?php endif; ?>
			</div>

			<?php
			// 6.0.7 ( Matt's review: a new store could miss the wizard here ): until it is finished, the wizard leads the page.
			if ( $wizard && ! $wizard_done ) {
				self::print_setup_hero( $wizard, $wizard_url );
			} elseif ( $wizard_done && isset( $_GET['ec_setup_dismissed'] ) && class_exists( 'wp_easycart_admin' ) && method_exists( 'wp_easycart_admin', 'notice_html' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only notice after the nonced Skip setup.
				echo wp_easycart_admin::notice_html( 'success', __( 'Setup is dismissed. Every setting is below; Run the setup wizard again, at the top of this page, brings the guided steps back any time.', 'wp-easycart' ), array( 'class' => 'ecst-setup-dismissed' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- notice_html() escapes.
			}
			?>

			<?php wp_easycart_admin_settings_page_v2::print_search( 'large', 'home' ); ?>

			<?php
			/* A store, cart or account page that is missing, unpublished or without its shortcode: the same red banner
			 * Store details shows, with "Fix" opening that row. Three get_post() calls at most. @since 6.0.0 */
			if ( $wizard_done && method_exists( 'wp_easycart_admin_settings_page_v2', 'store_pages_health' ) ) {
				wp_easycart_admin_settings_page_v2::print_store_pages_banner( wp_easycart_admin_settings_page_v2::store_pages_health(), 'home' );
			}
			?>

			<?php if ( $wizard && $wizard_done && $remaining > 0 ) : ?>
				<div class="ecdv2-card ecst-wizard-card">
					<div class="ecdv2-card-header">
						<h3 class="ecdv2-card-title"><?php esc_html_e( 'Launch checklist', 'wp-easycart' ); ?></h3>
						<?php /* translators: %d: checklist items still to do. */ ?>
						<span class="ecdv2-card-hint" data-ecwz-left><?php echo esc_html( sprintf( _n( '%d item left', '%d items left', $remaining, 'wp-easycart' ), $remaining ) ); ?></span>
						<span class="ecst-grow"></span>
						<?php /* 6.0.6: the checklist is the wizard's Done step, whichever step the wizard last saw. */ ?>
						<a class="ecv2-btn ecv2-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=setup-wizard&step=5' ) ); ?>"><?php esc_html_e( 'Open checklist', 'wp-easycart' ); ?></a>
					</div>
					<?php if ( method_exists( $wizard, 'render_checklist' ) ) : ?>
						<div class="ecdv2-card-body ecst-checklist"><?php echo self::checklist_html( $wizard ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- partial output, escaped where it is built. ?></div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php
			/* 6.0.7: Settings opens on the Store setup overview ( D1 ), then every settings page under All settings. */
			if ( class_exists( 'wp_easycart_admin_setup' ) ) {
				wp_easycart_admin_setup::render_overview();
			}
			?>

			<?php do_action( 'wp_easycart_settings_home_before_groups' ); ?>

			<?php foreach ( $groups as $group_slug => $group ) : ?>
				<?php $entries = $group['pages']; ?>
				<div class="ecst-group" id="ecst-group-<?php echo esc_attr( $group_slug ); ?>">
					<div class="ecst-group-head"><h2><?php echo esc_html( $group['label'] ); ?></h2><span><?php echo esc_html( $group['hint'] ); ?></span></div>
					<div class="ecst-tiles">
						<?php foreach ( $entries as $slug => $entry ) : ?>
							<a class="ecst-tile<?php echo $entry['legacy'] ? ' is-legacy' : ''; ?><?php echo ! empty( $entry['setup'] ) ? ' is-setup' : ''; ?>" href="<?php echo esc_url( $entry['url'] ); ?>">
								<?php $tile_svg = class_exists( 'wp_easycart_admin_settings_icons' ) ? wp_easycart_admin_settings_icons::svg( wp_easycart_admin_settings_icons::for_page( $entry ) ) : ''; ?>
								<span class="ecst-tile-ic"><?php if ( '' !== $tile_svg ) { echo $tile_svg; /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG from wp_easycart_admin_settings_icons. */ } else { ?><span class="dashicons dashicons-<?php echo esc_attr( $entry['icon'] ); ?>"></span><?php } ?></span>
								<span class="ecst-tile-text">
									<b><?php echo esc_html( $entry['title'] ); ?><?php if ( '' !== $entry['plan'] ) : ?> <span class="ecst-pro-tag"><?php echo esc_html( wp_easycart_admin_edition::badge( 'premium' === $entry['plan'] ? 'premium' : 'pro' ) ); ?></span><?php endif; ?></b>
									<span><?php echo esc_html( $entry['description'] ); ?></span>
									<?php if ( ! $entry['legacy'] && $entry['count'] > 0 ) : ?><em><?php echo esc_html( sprintf( _n( '%d setting', '%d settings', $entry['count'], 'wp-easycart' ), $entry['count'] ) ); ?></em><?php endif; ?>
								</span>
							</a>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endforeach; ?>

			<?php do_action( 'wp_easycart_settings_home_after_groups' ); ?>
		</div>
		<?php
	}
}

endif;
