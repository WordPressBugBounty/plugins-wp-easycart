<?php
/**
 * Diagnostics › Product photos ( 6.0.8, the product photos plan's PR 2 ).
 *
 * The third Diagnostics tab: every photo a product uses, checked ( wp_easycart_product_photo_scan ), grouped by what to do about it,
 * with one-click fixes, Fix all and Undo ( wp_easycart_product_photo_fixes ). AJAX ecv2_product_photos ( do = step | start | list |
 * preview | fix | fix_all | undo | history ), plain guard ecv2_product_photos_guard(), nonce wp-easycart-ecv2-product-photos;
 * the CSV admin-post wp_easycart_product_photos_csv. Visual first: counts, chips and thumbnails on screen, the explanations behind
 * each ⓘ ( Store links' helpers and look, admin/css/store-links-v2.css ).
 *
 * @since 6.0.8
 * @package WP_EasyCart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_product_photos' ) ) :

	/**
	 * Diagnostics › Product photos.
	 */
	class wp_easycart_admin_product_photos {

		/** The nonce. */
		const NONCE = 'wp-easycart-ecv2-product-photos';

		/** Photos a problem shows before Show more. */
		const SHOW = 5;

		/**
		 * The product the page shows was read again with this version's checks in this request ( do=product ), so its parts are
		 * current while the whole scan still runs.
		 *
		 * @var bool
		 */
		private static $fresh = false;

		/**
		 * Hooks.
		 */
		public static function init() {
			add_action( 'wp_ajax_ecv2_product_photos', array( __CLASS__, 'ajax' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
			add_action( 'admin_post_wp_easycart_product_photos_csv', array( __CLASS__, 'csv' ) );
		}

		/** The tab is open. */
		public static function is_page() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which screen is loading, read only.
			$page    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			$subpage = isset( $_GET['subpage'] ) ? sanitize_key( wp_unslash( $_GET['subpage'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			return 'wp-easycart-status' === $page && 'product-photos' === $subpage;
		}

		/** Who may open the tab: Diagnostics, or the people who edit products. */
		public static function can_view() {
			return current_user_can( 'manage_options' ) || current_user_can( 'wpec_diagnostics' ) || current_user_can( 'wpec_products' ) || current_user_can( 'wpec_manager' );
		}

		/** Who may fix photos ( they change products and the media library ). */
		public static function can_fix() {
			return ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) || current_user_can( 'wpec_manager' ) ) && current_user_can( 'upload_files' );
		}

		/** The product the tab shows ( ?product=, the product editor's All photos link; 0 = every product ). */
		private static $filter = null;

		/** The tab's address, for one product's photos when one is given. */
		public static function url( $product_id = 0 ) {
			$url = admin_url( 'admin.php?page=wp-easycart-status&subpage=product-photos' );
			return (int) $product_id > 0 ? add_query_arg( 'product', (int) $product_id, $url ) : $url;
		}

		/**
		 * The product the tab shows: ?product= on the page, the posted filter in its requests; 0 = every product ( or one that isn't there ).
		 *
		 * @return int
		 */
		public static function filter() {
			if ( null === self::$filter ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which product the tab shows, read only.
				self::set_filter( isset( $_GET['product'] ) ? absint( wp_unslash( $_GET['product'] ) ) : 0 );
			}
			return (int) self::$filter;
		}

		/**
		 * Show one product's photos ( 0 = every product's ).
		 *
		 * @param int $product_id Product.
		 */
		public static function set_filter( $product_id ) {
			self::$filter = (int) $product_id > 0 && self::product_row( (int) $product_id ) ? (int) $product_id : 0;
		}

		/**
		 * A product's name, SKU and photo for the filter.
		 *
		 * @param int $product_id Product.
		 * @return object|null
		 */
		private static function product_row( $product_id ) {
			global $wpdb;
			static $rows = array();
			if ( ! array_key_exists( (int) $product_id, $rows ) ) {
				$rows[ (int) $product_id ] = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, title, model_number, use_optionitem_images, product_images, image1, image2, image3, image4, image5 FROM ec_product WHERE product_id = %d', (int) $product_id ) );
			}
			return $rows[ (int) $product_id ];
		}

		/**
		 * A product's main photo for the filter's chip.
		 *
		 * @param object $row product_row().
		 * @return string
		 */
		private static function product_thumb( $row ) {
			if ( ! $row || ! class_exists( 'wp_easycart_product_image' ) ) {
				return '';
			}
			$url = (string) wp_easycart_product_image::main_url( $row, 'thumbnail' );
			return '' !== $url && class_exists( 'wp_easycart_product_photos' ) ? (string) wp_easycart_product_photos::src( $url, 'cart' ) : $url;
		}

		/**
		 * The tab's count ( photos that need the store owner ), for the Diagnostics tabs.
		 *
		 * @return array count, state ( bad | warn | ok ).
		 */
		public static function tab_count() {
			if ( ! self::can_view() || ! class_exists( 'wp_easycart_product_photo_scan' ) || ! wp_easycart_product_photo_scan::ready() || ! wp_easycart_product_photo_scan::state()['done'] ) {
				return array(
					'count' => 0,
					'state' => 'ok',
				);
			}
			$summary = wp_easycart_product_photo_scan::summary();
			$bad     = $summary['counts']['missing'] > 0;
			return array(
				'count' => (int) $summary['needs'],
				'state' => $bad ? 'bad' : ( $summary['needs'] ? 'warn' : 'ok' ),
			);
		}

		/**
		 * The Checks tab: what the photo check found, at the top, with a way there ( as Store links' callout ).
		 */
		public static function print_checks_callout() {
			$tab = self::tab_count();
			if ( ! $tab['count'] ) {
				return;
			}
			$counts = wp_easycart_product_photo_scan::summary()['counts'];
			$titles = array();
			foreach ( self::problems() as $code => $problem ) {
				if ( 'needs' === $problem['group'] && ! empty( $counts[ $code ] ) && count( $titles ) < 3 ) {
					$titles[] = $problem['title'] . ' ( ' . number_format_i18n( (int) $counts[ $code ] ) . ' )';
				}
			}
			?>
			<div class="ecv2-tab-notice ecsl2-callout is-<?php echo esc_attr( $tab['state'] ); ?>" role="note">
				<?php echo wp_easycart_admin_store_links::state_icon( $tab['state'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?>
				<div class="ecv2-tab-notice-text">
					<b>
					<?php
					/* translators: %s: number of photos */
					echo esc_html( sprintf( _n( 'Product photos: %s photo needs you', 'Product photos: %s photos need you', $tab['count'], 'wp-easycart' ), number_format_i18n( $tab['count'] ) ) );
					?>
					</b>
					<span><?php echo esc_html( implode( ' · ', $titles ) ); ?></span>
				</div>
				<a class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'See and fix them', 'wp-easycart' ); ?></a>
			</div>
			<?php
		}

		/** Draw the tab. */
		public static function render() {
			if ( ! self::can_view() ) {
				return;
			}
			include EC_PLUGIN_DIRECTORY . '/admin/template/status/product-photos/product-photos.php';
		}

		/** Assets, on this tab only. */
		public static function enqueue() {
			if ( ! self::is_page() || ! self::can_view() ) {
				return;
			}
			$base = plugins_url( '', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			wp_enqueue_style( 'wp_easycart_store_links_css', $base . '/admin/css/store-links-v2.css', array(), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_product_photos_css', $base . '/admin/css/product-photos-v2.css', array( 'wp_easycart_store_links_css' ), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_product_photo_measure_js', $base . '/admin/js/product-photo-measure-v2.js', array(), EC_CURRENT_VERSION, true );
			wp_enqueue_script( 'wp_easycart_product_photos_js', $base . '/admin/js/product-photos-v2.js', array( 'jquery', 'wp_easycart_product_photo_measure_js' ), EC_CURRENT_VERSION, true );
			$state = wp_easycart_product_photo_scan::state();
			wp_localize_script(
				'wp_easycart_product_photos_js',
				'wpecProductPhotos',
				array(
					'ajax'     => admin_url( 'admin-ajax.php' ),
					'nonce'    => wp_create_nonce( self::NONCE ),
					'filter'   => (string) self::filter(),
					'measure'  => class_exists( 'wp_easycart_product_photo_sizes' ) ? wp_easycart_product_photo_sizes::config( self::filter(), true ) : array(),
					'canFix'   => self::can_fix() ? 1 : 0,
					'scanned'  => (int) $state['done'],
					'running'  => wp_easycart_product_photo_scan::running() ? 1 : 0,
					/* the last scan was made with older checks: the page checks every photo again by itself ( the product shown first ) */
					'outdated' => wp_easycart_product_photo_scan::outdated() ? 1 : 0,
					'pro'      => self::pro(),
					'leeway'   => class_exists( 'WP_EasyCart_Photo_Frame' ) ? WP_EasyCart_Photo_Frame::LEEWAY : 0.26,
					'text'     => array(
						'checking'  => __( 'Checking photos…', 'wp-easycart' ),
						/* translators: 1: products read, 2: products */
						'progress'  => __( 'Checked %1$s of %2$s products', 'wp-easycart' ),
						'working'   => __( 'Working…', 'wp-easycart' ),
						'working_one' => __( 'Fixing it…', 'wp-easycart' ),
						/* translators: %s: photos */
						'fixing_all' => __( 'Fixing %s photos…', 'wp-easycart' ),
						/* what takes a while, by fix and by problem */
						'slow'      => array(
							'move_in'        => __( 'A photo from another site takes a few seconds.', 'wp-easycart' ),
							'outside'        => __( 'Photos from other sites take a few seconds each.', 'wp-easycart' ),
							'web_copy'       => __( 'A lighter copy takes a few seconds.', 'wp-easycart' ),
							'too_large'      => __( 'Each lighter copy takes a few seconds.', 'wp-easycart' ),
							'frame'          => __( 'A fitted copy takes a few seconds.', 'wp-easycart' ),
							'odd_shape'      => __( 'Each fitted copy takes a few seconds.', 'wp-easycart' ),
							'small_in_frame' => __( 'Each fitted copy takes a few seconds.', 'wp-easycart' ),
						),
						/* translators: 1: photos fixed, 2: photos */
						'fixed_of'  => __( '%1$s of %2$s fixed, going on…', 'wp-easycart' ),
						'close_on'  => __( 'Close ( it keeps going )', 'wp-easycart' ),
						'failed'    => __( 'That didn’t work. Check again, then try once more.', 'wp-easycart' ),
						'confirm'   => __( 'Fix it', 'wp-easycart' ),
						'only'      => __( 'Only this product', 'wp-easycart' ),
						'cancel'    => __( 'Cancel', 'wp-easycart' ),
						'products'  => __( 'Products that show it', 'wp-easycart' ),
						'locked'    => __( 'Managed by another service', 'wp-easycart' ),
						'before'    => __( 'Now', 'wp-easycart' ),
						'after'     => __( 'After', 'wp-easycart' ),
						/* translators: %s: photos left */
						'left'      => __( '%s left, going on…', 'wp-easycart' ),
						/* translators: %s: photos fixed */
						'fixed_all' => __( 'Fixed %s photos.', 'wp-easycart' ),
						/* translators: %s: photos */
						'not_fixed' => __( '%s need a look by hand.', 'wp-easycart' ),
						'undone'    => __( 'Put back.', 'wp-easycart' ),
						'undo'      => __( 'Undo', 'wp-easycart' ),
						'use_photo' => __( 'Use this photo', 'wp-easycart' ),
						'recommend' => __( 'Recommended', 'wp-easycart' ),
						'focus'     => __( 'Click the photo where the product is, so crops and cards keep it in view.', 'wp-easycart' ),
						'focus_set' => __( 'Focus point saved.', 'wp-easycart' ),
						'saved'     => __( 'Your store page uses this now.', 'wp-easycart' ),
						'before_l'  => __( 'Your store page now', 'wp-easycart' ),
						'after_l'   => __( 'After', 'wp-easycart' ),
						/* translators: %s: products */
						'products_n' => __( 'The %s products that show it', 'wp-easycart' ),
						'this_row'  => __( 'Listed here', 'wp-easycart' ),
						/* translators: %s: a problem's name, such as Very large file */
						'all_fixed' => __( '%s: all fixed', 'wp-easycart' ),
						'dismiss'   => __( 'Dismiss', 'wp-easycart' ),
						/* translators: %s: bytes, such as 1.2 MB */
						'cards_less' => __( 'Store cards load %s less.', 'wp-easycart' ),
						/* translators: %s: percentage points */
						'up'        => __( '+%s%%', 'wp-easycart' ),
						'undo_all'  => __( 'Undo all', 'wp-easycart' ),
						'measuring' => __( 'Measuring…', 'wp-easycart' ),
						'measured'  => __( 'Measured. The photo checks use it now.', 'wp-easycart' ),
						'no_measure' => __( 'Your product page wouldn’t open out of sight, so photos are still checked against 600 pixels.', 'wp-easycart' ),
						'no_page'   => __( 'There’s no product page to measure yet: switch on a product that has a photo, then try again.', 'wp-easycart' ),
						'no_found'  => __( 'No product with photos matches that.', 'wp-easycart' ),
					),
					'icons'    => self::js_icons(),
				)
			);
		}

		/**
		 * The icons the tab's script draws ( static markup ).
		 *
		 * @return array name => SVG.
		 */
		private static function js_icons() {
			$out = array();
			foreach ( array( 'check', 'check-circle', 'arrow', 'image', 'box', 'bang', 'zap', 'history', 'external', 'layers', 'grid', 'type', 'download', 'x', 'search', 'eye', 'target' ) as $name ) {
				$out[ $name ] = wp_easycart_admin_store_links::icon( $name );
			}
			return $out;
		}

		/**
		 * The problems in the tab's order, each with its words, icon, group ( needs | good ) and fix.
		 *
		 * @return array code => title, text ( the ⓘ ), icon, state, group, fix, fix_label, fix_all_label.
		 */
		public static function problems() {
			$rules = class_exists( 'wp_easycart_product_photo_scan' ) ? wp_easycart_product_photo_scan::rules() : array();
			$tiny  = isset( $rules['tiny'] ) ? (int) $rules['tiny'] : 500;
			$sizes = class_exists( 'wp_easycart_product_photo_sizes' ) ? wp_easycart_product_photo_sizes::facts() : array(
				'measured' => false,
				'page'     => 600,
				'sharp'    => 1200,
			);
			/* translators: 1: pixels, such as 536, 2: pixels, such as 1,072 */
			$small = sprintf( __( 'Your product page shows photos %1$s pixels wide. These photos are narrower, so it stretches them to fit and they look blurry on every screen. From %2$s pixels a photo looks sharp even on high-resolution screens. Add a bigger photo of the product.', 'wp-easycart' ), number_format_i18n( (int) $sizes['page'] ), number_format_i18n( (int) $sizes['sharp'] ) );
			if ( empty( $sizes['measured'] ) ) {
				$small .= ' ' . __( 'Until your product page is measured, photos are checked against 600 pixels.', 'wp-easycart' );
			}
			if ( class_exists( 'wp_easycart_product_photo_check' ) && wp_easycart_product_photo_check::sends_feed() ) {
				/* translators: %d: pixels */
				$small .= ' ' . sprintf( __( 'Google Shopping refuses photos under %d pixels from 2027.', 'wp-easycart' ), $tiny );
			}
			$list = array(
				'missing'        => array(
					'title' => __( 'Broken', 'wp-easycart' ),
					'text'  => __( 'The photo’s file is gone, its media library item was deleted, or its address answers Not found. Shoppers see an empty space.', 'wp-easycart' ),
					'icon'  => 'x',
					'state' => 'bad',
					'label' => __( 'Take it off the product', 'wp-easycart' ),
				),
				'small_copy'     => array(
					'title' => __( 'Using a small copy', 'wp-easycart' ),
					'text'  => __( 'The product points at one of WordPress’s smaller copies ( a name ending like -300x300 ) of a bigger photo, so its page and zoom look soft. The original is in your media library.', 'wp-easycart' ),
					'icon'  => 'image',
					'state' => 'warn',
					'label' => __( 'Use the original', 'wp-easycart' ),
				),
				'too_small'      => array(
					'title' => __( 'Stretched on your product page', 'wp-easycart' ),
					'text'  => $small,
					'icon'  => 'search',
					'state' => 'warn',
					'label' => '',
				),
				'too_large'      => array(
					'title' => __( 'Very large file', 'wp-easycart' ),
					'text'  => __( 'Over 3000 pixels or 2 MB. Zoom, the large view and Google load the whole file. A web copy looks the same and loads in a fraction of the time; the original stays in your media library.', 'wp-easycart' ),
					'icon'  => 'download',
					'state' => 'warn',
					'label' => __( 'Make a web copy', 'wp-easycart' ),
				),
				'outside'        => array(
					'title' => __( 'Not in the media library', 'wp-easycart' ),
					'text'  => __( 'In an old WP EasyCart folder or on another site, so WordPress never made smaller copies and every page loads the whole file. Moving it in copies it; the old file stays where it is.', 'wp-easycart' ),
					'icon'  => 'external',
					'state' => 'warn',
					'label' => __( 'Move into the media library', 'wp-easycart' ),
				),
				'no_copies'      => array(
					'title' => __( 'No smaller copies', 'wp-easycart' ),
					'text'  => __( 'A media library photo WordPress never made sizes for ( added by FTP, a sync or an import ), so every place loads the whole file.', 'wp-easycart' ),
					'icon'  => 'layers',
					'state' => 'warn',
					'label' => __( 'Make the copies', 'wp-easycart' ),
				),
				'odd_shape'      => array(
					'title' => __( 'Not your store’s shape', 'wp-easycart' ),
					'text'  => __( 'Much wider or taller than your cards, so store page rows don’t line up and cards cut or pad them. Fitting one makes a copy in your cards’ shape: the background extended, a crop around its focus, or the product trimmed and re-framed. The original is kept.', 'wp-easycart' ),
					'icon'  => 'grid',
					'state' => 'warn',
					/* translators: %s: a shape, such as square */
					'label' => sprintf( __( 'Fit to %s', 'wp-easycart' ), wp_easycart_product_photo_display::ratio_words( wp_easycart_product_photo_display::target_ratio() ) ),
				),
				'gallery_shape'  => array(
					'title' => __( 'Not their main photo’s shape', 'wp-easycart' ),
					'text'  => __( 'Your product page keeps one photo frame, the main photo’s shape, and shows every other photo of the product in it, each choice’s photos too. A photo in another shape shows with bars above and below it or beside it. Fitting one makes a copy in the main photo’s shape: the background extended, a crop around its focus, or the product trimmed and re-framed. The original is kept.', 'wp-easycart' ),
					'icon'  => 'swap',
					'state' => 'warn',
					'label' => __( 'Fit to the main photo’s shape', 'wp-easycart' ),
				),
				'no_alt'         => array(
					'title' => __( 'No alt text', 'wp-easycart' ),
					'text'  => __( 'Screen readers and search engines read nothing for these photos. The product’s name is a good start.', 'wp-easycart' ),
					'icon'  => 'type',
					'state' => 'info',
					'label' => __( 'Use the product’s name', 'wp-easycart' ),
				),
				'small_in_frame' => array(
					'title' => __( 'Product looks small', 'wp-easycart' ),
					'text'  => __( 'The product fills under half of its photo, while most of your products fill much more, so it looks smaller beside them. Trim and re-frame makes a copy where it fills as much as your other products do.', 'wp-easycart' ),
					'icon'  => 'target',
					'state' => 'info',
					'label' => __( 'Trim and re-frame', 'wp-easycart' ),
				),
				'blurry'         => array(
					'title' => __( 'Looks blurry', 'wp-easycart' ),
					'text'  => __( 'Much softer than your other photos: out of focus, shaken, or a small photo blown up. A sharper photo of the product is the only fix.', 'wp-easycart' ),
					'icon'  => 'eye',
					'state' => 'info',
					'label' => '',
				),
				'off_background' => array(
					'title' => __( 'Off-white background', 'wp-easycart' ),
					'text'  => __( 'Most of your main photos are on white; these are on another colour, so they stand out in a row.', 'wp-easycart' ),
					'icon'  => 'palette',
					'state' => 'info',
					'label' => '',
				),
				'duplicate'      => array(
					'title' => __( 'Added more than once', 'wp-easycart' ),
					'text'  => __( 'The same photo sits in your media library under different names. Nothing is wrong for shoppers; it only takes up space.', 'wp-easycart' ),
					'icon'  => 'layers',
					'state' => 'info',
					'label' => '',
				),
			);
			$out   = array();
			foreach ( $list as $code => $problem ) {
				$problem['group'] = in_array( $code, wp_easycart_product_photo_scan::CHECKS_NEEDS, true ) ? 'needs' : 'good';
				$problem['fix']   = '' !== $problem['label'] ? wp_easycart_product_photo_fixes::fix_for( $code ) : '';
				$out[ $code ]     = $problem;
			}
			/**
			 * The product photo problems as the tab shows them.
			 *
			 * @since 6.0.8
			 *
			 * @param array $out code => title, text, icon, state, label, group, fix.
			 */
			return apply_filters( 'wp_easycart_admin_product_photo_problems', $out );
		}

		/**
		 * The status tiles' numbers and the scan line.
		 *
		 * @return array
		 */
		public static function status() {
			$state   = wp_easycart_product_photo_scan::state();
			$summary = wp_easycart_product_photo_scan::summary( self::filter() );
			$good    = 0;
			foreach ( self::problems() as $code => $problem ) {
				if ( 'good' === $problem['group'] ) {
					$good += (int) $summary['counts'][ $code ];
				}
			}
			return array(
				'scanned'  => (int) $state['done'],
				'summary'  => $summary,
				'good'     => $good,
				'store'    => isset( $state['store'] ) ? (array) $state['store'] : array(),
				'products' => (int) $state['products'],
				/* what's shown is from a scan with older checks ( not the product just read again ) */
				'outdated' => wp_easycart_product_photo_scan::outdated() && ! ( self::$fresh && self::filter() ),
			);
		}

		/**
		 * One photo's row: its thumbnail, product, size and file chips, and its fix.
		 *
		 * @param object $photo   photos_with() row.
		 * @param string $code    The problem it is listed under.
		 * @param array  $problem problems()[ $code ].
		 * @return string HTML.
		 */
		public static function row_html( $photo, $code, $problem ) {
			$thumb = self::thumb( $photo );
			$edit  = self::edit_url( (int) $photo->product_id );
			$name  = '' !== trim( (string) $photo->title ) ? wp_strip_all_tags( (string) $photo->title ) : '#' . (int) $photo->product_id;
			$html  = '<li class="ecph-photo" data-key="' . esc_attr( $photo->photo_key ) . '" data-product="' . (int) $photo->product_id . '">';
			$html .= '<span class="ecph-thumb' . ( '' === $thumb ? ' is-empty' : '' ) . '">' . ( '' !== $thumb ? '<img src="' . esc_url( $thumb ) . '" alt="" loading="lazy" decoding="async">' : wp_easycart_admin_store_links::icon( 'image' ) ) . '</span>';
			$html .= '<span class="ecph-photo-main"><a class="ecph-photo-name" href="' . esc_url( $edit ) . '">' . esc_html( $name ) . '</a>';
			if ( (int) $photo->products > 1 ) {
				/* translators: %s: products */
				$html .= ' <span class="ecph-chip is-quiet">' . esc_html( sprintf( _n( 'on %s product', 'on %s products', (int) $photo->products, 'wp-easycart' ), number_format_i18n( (int) $photo->products ) ) ) . '</span>';
			}
			$html .= '<span class="ecph-facts">' . self::facts( $photo, $code ) . '</span></span>';
			$html .= '<span class="ecph-photo-act">';
			if ( '' !== $problem['fix'] && self::can_fix() && wp_easycart_product_photo_fixes::can( $problem['fix'], $photo ) ) {
				$html .= '<button type="button" class="ecv2-btn ecv2-btn-sm ecsl2-fixbtn" data-ecph-fix="' . esc_attr( $problem['fix'] ) . '" data-key="' . esc_attr( $photo->photo_key ) . '">' . wp_easycart_admin_store_links::icon( 'wand' ) . '<span>' . esc_html( $problem['label'] ) . '</span></button>';
			} else {
				$html .= '<a class="ecv2-btn ecv2-btn-sm ecsl2-fixbtn" href="' . esc_url( $edit . '&section=media' ) . '">' . wp_easycart_admin_store_links::icon( 'edit' ) . '<span>' . esc_html__( 'Change photos', 'wp-easycart' ) . '</span></a>';
			}
			$html .= '</span></li>';
			return $html;
		}

		/**
		 * A photo's chips: size, file, where it is.
		 *
		 * @param object $photo Row.
		 * @param string $code  Problem.
		 * @return string HTML.
		 */
		private static function facts( $photo, $code ) {
			$chips = array();
			if ( (int) $photo->width > 0 ) {
				$long    = max( (int) $photo->width, (int) $photo->height );
				$rules   = wp_easycart_product_photo_scan::rules();
				$tone    = ( 'too_small' === $code && $long < (int) $rules['tiny'] ) ? 'bad' : ( in_array( $code, array( 'too_small', 'too_large', 'small_copy' ), true ) ? 'warn' : 'quiet' );
				$chips[] = '<span class="ecph-chip is-' . $tone . '">' . esc_html( number_format_i18n( (int) $photo->width ) . ' × ' . number_format_i18n( (int) $photo->height ) ) . '</span>';
			}
			if ( (int) $photo->bytes > 0 ) {
				$chips[] = '<span class="ecph-chip is-' . ( 'too_large' === $code ? 'warn' : 'quiet' ) . '">' . esc_html( size_format( (int) $photo->bytes, (int) $photo->bytes >= MB_IN_BYTES ? 1 : 0 ) ) . '</span>';
			}
			$where = array(
				'media'   => __( 'Media library', 'wp-easycart' ),
				'folder'  => __( 'Old WP EasyCart folder', 'wp-easycart' ),
				'address' => __( 'Another site', 'wp-easycart' ),
			);
			if ( isset( $where[ $photo->source ] ) && 'media' !== $photo->source ) {
				$chips[] = '<span class="ecph-chip is-warn">' . esc_html( $where[ $photo->source ] ) . '</span>';
			}
			if ( 'set' === $photo->owner ) {
				$chips[] = '<span class="ecph-chip is-quiet">' . esc_html__( 'Option photo', 'wp-easycart' ) . '</span>';
			} elseif ( ! empty( $photo->is_main ) ) {
				$chips[] = '<span class="ecph-chip is-quiet">' . esc_html__( 'Main photo', 'wp-easycart' ) . '</span>';
			}
			if ( 'off_background' === $code && '' !== (string) $photo->edge ) {
				$chips[] = '<span class="ecph-chip is-quiet"><i class="ecph-swatch" style="background:' . esc_attr( sanitize_hex_color( (string) $photo->edge ) ) . '"></i>' . esc_html( strtoupper( (string) $photo->edge ) ) . '</span>';
			}
			if ( 'small_in_frame' === $code && (int) $photo->fill >= 0 ) {
				/* translators: %s: percent */
				$chips[] = '<span class="ecph-chip is-quiet">' . esc_html( sprintf( __( 'fills %s%%', 'wp-easycart' ), number_format_i18n( (int) $photo->fill ) ) ) . '</span>';
			}
			if ( 'odd_shape' === $code && (int) $photo->width > 0 && class_exists( 'WP_EasyCart_Photo_Frame' ) ) {
				$chips[] = '<span class="ecph-chip is-warn">' . esc_html( str_replace( ' / ', ':', (string) WP_EasyCart_Photo_Frame::css( (int) $photo->height / (int) $photo->width ) ) ) . '</span>';
			}
			return implode( ' ', $chips );
		}

		/**
		 * A small copy of the photo for its row.
		 *
		 * @param object $photo Row.
		 * @return string
		 */
		private static function thumb( $photo ) {
			if ( ! empty( $photo->missing ) ) {
				return '';
			}
			if ( 'media' === $photo->source && (int) $photo->attachment_id > 0 ) {
				$src = wp_get_attachment_image_src( (int) $photo->attachment_id, 'thumbnail' );
				return is_array( $src ) ? (string) $src[0] : '';
			}
			return (string) $photo->url;
		}

		/**
		 * One problem's card: icon, title, count, ⓘ, its first photos, Show more and Fix all.
		 *
		 * @param string $code    Problem.
		 * @param array  $problem problems()[ $code ].
		 * @param int    $count   Photos.
		 * @return string HTML.
		 */
		public static function problem_html( $code, $problem, $count ) {
			$photos = wp_easycart_product_photo_scan::photos_with( $code, self::SHOW, 0, self::filter() );
			$html   = '<section class="ecph-problem is-' . esc_attr( $problem['state'] ) . '" id="ecph_problem_' . esc_attr( $code ) . '" data-code="' . esc_attr( $code ) . '" data-count="' . (int) $count . '" aria-labelledby="ecph_title_' . esc_attr( $code ) . '">';
			$html  .= '<div class="ecph-problem-head"><span class="ecph-problem-ic is-' . esc_attr( $problem['state'] ) . '" aria-hidden="true">' . wp_easycart_admin_store_links::icon( $problem['icon'] ) . '</span>';
			$html  .= '<h3 id="ecph_title_' . esc_attr( $code ) . '">' . esc_html( $problem['title'] ) . ' <span class="ecsl2-count">' . esc_html( number_format_i18n( $count ) ) . '</span></h3>';
			/* translators: %s: a problem's name */
			$html .= wp_easycart_admin_store_links::tip( $problem['text'], sprintf( __( 'About %s', 'wp-easycart' ), $problem['title'] ) );
			if ( 'frame' === $problem['fix'] && self::can_fix() ) {
				// Every photo at once ( WP EasyCart PRO ) is the store's whole grid; one product's photos, and photos fitted to their own
				// product page's frame, are fitted one at a time.
				$html .= self::filter() || 'gallery_shape' === $code ? '' : self::grid_even_button( $code, $count );
			} elseif ( '' !== $problem['fix'] && self::can_fix() && $count > 1 ) {
				/* translators: %s: photos */
				$html .= '<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary ecsl2-fixbtn ecph-fix-all" data-ecph-fix-all="' . esc_attr( $code ) . '">' . wp_easycart_admin_store_links::icon( 'zap' ) . '<span>' . esc_html( sprintf( __( 'Fix all %s', 'wp-easycart' ), number_format_i18n( $count ) ) ) . '</span></button>';
			}
			$html .= '</div><ul class="ecph-photos">';
			foreach ( $photos as $photo ) {
				$html .= self::row_html( $photo, $code, $problem );
			}
			$html .= '</ul>';
			if ( 'too_small' === $code ) {
				$html .= self::size_chip();
			}
			if ( $count > self::SHOW ) {
				/* translators: %s: photos */
				$html .= '<button type="button" class="ecph-more" data-ecph-more="' . esc_attr( $code ) . '" data-offset="' . (int) self::SHOW . '">' . esc_html( sprintf( __( 'Show %s more', 'wp-easycart' ), number_format_i18n( $count - self::SHOW ) ) ) . '</button>';
			}
			$html .= '</section>';
			return $html;
		}

		/**
		 * What WP EasyCart PRO adds here ( Make the grid even, Frame on upload ): its answer to filter wp_easycart_product_photos_pro, with
		 * the state the buttons take on every other store.
		 *
		 * @return array state ( enabled | update | upsell ), ajax, nonce, grid_even, frame_upload.
		 */
		public static function pro() {
			/**
			 * WP EasyCart PRO's product photo tools: grid_even, frame_upload ( bool ), ajax ( its action ), nonce.
			 *
			 * @since 6.0.8
			 *
			 * @param array $pro Nothing on the Free plan.
			 */
			$pro = (array) apply_filters( 'wp_easycart_product_photos_pro', array() );
			if ( ! empty( $pro['grid_even'] ) ) {
				$pro['state'] = 'enabled';
				return $pro;
			}
			$update = class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::update_version( 'product_photos', 'grid_even' ) : '';
			return array(
				'state'  => '' !== $update ? 'update' : 'upsell',
				'update' => $update,
			);
		}

		/**
		 * A Pro button in its state: working, Update ( to the Plugins screen ) or the plan chip ( the trial first on the Free plan ).
		 *
		 * @param string $feature grid_even | frame_upload.
		 * @param string $label   Words.
		 * @param string $attrs   The working button's attributes.
		 * @param string $icon    Icon.
		 * @return string HTML.
		 */
		private static function pro_button( $feature, $label, $attrs, $icon = 'zap' ) {
			$pro = self::pro();
			if ( 'enabled' === $pro['state'] ) {
				return '<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary ecsl2-fixbtn"' . $attrs . '>' . wp_easycart_admin_store_links::icon( $icon ) . '<span>' . esc_html( $label ) . '</span></button>';
			}
			if ( 'update' === $pro['state'] ) {
				return '<a class="ecv2-btn ecv2-btn-sm ecsl2-fixbtn ecph-pro-lock" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . wp_easycart_admin_store_links::icon( $icon ) . '<span>' . esc_html( $label ) . '</span><span class="ecv2-chip ecv2-chip-plan is-update">' . esc_html__( 'Update', 'wp-easycart' ) . '</span></a>';
			}
			$chip = class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::badge_for( 'product_photos', 'pro', $feature ) : 'Pro';
			return '<button type="button" class="ecv2-btn ecv2-btn-sm ecsl2-fixbtn ecph-pro-lock" onclick="' . esc_attr( class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::onclick( 'product_photos', $feature ) : '' ) . '">' . wp_easycart_admin_store_links::icon( $icon ) . '<span>' . esc_html( $label ) . '</span><span class="ecv2-chip ecv2-chip-plan">' . esc_html( $chip ) . '</span></button>';
		}

		/**
		 * A framing problem's Fix all: Make the grid even ( WP EasyCart PRO ).
		 *
		 * @param string $code  odd_shape | small_in_frame.
		 * @param int    $count Photos.
		 * @return string HTML.
		 */
		private static function grid_even_button( $code, $count ) {
			if ( $count < 2 ) {
				return '';
			}
			/* translators: %s: photos */
			$label = 'odd_shape' === $code ? sprintf( __( 'Make the grid even ( %s )', 'wp-easycart' ), number_format_i18n( $count ) ) : sprintf( __( 'Re-frame all %s', 'wp-easycart' ), number_format_i18n( $count ) );
			return '<span class="ecph-fix-all">' . self::pro_button( 'grid_even', $label, ' data-ecph-pro-all="' . esc_attr( $code ) . '"' ) . '</span>';
		}

		/**
		 * The products whose main photos the display card draws: some that aren't the store's shape, then the newest.
		 *
		 * @return array[] url, ratio, title.
		 */
		private static function sample_cards() {
			global $wpdb;
			$table = wp_easycart_product_photo_scan::TABLE;
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is a constant.
			$odd = (array) $wpdb->get_results( "SELECT p.attachment_id, p.width, p.height, e.title FROM {$table} p JOIN ec_product e ON e.product_id = p.product_id WHERE p.is_main = 1 AND p.source = 'media' AND p.missing = 0 AND p.width > 0 AND e.activate_in_store = 1 AND FIND_IN_SET( 'odd_shape', p.problems ) ORDER BY e.product_id DESC LIMIT 3" );
			$new = (array) $wpdb->get_results( "SELECT p.attachment_id, p.width, p.height, e.title FROM {$table} p JOIN ec_product e ON e.product_id = p.product_id WHERE p.is_main = 1 AND p.source = 'media' AND p.missing = 0 AND p.width > 0 AND e.activate_in_store = 1 AND NOT FIND_IN_SET( 'odd_shape', p.problems ) ORDER BY e.product_id DESC LIMIT 6" );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$out = array();
			foreach ( array_slice( array_merge( $odd, $new ), 0, 6 ) as $row ) {
				$src = wp_get_attachment_image_src( (int) $row->attachment_id, 'medium' );
				if ( ! $src ) {
					continue;
				}
				$out[] = array(
					'url'   => (string) $src[0],
					'ratio' => round( (int) $row->height / max( 1, (int) $row->width ), 4 ),
					'title' => wp_strip_all_tags( (string) $row->title ),
				);
			}
			return $out;
		}

		/**
		 * How your store page shows photos: the card shape and fit, cards drawn as they'd look, Use on my store; Pro's Fit new photos as
		 * they're added.
		 */
		public static function print_display() {
			$status = self::status();
			if ( ! $status['scanned'] ) {
				return;
			}
			$shape  = wp_easycart_product_photo_display::shape();
			$fit    = wp_easycart_product_photo_display::fit();
			$cards  = self::sample_cards();
			$frames = array();
			foreach ( array( 'auto', 'square', 'portrait', 'landscape' ) as $one ) {
				$frame          = wp_easycart_product_photo_display::frame( $one );
				$frames[ $one ] = $frame ? (string) $frame['css'] : '';
			}
			echo '<section class="ecph-display" id="ecph_display" aria-labelledby="ecph_display_title" data-shape="' . esc_attr( $shape ) . '" data-fit="' . esc_attr( $fit ) . '" data-frames="' . esc_attr( wp_json_encode( $frames ) ) . '">';
			echo '<div class="ecph-display-head"><h3 id="ecph_display_title">' . wp_easycart_admin_store_links::icon( 'layout', 'ecsl2-i ecsl2-h-ic' ) . esc_html__( 'How your store page shows photos', 'wp-easycart' ) . '</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a static icon.
			echo wp_easycart_admin_store_links::tip( __( 'The card shape and fit change how cards show photos; no file changes, and you can switch back any time. Automatic uses the shape most of your photos share. Best fit fills the frame with photos close to its shape and shows the whole of the others.', 'wp-easycart' ), __( 'About how your store page shows photos', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- tip() escapes every value.
			echo '</div><div class="ecph-display-body"><div class="ecph-display-choices">';
			echo '<div class="ecph-choice" role="radiogroup" aria-label="' . esc_attr__( 'Card shape', 'wp-easycart' ) . '"><span class="ecph-choice-label">' . esc_html__( 'Card shape', 'wp-easycart' ) . '</span>';
			foreach ( wp_easycart_product_photo_display::SHAPES as $one ) {
				echo '<button type="button" role="radio" class="ecph-pill" data-ecph-shape="' . esc_attr( $one ) . '" aria-checked="' . ( $one === $shape ? 'true' : 'false' ) . '">' . esc_html( wp_easycart_product_photo_display::shape_label( $one ) ) . '</button>';
			}
			echo '</div><div class="ecph-choice" role="radiogroup" aria-label="' . esc_attr__( 'How photos fill the frame', 'wp-easycart' ) . '" id="ecph_fit_choice"' . ( 'original' === $shape ? ' hidden' : '' ) . '><span class="ecph-choice-label">' . esc_html__( 'Fit', 'wp-easycart' ) . '</span>';
			foreach ( wp_easycart_product_photo_display::FITS as $one ) {
				echo '<button type="button" role="radio" class="ecph-pill" data-ecph-fit="' . esc_attr( $one ) . '" aria-checked="' . ( $one === $fit ? 'true' : 'false' ) . '">' . esc_html( wp_easycart_product_photo_display::fit_label( $one ) ) . '</button>';
			}
			echo '</div>';
			if ( self::can_fix() ) {
				echo '<div class="ecph-display-act"><button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" id="ecph_display_save" disabled>' . esc_html__( 'Use on my store', 'wp-easycart' ) . '</button>';
				$on  = '1' === (string) get_option( 'ec_option_photo_frame_on_upload', '0' );
				$pro = self::pro();
				if ( 'enabled' === $pro['state'] && ! empty( $pro['frame_upload'] ) ) {
					echo '<label class="ecph-switch"' . ( 'original' === $shape ? ' hidden' : '' ) . ' id="ecph_upload_switch"><input type="checkbox" role="switch" id="ecph_frame_upload"' . checked( $on, true, false ) . '><span>' . esc_html__( 'Fit new photos as they’re added', 'wp-easycart' ) . '</span></label>';
				} else {
					echo '<span id="ecph_upload_switch">' . self::pro_button( 'frame_upload', __( 'Fit new photos as they’re added', 'wp-easycart' ), '', 'image' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pro_button() escapes every value.
				}
				echo '</div>';
			}
			echo '</div><div class="ecph-cards" aria-label="' . esc_attr__( 'Cards as your store page would show them', 'wp-easycart' ) . '">';
			foreach ( $cards as $card ) {
				echo '<figure class="ecph-card"><span class="ecph-card-photo"><img src="' . esc_url( $card['url'] ) . '" alt="" data-ratio="' . esc_attr( (string) $card['ratio'] ) . '" loading="lazy" decoding="async"></span><figcaption>' . esc_html( $card['title'] ) . '</figcaption></figure>';
			}
			echo '</div></div></section>';
		}

		/**
		 * Save the card shape and fit ( and WP EasyCart PRO's Fit new photos as they're added ) through the settings engine, listed in
		 * Recent changes with Undo.
		 */
		private static function save_display() {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by ecv2_product_photos_guard().
			$shape  = isset( $_POST['shape'] ) ? sanitize_key( wp_unslash( $_POST['shape'] ) ) : '';
			$fit    = isset( $_POST['fit'] ) ? sanitize_key( wp_unslash( $_POST['fit'] ) ) : '';
			$upload = isset( $_POST['frame_upload'] ) ? sanitize_key( wp_unslash( $_POST['frame_upload'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$writes = array();
			if ( in_array( $shape, wp_easycart_product_photo_display::SHAPES, true ) ) {
				$writes[ wp_easycart_product_photo_display::SHAPE_OPTION ] = $shape;
			}
			if ( in_array( $fit, wp_easycart_product_photo_display::FITS, true ) ) {
				$writes[ wp_easycart_product_photo_display::FIT_OPTION ] = $fit;
			}
			if ( in_array( $upload, array( '0', '1' ), true ) ) {
				$writes['ec_option_photo_frame_on_upload'] = $upload;
			}
			if ( ! $writes || ! class_exists( 'wp_easycart_admin_setup_area' ) ) {
				wp_send_json_error( array( 'message' => __( 'That setting can’t be changed here.', 'wp-easycart' ) ) );
			}
			if ( ! class_exists( 'wp_easycart_settings_history' ) && function_exists( 'wp_easycart_settings_history_load' ) ) {
				wp_easycart_settings_history_load();
			}
			foreach ( $writes as $key => $value ) {
				$done = wp_easycart_admin_setup_area::write_setting( 'design', $key, $value );
				if ( is_wp_error( $done ) ) {
					wp_easycart_settings_history::commit( 'product-photos' );
					wp_send_json_error( array( 'message' => $done->get_error_message() ) );
				}
			}
			wp_easycart_settings_history::commit( 'product-photos' );
			/* the shape check follows the cards' frame */
			wp_easycart_product_photo_scan::finish();
			wp_send_json_success( array( 'parts' => self::parts() ) );
		}

		/**
		 * A product's editor address.
		 *
		 * @param int $product_id Product.
		 * @return string
		 */
		public static function edit_url( $product_id ) {
			return admin_url( 'admin.php?page=wp-easycart-products&subpage=products&ec_admin_form_action=edit&product_id=' . (int) $product_id . '&wp_easycart_nonce=' . wp_create_nonce( 'wp-easycart-action-edit' ) );
		}

		/**
		 * A registry row's photo, checked as the product editor checks it ( its facts before a fix ).
		 *
		 * @param object $row A registry row.
		 * @return array|null
		 */
		public static function check_of_row( $row ) {
			if ( ! class_exists( 'wp_easycart_product_photo_check' ) || ! empty( $row->missing ) ) {
				return null;
			}
			$source = 'media' === $row->source && (int) $row->attachment_id > 0 && ! preg_match( '/-\d+x\d+\.[a-z0-9]+(?:[?#].*)?$/i', (string) $row->url ) ? (int) $row->attachment_id : (string) $row->value;
			$check  = wp_easycart_product_photo_check::check(
				$source,
				array(
					'slot'    => preg_match( '/^image([1-5])$/', (string) $row->field, $m ) ? (int) $m[1] : 1,
					'main'    => ! empty( $row->is_main ),
					'gallery' => empty( $row->is_main ) ? wp_easycart_product_photo_scan::page_frame( (int) $row->product_id ) : 0,
				)
			);
			return is_wp_error( $check ) ? null : $check;
		}

		/**
		 * A photo's rows with the one a problem is about first ( gallery_shape: a row that is not a main photo ), one product's alone when asked.
		 *
		 * @param object[] $rows       Registry rows of one photo.
		 * @param string   $problem    The problem the fix was asked for.
		 * @param int      $product_id Only this product ( 0 = every product ).
		 * @return object[]
		 */
		private static function rows_for( $rows, $problem, $product_id = 0 ) {
			$rows = array_values(
				array_filter(
					(array) $rows,
					function ( $row ) use ( $product_id ) {
						return ! $product_id || (int) $row->product_id === (int) $product_id;
					}
				)
			);
			if ( 'gallery_shape' === $problem ) {
				usort(
					$rows,
					function ( $a, $b ) {
						return (int) ! empty( $a->is_main ) - (int) ! empty( $b->is_main );
					}
				);
			}
			return $rows;
		}

		/**
		 * The photo a fix left, checked: the new photo, or the same one ( its copies, its alt text ); null when the fix took it off.
		 *
		 * @param string   $fix    Fix.
		 * @param array    $result wp_easycart_product_photo_fixes::run()'s answer.
		 * @param object[] $rows   The photo's registry rows before the fix.
		 * @return array|null
		 */
		private static function check_after( $fix, $result, $rows ) {
			if ( 'remove' === $fix || ! $rows || ! class_exists( 'wp_easycart_product_photo_check' ) ) {
				return null;
			}
			$id = (int) $result['attachment_id'] > 0 ? (int) $result['attachment_id'] : (int) $rows[0]->attachment_id;
			if ( ! $id ) {
				return null;
			}
			$check = wp_easycart_product_photo_check::check(
				$id,
				array(
					'main'    => ! empty( $rows[0]->is_main ),
					'gallery' => empty( $rows[0]->is_main ) ? wp_easycart_product_photo_scan::page_frame( (int) $rows[0]->product_id ) : 0,
				)
			);
			return is_wp_error( $check ) ? null : $check;
		}

		/**
		 * A fixed photo's row, where it was listed: the photo before and after, what the fix improved, Undo.
		 *
		 * @param object     $row     The photo's registry row before the fix.
		 * @param array|null $after   The photo after, checked.
		 * @param array[]    $gains   wp_easycart_product_photo_check::gains().
		 * @param string     $message What was done.
		 * @param string     $batch   The history batch ( Undo ).
		 * @return string HTML.
		 */
		public static function done_html( $row, $after, $gains, $message, $batch ) {
			$icons = array(
				'shape'   => 'grid',
				'size'    => 'image',
				'library' => 'check-circle',
				'speed'   => 'zap',
				'weight'  => 'download',
				'alt'     => 'type',
				'fixed'   => 'check-circle',
			);
			global $wpdb;
			$title = isset( $row->title ) ? (string) $row->title : (string) $wpdb->get_var( $wpdb->prepare( 'SELECT title FROM ec_product WHERE product_id = %d', (int) $row->product_id ) );
			$name  = '' !== trim( $title ) ? wp_strip_all_tags( $title ) : '#' . (int) $row->product_id;
			$was   = wp_easycart_product_photo_fixes::thumb_of( $row );
			$now   = $after ? (string) $after['thumb'] : '';
			$html  = '<li class="ecph-photo is-fixed" data-key="' . esc_attr( $row->photo_key ) . '" tabindex="-1">';
			$html .= '<span class="ecph-swap" aria-hidden="true"><span class="ecph-thumb is-was' . ( '' === $was ? ' is-empty' : '' ) . '">' . ( '' !== $was ? '<img src="' . esc_url( $was ) . '" alt="" decoding="async">' : wp_easycart_admin_store_links::icon( 'image' ) ) . '</span>';
			$html .= '<span class="ecph-swap-arrow">' . wp_easycart_admin_store_links::icon( 'arrow' ) . '</span>';
			$html .= '<span class="ecph-thumb is-now' . ( '' === $now ? ' is-empty' : '' ) . '">' . ( '' !== $now ? '<img src="' . esc_url( $now ) . '" alt="" decoding="async">' : wp_easycart_admin_store_links::icon( 'check' ) ) . '<i class="ecph-swap-ok">' . wp_easycart_admin_store_links::icon( 'check' ) . '</i></span></span>';
			$html .= '<span class="ecph-photo-main"><span class="ecph-photo-name">' . esc_html( $name ) . '</span> <span class="ecph-chip is-ok">' . wp_easycart_admin_store_links::icon( 'check' ) . esc_html__( 'Fixed', 'wp-easycart' ) . '</span>';
			$html .= '<span class="screen-reader-text">' . esc_html( $message ) . '</span>';
			if ( $gains ) {
				$html .= '<ul class="ecph-gains">';
				foreach ( $gains as $gain ) {
					$html .= '<li class="is-' . esc_attr( $gain['kind'] ) . '">' . wp_easycart_admin_store_links::icon( isset( $icons[ $gain['kind'] ] ) ? $icons[ $gain['kind'] ] : 'check-circle' ) . '<span>' . esc_html( $gain['text'] ) . '</span></li>';
				}
				$html .= '</ul>';
			} else {
				$html .= '<span class="ecph-facts">' . esc_html( $message ) . '</span>';
			}
			$html .= '</span><span class="ecph-photo-act">';
			if ( '' !== $batch ) {
				$html .= '<button type="button" class="ecv2-btn ecv2-btn-sm" data-ecph-undo data-batch="' . esc_attr( $batch ) . '">' . wp_easycart_admin_store_links::icon( 'history' ) . '<span>' . esc_html__( 'Undo', 'wp-easycart' ) . '</span></button>';
			}
			$html .= '</span></li>';
			return $html;
		}

		/**
		 * The tab's parts that are drawn again after a scan, a fix or an Undo.
		 *
		 * @return array status, needs, good, history ( HTML ), tab ( count, state ).
		 */
		public static function parts() {
			wp_easycart_product_photo_scan::forget();
			$out = array(
				'status'  => self::capture( array( __CLASS__, 'print_status' ) ),
				'display' => self::capture( array( __CLASS__, 'print_display' ) ),
				'needs'   => self::capture( array( __CLASS__, 'print_group' ), 'needs' ),
				'good'    => self::capture( array( __CLASS__, 'print_group' ), 'good' ),
				'history' => self::capture( array( __CLASS__, 'print_history' ) ),
				'tab'     => self::tab_count(),
			);
			return $out;
		}

		/**
		 * What a printer prints.
		 *
		 * @param callable $printer Printer.
		 * @param mixed    $arg     Its argument.
		 * @return string
		 */
		private static function capture( $printer, $arg = null ) {
			ob_start();
			if ( null === $arg ) {
				call_user_func( $printer );
			} else {
				call_user_func( $printer, $arg );
			}
			return (string) ob_get_clean();
		}

		/**
		 * The status tiles: photos checked, need you, good to know, what web copies would save, products with no photo.
		 */
		public static function print_status() {
			$status  = self::status();
			$summary = $status['summary'];
			$only    = self::filter();
			if ( ! $status['scanned'] ) {
				echo '<div class="ecph-start"><span class="ecph-start-ic" aria-hidden="true">' . wp_easycart_admin_store_links::icon( 'image' ) . '</span><div><b>' . esc_html__( 'Check every product photo', 'wp-easycart' ) . '</b><p>' . esc_html__( 'Finds broken, small, very large and oddly shaped photos, and fixes most in one click. Your photos are only read.', 'wp-easycart' ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a static icon.
				echo '<button type="button" class="ecv2-btn ecv2-btn-primary ecsl2-fixbtn" data-ecph-scan="start">' . wp_easycart_admin_store_links::icon( 'activity' ) . '<span>' . esc_html__( 'Check photos', 'wp-easycart' ) . '</span></button></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a static icon.
				return;
			}
			$ago   = human_time_diff( (int) $status['scanned'], time() );
			$tiles = array(
				array(
					'icon'  => 'image',
					'state' => 'info',
					'value' => number_format_i18n( (int) $summary['photos'] ),
					/* translators: %s: products */
					'label' => sprintf( _n( 'photos on %s product', 'photos on %s products', (int) $summary['products'], 'wp-easycart' ), number_format_i18n( (int) $summary['products'] ) ),
					/* translators: %s: a time, such as 8 minutes */
					'tip'   => sprintf( __( 'Every photo a product uses, its option photos included. Checked %s ago, and again every night and whenever a product is saved.', 'wp-easycart' ), $ago ),
					'href'  => '',
				),
				array(
					'icon'  => $summary['needs'] ? ( $summary['counts']['missing'] ? 'x' : 'bang' ) : 'check',
					'state' => $summary['needs'] ? ( $summary['counts']['missing'] ? 'bad' : 'warn' ) : 'ok',
					'value' => number_format_i18n( (int) $summary['needs'] ),
					'label' => __( 'need you', 'wp-easycart' ),
					/* translators: %s: products */
					'tip'   => sprintf( _n( 'Photos shoppers see as broken, soft, slow or out of line, on %s product.', 'Photos shoppers see as broken, soft, slow or out of line, on %s products.', (int) $summary['products_needing'], 'wp-easycart' ), number_format_i18n( (int) $summary['products_needing'] ) ),
					'href'  => '#ecph_needs',
				),
				array(
					'icon'  => 'i',
					'state' => 'info',
					'value' => number_format_i18n( (int) $status['good'] ),
					'label' => __( 'good to know', 'wp-easycart' ),
					'tip'   => __( 'Worth a look when you have time: alt text, backgrounds, how much of the photo the product fills.', 'wp-easycart' ),
					'href'  => '#ecph_good',
				),
			);
			if ( (int) $summary['saved'] > 0 ) {
				$tiles[] = array(
					'icon'  => 'download',
					'state' => 'warn',
					'value' => size_format( (int) $summary['saved'], 1 ),
					'label' => __( 'web copies would save', 'wp-easycart' ),
					'tip'   => __( 'Roughly what web copies of the very large files would take off each visit that opens them ( zoom, the large view, Google ).', 'wp-easycart' ),
					'href'  => '#ecph_problem_too_large',
				);
			}
			if ( (int) $summary['no_photo'] > 0 ) {
				$tiles[] = array(
					'icon'  => 'box',
					'state' => 'warn',
					'value' => number_format_i18n( (int) $summary['no_photo'] ),
					'label' => __( 'active products with no photo', 'wp-easycart' ),
					'tip'   => __( 'Shoppers see the store’s placeholder for them. The products list’s No image tile lists them.', 'wp-easycart' ),
					'href'  => admin_url( 'admin.php?page=wp-easycart-products&subpage=products&health_filter=no_image' ),
				);
			}
			$photos = (int) $summary['photos'];
			$ready  = $photos > 0 ? (int) floor( 100 * max( 0, $photos - (int) $summary['needs'] ) / $photos ) : 100;
			$left   = (int) $summary['needs'];
			self::print_filter();
			if ( $status['outdated'] ) {
				/* a scan with older checks never says the photos are ready: the page checks them again by itself ( product-photos-v2.js ) */
				echo '<div class="ecph-health is-checking" id="ecph_checking"><span class="ecph-ring" aria-hidden="true"><b><span class="ecsl2-sic is-wait">' . wp_easycart_admin_store_links::icon( 'spinner' ) . '</span></b></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a static icon.
				echo '<span class="ecph-health-words"><b class="ecph-health-title">' . esc_html( $only ? __( 'Checking this product’s photos again', 'wp-easycart' ) : __( 'Checking your product photos again', 'wp-easycart' ) ) . '</b><span class="ecph-health-sub">';
				/* translators: %s: a time, such as 3 hours */
				echo esc_html( sprintf( __( 'This update checks photos in new ways. Until it finishes, the numbers below are from the last check, %s ago.', 'wp-easycart' ), $ago ) );
				echo '</span></span></div>';
			} else {
				echo '<div class="ecph-health' . ( $left ? '' : ' is-all' ) . '" data-score="' . (int) $ready . '" data-left="' . (int) $left . '">';
				echo '<span class="ecph-ring" style="--p:' . (int) $ready . '" aria-hidden="true"><b>' . esc_html( number_format_i18n( $ready ) ) . '%</b></span>';
				echo '<span class="ecph-health-words"><b class="ecph-health-title">';
				if ( $only ) {
					if ( $left ) {
						/* translators: %s: percent */
						echo esc_html( sprintf( __( '%s%% of this product’s photos are ready', 'wp-easycart' ), number_format_i18n( $ready ) ) );
					} else {
						esc_html_e( 'Every photo of this product is ready', 'wp-easycart' );
					}
				} elseif ( $left ) {
					/* translators: %s: percent */
					echo esc_html( sprintf( __( '%s%% of your product photos are ready', 'wp-easycart' ), number_format_i18n( $ready ) ) );
				} else {
					esc_html_e( 'Every product photo is ready', 'wp-easycart' );
				}
				echo '</b><span class="ecph-health-sub">';
				if ( $left ) {
					/* translators: %s: photos */
					echo esc_html( sprintf( _n( '%s photo left to fix. Each one you fix makes your store look and load better.', '%s photos left to fix. Each one you fix makes your store look and load better.', $left, 'wp-easycart' ), number_format_i18n( $left ) ) );
				} else {
					esc_html_e( 'Shoppers see every product sharp, in line and quick to load.', 'wp-easycart' );
				}
				echo '</span></span><span class="ecph-health-up" aria-live="polite"></span></div>';
			}
			echo '<div class="ecph-tiles">';
			foreach ( $tiles as $tile ) {
				list( $attrs, $after ) = wp_easycart_admin_store_links::described( $tile['tip'] );
				$tag                   = '' !== $tile['href'] ? 'a' : 'div';
				echo '<' . $tag . ' class="ecph-tile is-' . esc_attr( $tile['state'] ) . '"' . ( 'a' === $tag ? ' href="' . esc_url( $tile['href'] ) . '"' : ' tabindex="0"' ) . $attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $tag is a or div; $attrs is escaped by described().
				echo '<span class="ecph-tile-ic is-' . esc_attr( $tile['state'] ) . '" aria-hidden="true">' . wp_easycart_admin_store_links::icon( $tile['icon'] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a static icon.
				echo '<span class="ecph-tile-num">' . esc_html( $tile['value'] ) . '</span><span class="ecph-tile-label">' . esc_html( $tile['label'] ) . '</span></' . $tag . '>' . $after; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $tag is a or div; $after is escaped by described().
			}
			echo '</div>';
			self::print_sizes();
			if ( ! $only && ! empty( $status['store']['main'] ) && class_exists( 'WP_EasyCart_Photo_Frame' ) ) {
				self::print_shapes( $status['store'] );
			}
		}

		/**
		 * One product's photos ( the product editor's All photos link, or a product found here ): its picture, name and SKU, Edit the
		 * product and Show every product. Without one, nothing ( the header's search finds one ).
		 */
		public static function print_filter() {
			$only = self::filter();
			if ( ! $only ) {
				return;
			}
			$row   = self::product_row( $only );
			$thumb = self::product_thumb( $row );
			$name  = $row && '' !== trim( (string) $row->title ) ? wp_strip_all_tags( (string) $row->title ) : '#' . (int) $only;
			echo '<div class="ecph-filter" id="ecph_filter" role="region" aria-label="' . esc_attr__( 'Showing one product', 'wp-easycart' ) . '" data-product="' . (int) $only . '">';
			echo '<span class="ecph-filter-ic" aria-hidden="true">' . wp_easycart_admin_store_links::icon( 'filter' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a static icon.
			echo '<span class="ecph-thumb' . ( '' === $thumb ? ' is-empty' : '' ) . '">' . ( '' !== $thumb ? '<img src="' . esc_url( $thumb ) . '" alt="" decoding="async">' : wp_easycart_admin_store_links::icon( 'image' ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above, the icon is static.
			echo '<span class="ecph-filter-words"><small>' . esc_html__( 'Photos of', 'wp-easycart' ) . '</small><b>' . esc_html( $name ) . '</b>';
			if ( $row && '' !== (string) $row->model_number ) {
				echo ' <span class="ecph-chip is-quiet">' . esc_html( (string) $row->model_number ) . '</span>';
			}
			echo '</span><span class="ecph-filter-acts">';
			echo '<a class="ecv2-btn ecv2-btn-sm ecsl2-fixbtn" href="' . esc_url( self::edit_url( $only ) . '&section=media' ) . '">' . wp_easycart_admin_store_links::icon( 'edit' ) . '<span>' . esc_html__( 'Edit the product', 'wp-easycart' ) . '</span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a static icon.
			echo '<a class="ecv2-btn ecv2-btn-sm ecsl2-fixbtn" href="' . esc_url( self::url() ) . '" data-ecph-all>' . wp_easycart_admin_store_links::icon( 'x' ) . '<span>' . esc_html__( 'Show every product', 'wp-easycart' ) . '</span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a static icon.
			echo '</span></div>';
		}

		/**
		 * The header's product search: a combobox that lists products with photos as their name or SKU is typed, and shows one
		 * product's photos ( a link each, so it works without a script ).
		 */
		public static function print_find() {
			echo '<div class="ecph-find" id="ecph_find_wrap">';
			echo '<label class="screen-reader-text" for="ecph_find">' . esc_html__( 'Show one product’s photos', 'wp-easycart' ) . '</label>';
			echo '<span class="ecph-find-ic" aria-hidden="true">' . wp_easycart_admin_store_links::icon( 'search' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a static icon.
			echo '<input type="search" id="ecph_find" class="ecph-find-input" placeholder="' . esc_attr__( 'One product’s photos…', 'wp-easycart' ) . '" autocomplete="off" spellcheck="false" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="ecph_find_list" data-lpignore="true" data-1p-ignore data-bwignore data-form-type="other">';
			echo '<ul class="ecph-find-list" id="ecph_find_list" role="listbox" aria-label="' . esc_attr__( 'Products', 'wp-easycart' ) . '" hidden></ul>';
			echo '</div>';
		}

		/**
		 * The product page's photo box as measured on the store: its width, the store cards', when, Measure again; measuring
		 * ( a script opens the store's pages out of sight ) while it is stale.
		 */
		public static function print_sizes() {
			if ( ! class_exists( 'wp_easycart_product_photo_sizes' ) ) {
				return;
			}
			$facts = wp_easycart_product_photo_sizes::facts();
			$stale = wp_easycart_product_photo_sizes::stale();
			echo '<div class="ecph-sizes' . ( $facts['measured'] ? '' : ' is-default' ) . '" id="ecph_sizes" data-stale="' . ( $stale ? '1' : '0' ) . '">';
			echo '<span class="ecph-sizes-ic" aria-hidden="true">' . wp_easycart_admin_store_links::icon( 'monitor' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a static icon.
			echo '<span class="ecph-sizes-words">';
			if ( $facts['measured'] ) {
				/* translators: %s: pixels, such as 536 */
				echo '<span class="ecph-sizes-fact">' . wp_kses( sprintf( __( 'Product page photos: %s wide', 'wp-easycart' ), '<b>' . esc_html( number_format_i18n( $facts['page'] ) ) . 'px</b>' ), array( 'b' => array() ) ) . '</span>';
				/* translators: %s: pixels, such as 270 */
				echo '<span class="ecph-sizes-fact">' . wp_kses( sprintf( __( 'Store cards: %s', 'wp-easycart' ), '<b>' . esc_html( number_format_i18n( $facts['card'] ) ) . 'px</b>' ), array( 'b' => array() ) ) . '</span>';
				/* translators: %s: pixels, such as 1,072 */
				echo '<span class="ecph-sizes-fact is-quiet">' . esc_html( sprintf( __( 'Sharp on every screen from %spx', 'wp-easycart' ), number_format_i18n( $facts['sharp'] ) ) ) . '</span>';
				/* translators: 1: a time, such as 2 days, 2: pixels, such as 536, 3: pixels, such as 1,072 */
				$tip = sprintf( __( 'Measured on your store %1$s ago: one of your product pages and your store page were opened out of sight, as wide as a laptop screen. A photo narrower than %2$s pixels is stretched on your product page and looks blurry; from %3$s pixels it looks sharp even on high-resolution screens. Measured again after a theme change, a change to your product page’s columns, and every 30 days.', 'wp-easycart' ), $facts['when'], number_format_i18n( $facts['page'] ), number_format_i18n( $facts['sharp'] ) );
			} elseif ( $stale ) {
				echo '<span class="ecph-sizes-fact" role="status">' . esc_html__( 'Measuring how wide your product page shows photos…', 'wp-easycart' ) . '</span>';
				$tip = __( 'One of your product pages and your store page are opened out of sight, as wide as a laptop screen, to see how wide your theme shows photos. Until then photos are checked against a 600 pixel product page.', 'wp-easycart' );
			} else {
				echo '<span class="ecph-sizes-fact">' . esc_html__( 'Product page photos: about 600px wide ( not measured )', 'wp-easycart' ) . '</span>';
				$tip = 'blocked' === $facts['fail'] ? __( 'Your product page wouldn’t open out of sight ( a security setting stops it opening in a frame ), so photos are checked against a 600 pixel product page.', 'wp-easycart' ) : __( 'No product page with a photo was found to measure, so photos are checked against a 600 pixel product page.', 'wp-easycart' );
			}
			echo wp_easycart_admin_store_links::tip( $tip, __( 'About how it was measured', 'wp-easycart' ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- tip() escapes every value.
			list( $attrs, $after ) = wp_easycart_admin_store_links::described( __( 'Opens your product page out of sight and measures its photos again.', 'wp-easycart' ) );
			echo '<button type="button" class="ecv2-btn ecv2-btn-sm ecsl2-fixbtn" data-ecph-measure' . $attrs . '>' . wp_easycart_admin_store_links::icon( 'refresh' ) . '<span>' . esc_html__( 'Measure again', 'wp-easycart' ) . '</span></button>' . $after; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs and $after are escaped by described(), the icon is static.
			echo '</div>';
		}

		/**
		 * The product page's box as a chip on the too_small card ( what "stretched" is measured against ).
		 *
		 * @return string HTML.
		 */
		private static function size_chip() {
			if ( ! class_exists( 'wp_easycart_product_photo_sizes' ) ) {
				return '';
			}
			$facts = wp_easycart_product_photo_sizes::facts();
			/* translators: %s: pixels, such as 536 */
			$words = $facts['measured'] ? sprintf( __( 'Your product page: %spx wide', 'wp-easycart' ), number_format_i18n( $facts['page'] ) ) : __( 'Your product page: about 600px ( not measured )', 'wp-easycart' );
			return '<p class="ecph-problem-note">' . wp_easycart_admin_store_links::icon( 'monitor' ) . '<span>' . esc_html( $words ) . '</span></p>';
		}

		/**
		 * The main photos' shapes as one bar: the store's shape and how many share it.
		 *
		 * @param array $store The scan's store values.
		 */
		private static function print_shapes( $store ) {
			$shapes = isset( $store['shapes'] ) ? (array) $store['shapes'] : array();
			$total  = array_sum( $shapes );
			if ( $total < 2 ) {
				return;
			}
			$names = array(
				'1'      => __( 'square', 'wp-easycart' ),
				'4 / 5'  => __( 'portrait', 'wp-easycart' ),
				'3 / 4'  => __( 'portrait', 'wp-easycart' ),
				'2 / 3'  => __( 'tall', 'wp-easycart' ),
				'4 / 3'  => __( 'landscape', 'wp-easycart' ),
				'3 / 2'  => __( 'landscape', 'wp-easycart' ),
				'16 / 9' => __( 'wide', 'wp-easycart' ),
			);
			$main  = (string) $store['css'];
			$share = isset( $shapes[ $main ] ) ? (int) round( 100 * $shapes[ $main ] / $total ) : 0;
			echo '<div class="ecph-shapes"><span class="ecph-shapes-lead">' . wp_easycart_admin_store_links::icon( 'grid' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a static icon.
			/* translators: 1: a shape, such as 1:1, 2: its name, 3: percent */
			echo '<span>' . esc_html( sprintf( __( 'Your store’s shape: %1$s %2$s · %3$s%% of main photos', 'wp-easycart' ), str_replace( ' / ', ':', $main ), isset( $names[ $main ] ) ? $names[ $main ] : '', number_format_i18n( $share ) ) ) . '</span>';
			echo wp_easycart_admin_store_links::tip( __( 'The shape most of your main photos share. Store page rows line up when every main photo has it; the ones that are much wider or taller are listed under Not your store’s shape.', 'wp-easycart' ), __( 'About your store’s shape', 'wp-easycart' ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- tip() escapes every value.
			echo '<span class="ecph-shapes-bar" role="img" aria-label="' . esc_attr__( 'Main photos by shape', 'wp-easycart' ) . '">';
			foreach ( $shapes as $css => $count ) {
				$width = max( 2, (int) round( 100 * $count / $total ) );
				/* translators: 1: a shape, 2: photos */
				$label                 = sprintf( __( '%1$s · %2$s', 'wp-easycart' ), str_replace( ' / ', ':', (string) $css ), number_format_i18n( (int) $count ) );
				list( $attrs, $after ) = wp_easycart_admin_store_links::described( $label );
				echo '<span class="ecph-shape' . ( (string) $css === $main ? ' is-main' : '' ) . '" style="width:' . (int) $width . '%" tabindex="0"' . $attrs . '>' . ( $width >= 12 ? esc_html( str_replace( ' / ', ':', (string) $css ) ) : '' ) . '</span>' . $after; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs and $after are escaped by described().
			}
			echo '</span></div>';
		}

		/**
		 * One group of problem cards: needs ( Needs you ) or good ( Good to know ).
		 *
		 * @param string $group needs | good.
		 */
		public static function print_group( $group ) {
			$status = self::status();
			if ( ! $status['scanned'] ) {
				return;
			}
			$counts = $status['summary']['counts'];
			$cards  = '';
			foreach ( self::problems() as $code => $problem ) {
				if ( $problem['group'] === $group && ! empty( $counts[ $code ] ) ) {
					$cards .= self::problem_html( $code, $problem, (int) $counts[ $code ] );
				}
			}
			if ( '' === $cards ) {
				if ( 'needs' === $group ) {
					$words = self::filter() ? __( 'No photo of this product needs you. Every one loads, is big enough and is in your media library.', 'wp-easycart' ) : __( 'No photo needs you. Every one loads, is big enough and is in your media library.', 'wp-easycart' );
					echo '<div class="ecph-allgood">' . wp_easycart_admin_store_links::state_icon( 'ok' ) . '<span>' . esc_html( $words ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a static icon.
				}
				return;
			}
			echo $cards; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- problem_html() escapes every value.
		}
		/**
		 * Recent changes made here ( the settings history's rows for this page ).
		 */
		public static function print_history() {
			if ( ! class_exists( 'wp_easycart_settings_history' ) && function_exists( 'wp_easycart_settings_history_load' ) ) {
				wp_easycart_settings_history_load();
			}
			if ( ! class_exists( 'wp_easycart_settings_history' ) || ! wp_easycart_settings_history::ready() || ! class_exists( 'wp_easycart_admin_setup' ) ) {
				return;
			}
			wp_easycart_admin_setup::print_history(
				array(
					'limit'   => 5,
					'pages'   => array( 'product-photos' ),
					'sources' => array( 'product-photos' ), /* the card shape and fit, saved here on Settings › Design */
				)
			);
		}

		/**
		 * AJAX: do = step | start | list | preview | fix | fix_all | undo.
		 */
		public static function ajax() {
			if ( ! ecv2_product_photos_guard() ) {
				wp_send_json_error( array( 'message' => __( 'That page has expired. Reload it and try again.', 'wp-easycart' ) ), 403 );
			}
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by ecv2_product_photos_guard().
			$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			$key  = isset( $_POST['key'] ) ? preg_replace( '/[^a-f0-9]/', '', strtolower( sanitize_text_field( wp_unslash( $_POST['key'] ) ) ) ) : '';
			$fix  = isset( $_POST['fix'] ) ? sanitize_key( wp_unslash( $_POST['fix'] ) ) : '';
			$code = isset( $_POST['code'] ) ? sanitize_key( wp_unslash( $_POST['code'] ) ) : '';
			$only = isset( $_POST['product'] ) ? absint( wp_unslash( $_POST['product'] ) ) : 0;
			$at   = isset( $_POST['offset'] ) ? absint( wp_unslash( $_POST['offset'] ) ) : 0;
			$undo = isset( $_POST['batch'] ) ? sanitize_key( wp_unslash( $_POST['batch'] ) ) : '';
			/* Fix all: the photos its earlier batches tried and could not fix ( 6.0.9 ), so it goes on after them */
			$skip = isset( $_POST['skip'] ) ? array_slice( array_filter( explode( ',', strtolower( sanitize_text_field( wp_unslash( $_POST['skip'] ) ) ) ), array( 'wp_easycart_product_photo_scan', 'is_photo_key' ) ), 0, 5000 ) : array();
			/* the problem card a fix was asked from ( a frame fix fits a main photo to the cards, the others to their product page's frame ) */
			$problem = isset( $_POST['problem'] ) ? sanitize_key( wp_unslash( $_POST['problem'] ) ) : '';
			/* the product the page shows ( its parts are drawn for it ) */
			self::set_filter( isset( $_POST['filter'] ) ? absint( wp_unslash( $_POST['filter'] ) ) : 0 );
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			if ( ! wp_easycart_product_photo_scan::ready() ) {
				wp_send_json_error( array( 'message' => __( 'WP EasyCart’s database update has not finished yet. Open any WP EasyCart screen once, then come back.', 'wp-easycart' ) ) );
			}
			if ( in_array( $do, array( 'preview', 'fix', 'fix_all', 'undo', 'focus', 'display' ), true ) && ! self::can_fix() ) {
				wp_send_json_error( array( 'message' => __( 'You can see the photos, but changing them needs permission to edit products and upload files.', 'wp-easycart' ) ), 403 );
			}
			switch ( $do ) {
				case 'product':
					/* the product the page shows, read again with this version's checks before the whole scan ( the editor's link ) */
					if ( self::filter() ) {
						wp_easycart_product_photo_scan::scan_product( self::filter(), true, false );
						self::$fresh = true;
					}
					wp_send_json_success( array( 'parts' => self::parts() ) );
					break;
				case 'start':
					wp_easycart_product_photo_scan::start();
					// fall through: the first batch.
				case 'step':
					$step = wp_easycart_product_photo_scan::step();
					if ( $step['done'] ) {
						$step['parts'] = self::parts();
					}
					wp_send_json_success( $step );
					break;
				case 'list':
					$problems = self::problems();
					if ( ! isset( $problems[ $code ] ) ) {
						wp_send_json_error( array( 'message' => __( 'That list is not here.', 'wp-easycart' ) ) );
					}
					$html = '';
					foreach ( wp_easycart_product_photo_scan::photos_with( $code, 25, $at, self::filter() ) as $photo ) {
						$html .= self::row_html( $photo, $code, $problems[ $code ] );
					}
					wp_send_json_success(
						array(
							'html'   => $html,
							'offset' => $at + 25,
							'left'   => max( 0, wp_easycart_product_photo_scan::count_with( $code, self::filter() ) - $at - 25 ),
						)
					);
					break;
				case 'preview':
					$preview = wp_easycart_product_photo_fixes::preview( $fix, $key, array( 'problem' => $problem ) );
					if ( is_wp_error( $preview ) ) {
						wp_send_json_error( array( 'message' => $preview->get_error_message() ) );
					}
					wp_send_json_success( $preview );
					break;
				case 'focus':
					// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by ecv2_product_photos_guard().
					$fx = isset( $_POST['x'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['x'] ) ) : 50;
					$fy = isset( $_POST['y'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['y'] ) ) : 50;
					// phpcs:enable WordPress.Security.NonceVerification.Missing
					$rows = wp_easycart_product_photo_scan::rows_of_photo( $key );
					if ( ! $rows || 'media' !== $rows[0]->source || ! (int) $rows[0]->attachment_id ) {
						wp_send_json_error( array( 'message' => __( 'That photo is no longer on any product. Check again to see the store as it is now.', 'wp-easycart' ) ) );
					}
					wp_easycart_product_photo_display::set_focus( (int) $rows[0]->attachment_id, $fx, $fy );
					wp_easycart_product_photo_fixes::commit( 'product-photos' );
					$preview = wp_easycart_product_photo_fixes::preview( 'frame', $key, array( 'problem' => $problem ) );
					if ( is_wp_error( $preview ) ) {
						wp_send_json_error( array( 'message' => $preview->get_error_message() ) );
					}
					wp_send_json_success( $preview );
					break;
				case 'display':
					self::save_display();
					break;
				case 'fix':
					$was    = self::rows_for( wp_easycart_product_photo_scan::rows_of_photo( $key ), $problem, $only );
					$before = $was ? self::check_of_row( $was[0] ) : null;
					$result = wp_easycart_product_photo_fixes::run(
						$fix,
						$key,
						$only,
						array(
							// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by ecv2_product_photos_guard().
							'fit'     => isset( $_POST['fit'] ) ? sanitize_key( wp_unslash( $_POST['fit'] ) ) : '',
							'problem' => $problem,
						)
					);
					$batch  = wp_easycart_product_photo_fixes::commit( 'product-photos' );
					if ( is_wp_error( $result ) ) {
						wp_send_json_error( array( 'message' => $result->get_error_message() ) );
					}
					$after = self::check_after( $fix, $result, $was );
					$gains = $before && $after ? wp_easycart_product_photo_check::gains( $before, $after ) : array();
					if ( 'remove' === $fix ) {
						$gains[] = array(
							'kind' => 'fixed',
							'text' => __( 'Shoppers no longer see an empty space where it was.', 'wp-easycart' ),
						);
					}
					wp_send_json_success(
						array(
							'message' => $result['done'],
							'batch'   => $batch,
							'gains'   => $gains,
							'done'    => $was ? self::done_html( $was[0], $after, $gains, $result['done'], $batch ) : '',
							'parts'   => self::parts(),
						)
					);
					break;
				case 'fix_all':
					if ( ! isset( wp_easycart_product_photo_fixes::FIXES[ $code ] ) ) {
						wp_send_json_error( array( 'message' => __( 'That fix does not apply to this photo.', 'wp-easycart' ) ) );
					}
					/* done once every photo was tried: a batch that fixed nothing ( one slow photo took its time ) is not the end */
					$result                 = wp_easycart_product_photo_fixes::run_all( $code, 8, self::filter(), $skip );
					$result['batch']        = wp_easycart_product_photo_fixes::commit( 'product-photos' );
					$result['parts']        = self::parts();
					$result['done']         = 0 === (int) $result['left'] || 0 === (int) $result['tried'];
					$result['failed_count'] = count( $result['failed'] );
					unset( $result['failed'] );
					wp_send_json_success( $result );
					break;
				case 'undo':
					if ( ! class_exists( 'wp_easycart_settings_history' ) && function_exists( 'wp_easycart_settings_history_load' ) ) {
						wp_easycart_settings_history_load();
					}
					$result = wp_easycart_settings_history::undo( $undo );
					if ( is_wp_error( $result ) ) {
						wp_send_json_error( array( 'message' => $result->get_error_message() ) );
					}
					if ( ! $result['undone'] ) {
						wp_send_json_error( array( 'message' => $result['skipped'] ? implode( ' ', array_values( $result['skipped'] ) ) : __( 'There is nothing left to undo in that change.', 'wp-easycart' ) ) );
					}
					wp_send_json_success( array( 'parts' => self::parts() ) );
					break;
				case 'measure':
					// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by ecv2_product_photos_guard().
					$saved = wp_easycart_product_photo_sizes::save( wp_easycart_product_photo_sizes::posted( wp_unslash( $_POST ) ) );
					wp_send_json_success(
						array(
							'changed' => $saved['changed'],
							'parts'   => self::parts(),
						)
					);
					break;
				case 'products':
					// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by ecv2_product_photos_guard().
					$q    = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
					$list = array();
					foreach ( wp_easycart_product_photo_scan::find_products( $q, 8 ) as $row ) {
						$list[] = array(
							'id'     => (int) $row->product_id,
							'title'  => '' !== trim( (string) $row->title ) ? wp_strip_all_tags( (string) $row->title ) : '#' . (int) $row->product_id,
							'sku'    => (string) $row->model_number,
							'photos' => (int) $row->photos,
							'needs'  => (int) $row->needs,
							'url'    => self::url( (int) $row->product_id ),
							/* translators: %s: photos */
							'words'  => sprintf( _n( '%s photo', '%s photos', (int) $row->photos, 'wp-easycart' ), number_format_i18n( (int) $row->photos ) ) . ( (int) $row->needs ? ' · ' . sprintf( /* translators: %s: photos */ _n( '%s needs you', '%s need you', (int) $row->needs, 'wp-easycart' ), number_format_i18n( (int) $row->needs ) ) : '' ),
						);
					}
					wp_send_json_success( array( 'products' => $list ) );
					break;
				default:
					wp_send_json_error( array( 'message' => __( 'That is not something this page does.', 'wp-easycart' ) ) );
			}
		}

		/**
		 * The registry as a CSV file: every photo row with its problems.
		 */
		public static function csv() {
			if ( ! self::can_view() || ! check_admin_referer( 'wp_easycart_product_photos_csv' ) ) {
				wp_die( esc_html__( 'That link has expired. Reload the page and try again.', 'wp-easycart' ), 403 );
			}
			global $wpdb;
			$only = self::filter();
			$rows = $wpdb->get_results( 'SELECT p.*, e.title, e.model_number FROM ' . wp_easycart_product_photo_scan::TABLE . ' p LEFT JOIN ec_product e ON e.product_id = p.product_id' . ( $only ? ' WHERE p.product_id = ' . (int) $only : '' ) . ' ORDER BY p.product_id, p.owner, p.owner_id, p.position', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant, the product an integer.
			nocache_headers();
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename=product-photos-' . gmdate( 'Y-m-d' ) . '.csv' );
			$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- the download itself.
			if ( function_exists( 'wp_easycart_admin_csv_bom' ) ) {
				wp_easycart_admin_csv_bom( $out, 'product-photos' );
			}
			$columns = array( 'product_id', 'model_number', 'title', 'owner', 'owner_id', 'field', 'position', 'is_main', 'source', 'attachment_id', 'url', 'width', 'height', 'bytes', 'mime', 'copies', 'alt', 'missing', 'edge', 'fill', 'problems', 'checked_at' );
			fputcsv( $out, $columns, ',', '"', '\\' );
			foreach ( (array) $rows as $row ) {
				$line = array();
				foreach ( $columns as $column ) {
					$value  = isset( $row[ $column ] ) ? (string) $row[ $column ] : '';
					$line[] = preg_match( '/^[=+\-@]/', $value ) ? "'" . $value : $value;
				}
				fputcsv( $out, $line, ',', '"', '\\' );
			}
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- the download itself.
			exit;
		}
	}

endif;

if ( ! function_exists( 'ecv2_product_photos_guard' ) ) {
	/**
	 * Diagnostics › Product photos' AJAX: the nonce and the capability.
	 *
	 * @return bool
	 */
	function ecv2_product_photos_guard() {
		return wp_easycart_admin_product_photos::can_view() && false !== check_ajax_referer( wp_easycart_admin_product_photos::NONCE, 'nonce', false );
	}
}
