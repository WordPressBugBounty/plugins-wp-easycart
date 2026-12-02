<?php
/**
 * WP EasyCart Admin — Products › Import ( 6.0.3 ).
 *
 * The page for wp_easycart_import: pick where the products are now ( WooCommerce on this site, Square, a CSV file ),
 * choose what comes across, try ten products, run the import with a progress bar ( the page drives it; WP-Cron finishes it
 * when the page is closed ), then a report with every note, a CSV of it, the old addresses as redirects and an undo.
 *
 * AJAX ecv2_import_* ( plain guard ecv2_import_guard(), nonce wp-easycart-ecv2-import ); admin-post wpec_import_report and
 * wpec_import_redirects ( CSV downloads ). Script admin/js/import-v2.js, styles admin/css/import-v2.css, markup
 * admin/template/import/import-v2.php.
 *
 * @package WP_EasyCart
 * @since   6.0.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_import' ) ) :

	/**
	 * Products › Import.
	 */
	final class wp_easycart_admin_import {

		/**
		 * Instance.
		 *
		 * @var wp_easycart_admin_import|null
		 */
		protected static $_instance = null; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore -- the admin classes' singleton name.

		/**
		 * The instance.
		 *
		 * @return wp_easycart_admin_import
		 */
		public static function instance() {
			if ( is_null( self::$_instance ) ) {
				self::$_instance = new self();
			}
			return self::$_instance;
		}

		/**
		 * Hooks.
		 */
		public function __construct() {
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 15 );
			add_action( 'admin_post_wpec_import_report', array( $this, 'download_report' ) );
			add_action( 'admin_post_wpec_import_redirects', array( $this, 'download_redirects' ) );
			add_action( 'admin_init', array( $this, 'redirect_old_page' ) );
		}

		/**
		 * Settings › Cart importer ( the classic page's address, the 6.0.2 launch checklist's link ) opens Products › Import.
		 */
		public function redirect_old_page() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only: which page was asked for.
			if ( wp_doing_ajax() || ! isset( $_GET['page'], $_GET['subpage'] ) || 'wp-easycart-settings' !== sanitize_key( wp_unslash( $_GET['page'] ) ) || 'cart-importer' !== sanitize_key( wp_unslash( $_GET['subpage'] ) ) ) {
				return;
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			if ( self::can() ) {
				wp_safe_redirect( self::url() );
				exit;
			}
		}

		/**
		 * This is the Import page.
		 *
		 * @return bool
		 */
		public static function is_page() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only page check.
			return isset( $_GET['page'], $_GET['subpage'] ) && 'wp-easycart-products' === sanitize_key( wp_unslash( $_GET['page'] ) ) && 'import' === sanitize_key( wp_unslash( $_GET['subpage'] ) );
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
		}

		/**
		 * The person may import.
		 *
		 * @return bool
		 */
		public static function can() {
			return current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- EasyCart's own roles register this capability.
		}

		/**
		 * The Import page's address.
		 *
		 * @param array $args Query arguments ( source … ).
		 * @return string
		 */
		public static function url( $args = array() ) {
			return add_query_arg( array_map( 'rawurlencode', (array) $args ), admin_url( 'admin.php?page=wp-easycart-products&subpage=import' ) );
		}

		/**
		 * What a store with no products is offered under "Have a store to bring over?" ( 6.0.7, Matt: only what works here ): each
		 * import source's glance() ( this site's data and saved options, never a request to the source ), then a spreadsheet. A
		 * source that is not connected and does not serve stores in this country ( Square ) is left out.
		 *
		 * @since 6.0.7
		 * @param bool $fresh Work it out again ( it is kept for the request: the list draws the start screen in each of its views ).
		 * @return array[] id, label, state found | ready | connect | none, status, note, url ( '' = not offered ), action ( the link's
		 *                 words when it is not the Import page ), csv ( opens the CSV window ).
		 */
		public static function start_choices( $fresh = false ) {
			static $kept = null;
			if ( null !== $kept && ! $fresh ) {
				return $kept;
			}
			$choices = array();
			foreach ( wp_easycart_import::sources() as $id => $source ) {
				$glance = wp_parse_args(
					method_exists( $source, 'glance' ) ? (array) $source->glance() : array(),
					array(
						'state'  => 'ready',
						'status' => $source->description(),
						'note'   => '',
						'url'    => '',
						'action' => '',
					)
				);
				$state  = sanitize_key( (string) $glance['state'] );
				if ( 'off' === $state || ( 'connect' === $state && ! self::serves_store_country( $id ) ) ) {
					continue;
				}
				$url = (string) $glance['url'];
				if ( 'none' === $state ) {
					$url = '';
				} elseif ( '' === $url ) {
					$url = self::url( array( 'source' => $id ) );
				}
				$choices[] = array(
					'id'     => (string) $id,
					'label'  => $source->label(),
					'state'  => $state,
					'status' => (string) $glance['status'],
					'note'   => (string) $glance['note'],
					'url'    => $url,
					'action' => (string) $glance['action'],
					'csv'    => false,
				);
			}
			/* 6.0.9: a source found on this site leads ( Ecwid's plugin on an Ecwid store ); otherwise the sources' own order. */
			$found = array();
			$rest  = array();
			foreach ( $choices as $choice ) {
				if ( 'found' === $choice['state'] ) {
					$found[] = $choice;
				} else {
					$rest[] = $choice;
				}
			}
			$choices   = array_merge( $found, $rest );
			$choices[] = array(
				'id'     => 'csv',
				'label'  => __( 'A spreadsheet ( CSV )', 'wp-easycart' ),
				'state'  => 'ready',
				'status' => __( 'Import a CSV file, or start from our template', 'wp-easycart' ),
				'note'   => '',
				'url'    => '',
				'action' => '',
				'csv'    => true,
			);
			/**
			 * What the products list of a store with no products offers under "Have a store to bring over?".
			 *
			 * @since 6.0.7
			 * @param array[] $choices See start_choices().
			 */
			$kept = (array) apply_filters( 'wp_easycart_import_start_choices', $choices );
			return $kept;
		}

		/**
		 * A source that can only be connected serves stores in this country ( Square: the countries Settings › Payments lists for it;
		 * a store whose country is not known sees it ).
		 *
		 * @since 6.0.7
		 * @param string $id Source id.
		 * @return bool
		 */
		private static function serves_store_country( $id ) {
			if ( ! class_exists( 'wp_easycart_admin_payment_v2' ) || ! method_exists( 'wp_easycart_admin_payment_v2', 'gateway_countries' ) || ! method_exists( 'wp_easycart_admin_payment_v2', 'available_in' ) ) {
				return true;
			}
			$countries = wp_easycart_admin_payment_v2::gateway_countries();
			if ( empty( $countries[ $id ] ) ) {
				return true;
			}
			return wp_easycart_admin_payment_v2::available_in( array( 'countries' => (array) $countries[ $id ] ) );
		}

		/**
		 * "Have a store to bring over?": a button that opens a list of tiles ( start_choices(), start_tiles_html() ), each with its mark,
		 * name and state. A disclosure, not a menu: the tiles are links ( the Import page, Connect Square ) and a button ( the CSV
		 * window ). The button and the list are printed side by side into the caller's row of buttons, the list taking a line of its
		 * own under it: drawn in the flow, since the products table clips anything placed over it. admin/js/product-import-v2.js opens
		 * it, Escape closes it.
		 *
		 * @since 6.0.7
		 */
		public static function print_start_menu() {
			static $printed = 0;
			$tiles = self::start_tiles_html();
			if ( '' === $tiles ) {
				return;
			}
			/* The products list draws its table, card and spreadsheet views at once, so the start screen is printed three times. */
			++$printed;
			$suffix = ( 1 === $printed ) ? '' : '_' . $printed;
			echo '<button type="button" class="ecv2-btn ecv2-bring-toggle" id="ecv2_bring_toggle' . esc_attr( $suffix ) . '" data-ecv2-bring aria-expanded="false" aria-controls="ecv2_bring_list' . esc_attr( $suffix ) . '">';
			echo '<span>' . esc_html__( 'Have a store to bring over?', 'wp-easycart' ) . '</span> <span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>';
			echo '</button>';
			echo '<ul class="ecv2-bring-list is-start" id="ecv2_bring_list' . esc_attr( $suffix ) . '" aria-labelledby="ecv2_bring_toggle' . esc_attr( $suffix ) . '" hidden>';
			echo $tiles; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- start_tiles_html() escapes every part.
			echo '</ul>';
		}

		/**
		 * The products page header's Import button ( 6.0.7 ): the same tiles as the start screen ( start_tiles_html() ), in a list that
		 * drops down under the button ( the header does not clip it ). It took the place of a menu with "From a CSV file" and "From
		 * WooCommerce or Square", which a store with neither was offered too. Answers false when it can't be drawn, so the caller can
		 * print the older menu.
		 *
		 * @since 6.0.7
		 * @return bool
		 */
		public static function print_header_menu() {
			$tiles = self::start_tiles_html();
			if ( '' === $tiles ) {
				return false;
			}
			echo '<div class="ecv2-imp-menu is-tiles">';
			echo '<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm ecv2-bring-toggle" id="ecv2_imp_toggle" data-ecv2-bring="menu" aria-expanded="false" aria-controls="ecv2_imp_list" title="' . esc_attr__( 'Import products', 'wp-easycart' ) . '">';
			echo '<span class="dashicons dashicons-upload" aria-hidden="true"></span> <span class="ecv2-btn-label">' . esc_html__( 'Import', 'wp-easycart' ) . '</span>';
			echo '</button>';
			echo '<ul class="ecv2-bring-list is-menu" id="ecv2_imp_list" aria-label="' . esc_attr__( 'Import products from', 'wp-easycart' ) . '" hidden>';
			echo $tiles; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- start_tiles_html() escapes every part.
			echo '</ul>';
			echo '</div>';
			return true;
		}

		/**
		 * The tiles of start_choices(), one <li> each ( shared by the start screen and the header's Import button ): a link to where
		 * the source goes, a button that opens the CSV window, or, for a source with nothing here, a tile that is shown, not offered.
		 *
		 * @since 6.0.7
		 * @return string Escaped markup, '' with no choices.
		 */
		public static function start_tiles_html() {
			$html = '';
			foreach ( self::start_choices() as $choice ) {
				$choice = wp_parse_args(
					(array) $choice,
					array(
						'id'     => '',
						'label'  => '',
						'state'  => 'ready',
						'status' => '',
						'note'   => '',
						'url'    => '',
						'action' => '',
						'csv'    => false,
					)
				);
				$id     = sanitize_key( (string) $choice['id'] );
				$state  = sanitize_key( (string) $choice['state'] );
				$is_csv = ! empty( $choice['csv'] );
				$offer  = $is_csv || '' !== (string) $choice['url'];
				$inner  = '<span class="ecv2-bring-mark is-' . esc_attr( $id ) . '" aria-hidden="true">' . self::start_mark( $id, (string) $choice['label'] ) . '</span>';
				$inner .= '<span class="ecv2-bring-text"><b>' . esc_html( (string) $choice['label'] ) . '</b>';
				$inner .= '<span class="ecv2-bring-state is-' . esc_attr( $state ) . '">' . esc_html( (string) $choice['status'] ) . '</span>';
				if ( '' !== (string) $choice['note'] ) {
					$inner .= '<small>' . esc_html( (string) $choice['note'] ) . '</small>';
				}
				$inner .= '</span>';
				if ( $offer ) {
					$go     = '' !== (string) $choice['action'] ? (string) $choice['action'] : ( $is_csv ? __( 'Open', 'wp-easycart' ) : __( 'Start', 'wp-easycart' ) );
					$inner .= '<span class="ecv2-bring-go">' . esc_html( $go ) . ' <span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></span>';
				}
				$html .= '<li class="ecv2-bring-item is-' . esc_attr( $state ) . '" data-source="' . esc_attr( $id ) . '">';
				if ( $is_csv ) {
					$html .= '<button type="button" class="ecv2-bring-tile" data-ecv2pi-open="import">' . $inner . '</button>';
				} elseif ( $offer ) {
					$html .= '<a class="ecv2-bring-tile" href="' . esc_url( (string) $choice['url'] ) . '">' . $inner . '</a>';
				} else {
					$html .= '<div class="ecv2-bring-tile is-off">' . $inner . '</div>';
				}
				$html .= '</li>';
			}
			return $html;
		}

		/**
		 * A tile's small mark: a letter or a shape in the source's colours ( no logos ).
		 *
		 * @since 6.0.7
		 * @param string $id    Source id.
		 * @param string $label Its name.
		 * @return string Escaped markup.
		 */
		private static function start_mark( $id, $label ) {
			if ( 'csv' === $id ) {
				return '<span class="dashicons dashicons-media-spreadsheet"></span>';
			}
			if ( 'square' === $id ) {
				return '<span class="ecv2-bring-square"></span>';
			}
			if ( 'sscart' === $id ) {
				return '<span class="dashicons dashicons-cart"></span>'; /* 6.0.9 */
			}
			$letter = function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 1 ) : substr( $label, 0, 1 );
			return esc_html( strtoupper( '' !== $letter ? $letter : '?' ) );
		}

		/**
		 * Print the page.
		 */
		public function load_page() {
			include EC_PLUGIN_DIRECTORY . '/admin/template/import/import-v2.php';
		}

		/**
		 * Styles and the script, on the Import page only.
		 */
		public function enqueue() {
			if ( ! self::is_page() ) {
				return;
			}
			wp_enqueue_style( 'wp_easycart_admin_import_v2_css', plugins_url( 'wp-easycart/admin/css/import-v2.css', EC_PLUGIN_DIRECTORY ), array(), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_admin_import_v2_js', plugins_url( 'wp-easycart/admin/js/import-v2.js', EC_PLUGIN_DIRECTORY ), array(), EC_CURRENT_VERSION, true );
			wp_localize_script( 'wp_easycart_admin_import_v2_js', 'wpecImport', $this->script_data() );
		}

		/**
		 * What the script starts with.
		 *
		 * @return array
		 */
		private function script_data() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only: which source card to open.
			$source    = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : '';
			$connected = isset( $_GET['connected'] ) ? 1 : 0;
			$failed    = ( isset( $_GET['error'] ) && 'square-failed-to-connect' === sanitize_key( wp_unslash( $_GET['error'] ) ) ) ? 1 : 0;
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			$sources = array();
			foreach ( wp_easycart_import::sources() as $id => $item ) {
				/* 6.0.9: a plugin source with nothing on this site ( Easy Digital Downloads, FluentCart ) is not listed, unless asked for. */
				$glance = ( $id !== $source && method_exists( $item, 'glance' ) ) ? (array) $item->glance() : array();
				if ( isset( $glance['state'] ) && 'off' === $glance['state'] ) {
					continue;
				}
				$sources[] = array(
					'id'    => $id,
					'label' => $item->label(),
					'desc'  => $item->description(),
				);
				if ( method_exists( $item, 'checklist' ) ) {
					$sources[ count( $sources ) - 1 ]['checklist'] = array_values( (array) $item->checklist() ); /* 6.0.9: its own "Before you switch over" list */
				}
			}
			return array(
				'ajax'      => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'wp-easycart-ecv2-import' ),
				'ready'     => wp_easycart_import::ready(),
				'sources'   => $sources,
				'open'      => $source,
				'connected' => $connected,
				'failed'    => $failed,
				'job'       => self::state( wp_easycart_import::job() ),
				'runs'      => self::runs_state(),
				'redirects' => wp_easycart_import::redirects_on(),
				'urls'      => array(
					'products'  => admin_url( 'admin.php?page=wp-easycart-products&subpage=products' ),
					'csv'       => admin_url( 'admin.php?page=wp-easycart-products&subpage=products&ecv2pi=import' ),
					'status'    => admin_url( 'admin.php?page=wp-easycart-settings&subpage=store-status' ),
					'payments'  => admin_url( 'admin.php?page=wp-easycart-settings&subpage=payment' ),
					'report'    => admin_url( 'admin-post.php?action=wpec_import_report' ),
					'redirects' => admin_url( 'admin-post.php?action=wpec_import_redirects' ),
				),
				'text'      => self::text(),
			);
		}

		/**
		 * The job as the script shows it.
		 *
		 * @param array|null $job Job.
		 * @return array|null
		 */
		public static function state( $job ) {
			if ( ! is_array( $job ) ) {
				return null;
			}
			$phases = array();
			foreach ( (array) $job['phases'] as $phase ) {
				$phases[] = array(
					'key'   => (string) $phase['key'],
					'label' => (string) $phase['label'],
					'done'  => (int) $phase['done'],
					'total' => (int) $phase['total'],
					'state' => (string) $phase['state'],
				);
			}
			return array(
				'id'       => (int) $job['id'],
				'source'   => (string) $job['source'],
				'label'    => (string) $job['label'],
				'status'   => (string) $job['status'],
				'trial'    => ! empty( $job['trial'] ),
				'phases'   => $phases,
				'counts'   => isset( $job['counts'] ) ? (array) $job['counts'] : array(),
				'settings' => isset( $job['settings'] ) ? (array) $job['settings'] : array(),
				'error'    => isset( $job['error'] ) ? (string) $job['error'] : '',
				'started'  => (int) $job['started'],
				'finished' => isset( $job['finished'] ) ? (int) $job['finished'] : 0,
				'when'     => self::when( (int) $job['started'] ),
				'busy'     => ! empty( $job['busy'] ),
				'wait'     => ! empty( $job['wait_until'] ) ? max( 0, (int) $job['wait_until'] - time() ) : 0, /* 6.0.9: the source asked for a break */
			);
		}

		/**
		 * The history as the script shows it.
		 *
		 * @return array
		 */
		public static function runs_state() {
			$out = array();
			foreach ( wp_easycart_import::runs() as $run ) {
				$out[] = array(
					'id'     => (int) $run['id'],
					'source' => (string) $run['source'],
					'label'  => (string) $run['label'],
					'trial'  => ! empty( $run['trial'] ),
					'status' => (string) $run['status'],
					'counts' => (array) $run['counts'],
					'when'   => self::when( (int) $run['started'] ),
				);
			}
			return $out;
		}

		/**
		 * A time as the site shows dates.
		 *
		 * @param int $time Unix time.
		 * @return string
		 */
		private static function when( $time ) {
			if ( $time <= 0 ) {
				return '';
			}
			return function_exists( 'wp_date' ) ? wp_date( get_option( 'date_format', 'Y-m-d' ) . ' ' . get_option( 'time_format', 'H:i' ), $time ) : gmdate( 'Y-m-d H:i', $time );
		}

		/**
		 * Where a map row's item lives in the admin.
		 *
		 * @param object $row Map row.
		 * @return string
		 */
		public static function target_link( $row ) {
			$id = (int) $row->target_id;
			if ( $id <= 0 ) {
				return '';
			}
			switch ( $row->entity ) {
				case 'product':
					return admin_url( 'admin.php?page=wp-easycart-products&subpage=products&ec_admin_form_action=edit&product_id=' . $id . '&wp_easycart_nonce=' . wp_create_nonce( 'wp-easycart-action-edit' ) );
				case 'category':
				case 'tag':
					return admin_url( 'admin.php?page=wp-easycart-products&subpage=category&ec_admin_form_action=edit&category_id=' . $id );
				case 'brand':
					return admin_url( 'admin.php?page=wp-easycart-products&subpage=manufacturers&ec_admin_form_action=edit&manufacturer_id=' . $id );
				case 'option':
					return admin_url( 'admin.php?page=wp-easycart-products&subpage=option&ec_admin_form_action=edit&option_id=' . $id );
				case 'order':
					return admin_url( 'admin.php?page=wp-easycart-orders&subpage=orders&ec_admin_form_action=edit&order_id=' . $id );
				case 'customer':
					return admin_url( 'admin.php?page=wp-easycart-users&subpage=accounts&user_id=' . $id . '&ec_admin_form_action=edit&wp_easycart_nonce=' . wp_create_nonce( 'wp-easycart-action-edit' ) );
			}
			return '';
		}

		/**
		 * A map row's kind, in words.
		 *
		 * @param string $entity Entity.
		 * @return string
		 */
		public static function entity_label( $entity ) {
			$labels = array(
				'product'      => __( 'Product', 'wp-easycart' ),
				'category'     => __( 'Category', 'wp-easycart' ),
				'tag'          => __( 'Tag', 'wp-easycart' ),
				'brand'        => __( 'Manufacturer', 'wp-easycart' ),
				'page'         => __( 'Page', 'wp-easycart' ), /* 6.0.9: a page whose Simple Shopping Cart buttons were swapped */
				'review'       => __( 'Review', 'wp-easycart' ),
				'option'       => __( 'Modifier list', 'wp-easycart' ),
				'customer'     => __( 'Customer', 'wp-easycart' ),
				'order'        => __( 'Order', 'wp-easycart' ),
				'subscription' => __( 'Live subscription', 'wp-easycart' ),
				'notice'       => __( 'Note', 'wp-easycart' ), /* 6.0.9: a note about the whole import ( the spreadsheet importer's VAT ) */
			);
			return isset( $labels[ $entity ] ) ? $labels[ $entity ] : ucfirst( (string) $entity );
		}

		/**
		 * A result, in words.
		 *
		 * @param string $status Status.
		 * @return string
		 */
		public static function status_label( $status ) {
			$labels = array(
				'imported' => __( 'Imported', 'wp-easycart' ),
				'updated'  => __( 'Updated', 'wp-easycart' ),
				'skipped'  => __( 'Skipped', 'wp-easycart' ),
				'failed'   => __( 'Failed', 'wp-easycart' ),
			);
			return isset( $labels[ $status ] ) ? $labels[ $status ] : (string) $status;
		}

		/**
		 * The page's wording.
		 *
		 * @return array
		 */
		private static function text() {
			return array(
				'looking'       => __( 'Looking…', 'wp-easycart' ),
				'start'         => __( 'Start', 'wp-easycart' ),
				'nothing'       => __( 'Nothing to import', 'wp-easycart' ),
				'again'         => __( 'Check again', 'wp-easycart' ),
				'back'          => __( 'Back', 'wp-easycart' ),
				'choose'        => __( 'What should come across?', 'wp-easycart' ),
				'options'       => __( 'Options', 'wp-easycart' ),
				'checks'        => __( 'What we found', 'wp-easycart' ),
				'try'           => __( 'Try 10 products first', 'wp-easycart' ),
				'all'           => __( 'Import everything now', 'wp-easycart' ),
				'tryHint'       => __( 'Ten products are imported so you can open them and check. Remove them with one click if anything looks wrong.', 'wp-easycart' ),
				'steps'         => array(
					__( 'Choose', 'wp-easycart' ),
					__( 'Try 10', 'wp-easycart' ),
					__( 'Import', 'wp-easycart' ),
					__( 'Report', 'wp-easycart' ),
				),
				'running'       => __( 'Importing', 'wp-easycart' ),
				'trialRunning'  => __( 'Trying 10 products', 'wp-easycart' ),
				'closeOk'       => __( 'You can close this page: the import keeps going and picks up where it stopped.', 'wp-easycart' ),
				'quiet'         => __( 'Nothing is emailed, charged or taken from stock while products come in.', 'wp-easycart' ),
				'paused'        => __( 'Paused', 'wp-easycart' ),
				'pause'         => __( 'Pause', 'wp-easycart' ),
				'resume'        => __( 'Resume', 'wp-easycart' ),
				'stop'          => __( 'Stop', 'wp-easycart' ),
				'stopAsk'       => __( 'Stop this import? What came across so far stays, and you can remove it from the report.', 'wp-easycart' ),
				'waiting'       => __( 'Waiting', 'wp-easycart' ),
				'trialDone'     => __( 'Ten products, as they will look', 'wp-easycart' ),
				'trialHint'     => __( 'These are in your store now. Open a few to check them.', 'wp-easycart' ),
				'trialNothing'  => __( 'Nothing new to try: these products are in your store already. Import everything to pick up the rest, or choose to update products in the options.', 'wp-easycart' ),
				'looksGood'     => __( 'Looks good: import everything', 'wp-easycart' ),
				'removeTrial'   => __( 'Remove these and change the options', 'wp-easycart' ),
				'open'          => __( 'Open', 'wp-easycart' ),
				'reportTitle'   => __( 'Your import is done', 'wp-easycart' ),
				/* translators: %s: source name. */
				'reportFrom'    => __( 'From %s', 'wp-easycart' ),
				'imported'      => __( 'Imported', 'wp-easycart' ),
				'updated'       => __( 'Updated', 'wp-easycart' ),
				'skipped'       => __( 'Skipped', 'wp-easycart' ),
				'failed'        => __( 'Failed', 'wp-easycart' ),
				'notes'         => __( 'Notes', 'wp-easycart' ),
				'products'      => __( 'Products', 'wp-easycart' ),
				'categories'    => __( 'Categories', 'wp-easycart' ),
				'collections'   => __( 'Collections', 'wp-easycart' ),
				'reviews'       => __( 'Reviews', 'wp-easycart' ),
				'customers'     => __( 'Customers', 'wp-easycart' ),
				'orders'        => __( 'Past orders', 'wp-easycart' ),
				'notesTitle'    => __( 'Notes and problems', 'wp-easycart' ),
				'everything'    => __( 'Everything', 'wp-easycart' ),
				'noNotes'       => __( 'No notes: everything came across as it was.', 'wp-easycart' ),
				'more'          => __( 'Show more', 'wp-easycart' ),
				'download'      => __( 'Download the report ( CSV )', 'wp-easycart' ),
				'redirects'     => __( 'Old WooCommerce addresses go to the new pages', 'wp-easycart' ),
				'redirectsCsv'  => __( 'Download the redirects ( CSV )', 'wp-easycart' ),
				'redirectsHint' => __( 'For Redirection, Yoast or Rank Math, if you would rather keep the redirects there.', 'wp-easycart' ),
				'checklist'     => __( 'Before you switch over', 'wp-easycart' ),
				'checkWoo'      => array(
					__( 'Open a few products and check their prices, choices and pictures', 'wp-easycart' ),
					__( 'Connect your payment gateway and place a test order', 'wp-easycart' ),
					__( 'Switch WooCommerce off when you are ready: your products and their addresses keep working', 'wp-easycart' ),
				),
				'checkSquare'   => array(
					__( 'Open a few products and check their prices, choices and pictures', 'wp-easycart' ),
					__( 'Place a test order', 'wp-easycart' ),
					__( 'While Square stays connected, web sales are sent to Square, so the counts at your location stay right', 'wp-easycart' ),
				),
				/* 6.0.9: what to check after an import, by source ( the sources without a list of their own above ). */
				'checkBy'       => array(
					'sscart'      => array(
						__( 'Open a few products and check their prices and choices', 'wp-easycart' ),
						__( 'Set up your shipping rates and taxes: Simple Shopping Cart kept them on each button', 'wp-easycart' ),
						__( 'Swap the buttons on your pages below, then switch Simple Shopping Cart off', 'wp-easycart' ),
					),
					'stripe'      => array(
						__( 'Open a few products and check their prices, choices and pictures', 'wp-easycart' ),
						__( 'Check each subscription product’s billing period and trial before you share it', 'wp-easycart' ),
						__( 'Add your products to categories so shoppers can browse them', 'wp-easycart' ),
					),
					'shopify'     => array(
						__( 'Open a few products and check their prices, variations, stock and pictures', 'wp-easycart' ),
						__( 'Connect your payment gateway and place a test order', 'wp-easycart' ),
						__( 'Point your domain at this site, then tick “Old Shopify addresses go to the new pages”', 'wp-easycart' ),
						__( 'Uninstall the app you made for WP EasyCart in Shopify', 'wp-easycart' ),
					),
					'bigcommerce' => array(
						__( 'Open a few products and check their prices, options, stock and pictures', 'wp-easycart' ),
						__( 'Upload the files of your digital products, if you sell any', 'wp-easycart' ),
						__( 'Connect your payment gateway and place a test order', 'wp-easycart' ),
						__( 'Delete the API account in BigCommerce: its token never expires', 'wp-easycart' ),
					),
				),
				'undo'          => __( 'Remove everything this import added', 'wp-easycart' ),
				'undoAsk'       => __( 'Remove every product, category and review this import added? Products that were already in your store, or that a later import updated, stay.', 'wp-easycart' ),
				'undoing'       => __( 'Removing…', 'wp-easycart' ),
				'undone'        => __( 'Removed.', 'wp-easycart' ),
				'importAgain'   => __( 'Import again', 'wp-easycart' ),
				'done'          => __( 'Done', 'wp-easycart' ),
				'history'       => __( 'Earlier imports', 'wp-easycart' ),
				'report'        => __( 'Report', 'wp-easycart' ),
				'remove'        => __( 'Remove', 'wp-easycart' ),
				'trial'         => __( 'Trial', 'wp-easycart' ),
				'status'        => array(
					'running'   => __( 'Running', 'wp-easycart' ),
					'paused'    => __( 'Paused', 'wp-easycart' ),
					'done'      => __( 'Done', 'wp-easycart' ),
					'cancelled' => __( 'Stopped', 'wp-easycart' ),
					'undone'    => __( 'Removed', 'wp-easycart' ),
					'failed'    => __( 'Failed', 'wp-easycart' ),
				),
				'where'         => __( 'Where are your products now?', 'wp-easycart' ),
				'csvTitle'      => __( 'A CSV file', 'wp-easycart' ),
				'csvDesc'       => __( 'A spreadsheet of products in the WP EasyCart format.', 'wp-easycart' ),
				'csvButton'     => __( 'Open the CSV importer', 'wp-easycart' ),
				'otherTitle'    => __( 'Wix, Etsy or BigCommerce', 'wp-easycart' ),
				'otherDesc'     => __( 'Importers for their export files are coming next. Until then, export a CSV and match its columns to the WP EasyCart format.', 'wp-easycart' ),
				'comingNext'    => __( 'Coming next', 'wp-easycart' ),
				'error'         => __( 'Something went wrong. Reload the page and try again.', 'wp-easycart' ),
				'update'        => __( 'Finish the WP EasyCart database update first ( Store Status ), then import.', 'wp-easycart' ),
				'connectedOk'   => __( 'Square is connected. Your payment settings did not change.', 'wp-easycart' ),
				'connectFailed' => __( 'Square did not finish connecting. Try again, and make sure you finish the authorisation on Square’s side.', 'wp-easycart' ),
				'item'          => __( 'Item', 'wp-easycart' ),
				'result'        => __( 'Result', 'wp-easycart' ),
				'note'          => __( 'Note', 'wp-easycart' ),
				'kind'          => __( 'Kind', 'wp-easycart' ),
				'saved'         => __( 'Saved', 'wp-easycart' ),
				/* 6.0.9: sources connected with a key ( Ecwid ), the report's next steps. */
				'connect'       => __( 'Connect', 'wp-easycart' ),
				'connecting'    => __( 'Connecting…', 'wp-easycart' ),
				'or'            => __( 'or', 'wp-easycart' ),
				'disconnect'    => __( 'Disconnect', 'wp-easycart' ),
				'disconnectAsk' => __( 'Forget this connection? Everything you imported stays.', 'wp-easycart' ),
				'show'          => __( 'Show', 'wp-easycart' ),
				'hide'          => __( 'Hide', 'wp-easycart' ),
				'redirectsBy'   => array(
					'edd'         => __( 'Old Easy Digital Downloads addresses go to the new pages', 'wp-easycart' ), /* 6.0.9 */
					'fluentcart'  => __( 'Old FluentCart addresses go to the new pages', 'wp-easycart' ), /* 6.0.9 */
					'woocommerce' => __( 'Old WooCommerce addresses go to the new pages', 'wp-easycart' ),
					'ecwid'       => __( 'Old Ecwid addresses go to the new pages', 'wp-easycart' ),
					'shopify'     => __( 'Old Shopify addresses go to the new pages', 'wp-easycart' ),
					'bigcommerce' => __( 'Old BigCommerce addresses go to the new pages', 'wp-easycart' ),
					'surecart'    => __( 'Old SureCart addresses go to the new pages', 'wp-easycart' ),
					'spreadsheet' => __( 'Old product addresses go to the new pages', 'wp-easycart' ),
				),
				'newTab'        => __( '( opens in a new tab )', 'wp-easycart' ),
				'copy'          => __( 'Copy', 'wp-easycart' ),
				'copied'        => __( 'Copied', 'wp-easycart' ),
				'checkEcwid'    => array(
					__( 'Open a few products and check their prices, choices and pictures', 'wp-easycart' ),
					__( 'Connect your payment gateway and place a test order', 'wp-easycart' ),
					__( 'Switch your store page over below: Undo puts Ecwid back', 'wp-easycart' ),
				),
				'checkSurecart' => array(
					__( 'Open a few products and check their prices, choices and pictures', 'wp-easycart' ),
					__( 'Check your subscription products and connect Stripe to sell them', 'wp-easycart' ),
					__( 'Connect your payment gateway and place a test order', 'wp-easycart' ),
				),
				'checkSheet'    => array(
					__( 'Open a few products and check their prices, choices and pictures', 'wp-easycart' ),
					__( 'Add the categories your old store’s collections had, if you used them to browse', 'wp-easycart' ),
					__( 'Connect your payment gateway and place a test order', 'wp-easycart' ),
				),
				/* 6.0.9: sources that read an uploaded file ( the spreadsheet importer ). */
				'chooseFile'    => __( 'Choose a file', 'wp-easycart' ),
				'help'          => __( 'Help', 'wp-easycart' ),
				'uploading'     => __( 'Uploading…', 'wp-easycart' ),
				'fileTooBig'    => __( 'That file is over this server’s upload limit. Ask your host to raise it, or export fewer products at a time.', 'wp-easycart' ),
				'removeAsk'     => __( 'Remove this file? Nothing you imported changes.', 'wp-easycart' ),
				'fileFirst'     => __( 'Starts with', 'wp-easycart' ),
				'variations'    => __( 'Variations', 'wp-easycart' ),
				'images'        => __( 'Pictures', 'wp-easycart' ),
				'nextTitle'     => __( 'Switch your store over', 'wp-easycart' ),
				'working'       => __( 'Working…', 'wp-easycart' ),
				'edit'          => __( 'Edit', 'wp-easycart' ),
				/* translators: %s: number of seconds. */
				'waiting2'      => __( 'Asked for a short break: carrying on in %s seconds.', 'wp-easycart' ),
			);
		}

		// ---- Downloads ----.

		/**
		 * Action admin_post_wpec_import_report: a run's report as CSV.
		 */
		public function download_report() {
			ecv2_import_guard( false );
			$run_id = isset( $_GET['run'] ) ? (int) $_GET['run'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in ecv2_import_guard().
			$rows   = array( array( __( 'Kind', 'wp-easycart' ), __( 'Source id', 'wp-easycart' ), __( 'Name', 'wp-easycart' ), __( 'Result', 'wp-easycart' ), __( 'Note', 'wp-easycart' ), __( 'Old address', 'wp-easycart' ), __( 'WP EasyCart id', 'wp-easycart' ) ) );
			foreach ( wp_easycart_import::results( $run_id, 'all', 0, 0 ) as $row ) {
				$rows[] = array( self::entity_label( $row->entity ), $row->source_id, $row->label, self::status_label( $row->status ), (string) $row->message, '' !== (string) $row->source_path ? '/' . $row->source_path . '/' : '', (int) $row->target_id ? (int) $row->target_id : '' );
			}
			self::send_csv( 'wp-easycart-import-' . $run_id . '.csv', $rows );
		}

		/**
		 * Action admin_post_wpec_import_redirects: every old address with its new page.
		 */
		public function download_redirects() {
			ecv2_import_guard( false );
			$rows = array( array( 'source', 'target' ) );
			foreach ( wp_easycart_import::redirect_rows() as $row ) {
				$rows[] = $row;
			}
			self::send_csv( 'wp-easycart-redirects.csv', $rows );
		}

		/**
		 * Send rows as a CSV download ( cells that start with = + - @ are quoted, so a spreadsheet never runs them ).
		 *
		 * @param string $name File name.
		 * @param array  $rows Rows.
		 */
		private static function send_csv( $name, $rows ) {
			nocache_headers();
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $name ) . '"' );
			$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a download.
			fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 mark for spreadsheets.
			foreach ( $rows as $row ) {
				$cells = array();
				foreach ( (array) $row as $cell ) {
					$cell    = (string) $cell;
					$cells[] = preg_match( '/^[=+\-@]/', $cell ) ? "'" . $cell : $cell;
				}
				fputcsv( $out, $cells, ',', '"', '\\' );
			}
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming a download.
			exit;
		}
	}

endif;

if ( ! function_exists( 'ecv2_import_guard' ) ) {
	/**
	 * The Import page's requests: the nonce ( field nonce ) and a person who may import. Answers JSON for AJAX, a plain
	 * message for the downloads.
	 *
	 * @since 6.0.3
	 * @param bool $ajax An AJAX request.
	 */
	function ecv2_import_guard( $ajax = true ) {
		$ok = ( false !== check_ajax_referer( 'wp-easycart-ecv2-import', 'nonce', false ) ) && wp_easycart_admin_import::can();
		if ( $ok ) {
			return;
		}
		if ( $ajax ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Reload the page and try again.', 'wp-easycart' ) ), 403 );
		}
		wp_die( esc_html__( 'Your session has expired. Reload the page and try again.', 'wp-easycart' ), '', array( 'response' => 403 ) );
	}
}

if ( ! function_exists( 'ecv2_import_detect' ) ) {
	/**
	 * AJAX ecv2_import_detect: what a source holds, what can come across, the choices.
	 *
	 * @since 6.0.3
	 */
	function ecv2_import_detect() {
		ecv2_import_guard();
		$source = wp_easycart_import::source( isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '' );
		if ( ! $source ) {
			wp_send_json_error( array( 'message' => __( 'That import source is not available.', 'wp-easycart' ) ) );
		}
		$detect   = $source->detect( ! empty( $_POST['fresh'] ) );
		$entities = array();
		foreach ( $source->entities( $detect ) as $key => $entity ) {
			$entities[] = array_merge(
				array(
					'key'       => $key,
					'count'     => 0,
					'available' => false,
					'default'   => false,
					'note'      => '',
					'desc'      => '',
					'requires'  => array(),
				),
				$entity
			);
		}
		$fields = array();
		foreach ( $source->fields( $detect ) as $key => $field ) {
			$fields[] = array_merge(
				array(
					'key'     => $key,
					'desc'    => '',
					'options' => array(),
				),
				$field
			);
		}
		$checks = array();
		foreach ( isset( $detect['checks'] ) ? (array) $detect['checks'] : array() as $check ) {
			$checks[] = array(
				'level' => (string) $check[0],
				'title' => (string) $check[1],
				'text'  => isset( $check[2] ) ? (string) $check[2] : '',
			);
		}
		wp_send_json_success(
			array(
				'source'     => $source->id(),
				'label'      => $source->label(),
				'available'  => ! empty( $detect['available'] ),
				'connected'  => ! empty( $detect['connected'] ),
				'status'     => isset( $detect['status'] ) ? (string) $detect['status'] : '',
				'counts'     => isset( $detect['counts'] ) ? (array) $detect['counts'] : array(),
				'checks'     => $checks,
				'action'     => isset( $detect['action'] ) ? (array) $detect['action'] : null,
				'entities'   => $entities,
				'fields'     => $fields,
				'connect'    => $source->connect_form( $detect ), /* 6.0.9: a key the page asks for */
				'disconnect' => ! empty( $detect['disconnect'] ),
				'file'       => $source->file_form( $detect ), /* 6.0.9: a file the page asks for ( the spreadsheet importer ) */
			)
		);
	}
}
add_action( 'wp_ajax_ecv2_import_detect', 'ecv2_import_detect' );

if ( ! function_exists( 'ecv2_import_connect' ) ) {
	/**
	 * AJAX ecv2_import_connect ( 6.0.9 ): connect a source with what its connect_form() asks ( a key ), checked with the source.
	 *
	 * @since 6.0.9
	 */
	function ecv2_import_connect() {
		ecv2_import_guard();
		$source = wp_easycart_import::source( isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '' );
		if ( ! $source ) {
			wp_send_json_error( array( 'message' => __( 'That import source is not available.', 'wp-easycart' ) ) );
		}
		if ( wp_easycart_import::is_open() ) {
			wp_send_json_error( array( 'message' => __( 'An import is already running. Let it finish, or stop it first.', 'wp-easycart' ) ) );
		}
		$values = array();
		if ( isset( $_POST['values'] ) && is_array( $_POST['values'] ) ) {
			foreach ( wp_unslash( $_POST['values'] ) as $key => $value ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitized below; the source checks its own.
				$values[ sanitize_key( $key ) ] = sanitize_text_field( (string) $value );
			}
		}
		$result = $source->connect( $values );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'field'   => ( is_array( $data ) && isset( $data['field'] ) ) ? sanitize_key( (string) $data['field'] ) : '',
				)
			);
		}
		wp_send_json_success( (array) $result );
	}
}
add_action( 'wp_ajax_ecv2_import_connect', 'ecv2_import_connect' );

if ( ! function_exists( 'ecv2_import_upload' ) ) {
	/**
	 * AJAX ecv2_import_upload ( 6.0.9 ): a source's file ( multipart field file ), read and kept by the source.
	 *
	 * @since 6.0.9
	 */
	function ecv2_import_upload() {
		ecv2_import_guard();
		$source = wp_easycart_import::source( isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '' );
		if ( ! $source || null === $source->file_form( $source->detect() ) ) {
			wp_send_json_error( array( 'message' => __( 'That import source is not available.', 'wp-easycart' ) ) );
		}
		if ( wp_easycart_import::is_open() ) {
			wp_send_json_error( array( 'message' => __( 'An import is already running. Let it finish, or stop it first.', 'wp-easycart' ) ) );
		}
		$file = ( isset( $_FILES['file'] ) && is_array( $_FILES['file'] ) ) ? $_FILES['file'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- every member is checked by the source's upload().
		if ( ! $file ) {
			wp_send_json_error( array( 'message' => __( 'No file was received.', 'wp-easycart' ) ) );
		}
		$result = $source->upload( $file );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'csv'     => is_array( $data ) && ! empty( $data['csv'] ),
				)
			);
		}
		wp_send_json_success( (array) $result );
	}
}
add_action( 'wp_ajax_ecv2_import_upload', 'ecv2_import_upload' );

if ( ! function_exists( 'ecv2_import_forget_file' ) ) {
	/**
	 * AJAX ecv2_import_forget_file ( 6.0.9 ): remove a source's uploaded file. What was imported stays.
	 *
	 * @since 6.0.9
	 */
	function ecv2_import_forget_file() {
		ecv2_import_guard();
		$source = wp_easycart_import::source( isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '' );
		if ( ! $source ) {
			wp_send_json_error( array( 'message' => __( 'That import source is not available.', 'wp-easycart' ) ) );
		}
		$result = $source->forget_file();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( (array) $result );
	}
}
add_action( 'wp_ajax_ecv2_import_forget_file', 'ecv2_import_forget_file' );

if ( ! function_exists( 'ecv2_import_disconnect' ) ) {
	/**
	 * AJAX ecv2_import_disconnect ( 6.0.9 ): forget a source's key. What was imported stays.
	 *
	 * @since 6.0.9
	 */
	function ecv2_import_disconnect() {
		ecv2_import_guard();
		$source = wp_easycart_import::source( isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '' );
		if ( ! $source ) {
			wp_send_json_error( array( 'message' => __( 'That import source is not available.', 'wp-easycart' ) ) );
		}
		if ( wp_easycart_import::is_open() ) {
			wp_send_json_error( array( 'message' => __( 'An import is already running. Let it finish, or stop it first.', 'wp-easycart' ) ) );
		}
		$result = $source->disconnect();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( (array) $result );
	}
}
add_action( 'wp_ajax_ecv2_import_disconnect', 'ecv2_import_disconnect' );

if ( ! function_exists( 'ecv2_import_next' ) ) {
	/**
	 * AJAX ecv2_import_next ( 6.0.9 ): a run's next steps ( the report's "Switch your store over" ), after doing one when do is
	 * given.
	 *
	 * @since 6.0.9
	 */
	function ecv2_import_next() {
		ecv2_import_guard();
		$source = wp_easycart_import::source( isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '' );
		if ( ! $source ) {
			wp_send_json_error( array( 'message' => __( 'That import source is not available.', 'wp-easycart' ) ) );
		}
		$run_id = isset( $_POST['run'] ) ? (int) $_POST['run'] : 0;
		$job    = $run_id ? wp_easycart_import::run( $run_id ) : null;
		if ( is_array( $job ) && $job['source'] !== $source->id() ) {
			$job = null;
		}
		$do      = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$message = '';
		/* 6.0.9: the steps customers and past orders add for every source ( passwords, live subscriptions ) come after the source's own. */
		$steps = function () use ( $source, $job ) {
			return array_merge( (array) $source->next_steps( $job ), class_exists( 'wp_easycart_import_history' ) ? wp_easycart_import_history::next_steps( $job ) : array() );
		};
		if ( '' !== $do ) {
			$offered = false;
			foreach ( $steps() as $step ) {
				foreach ( isset( $step['actions'] ) ? (array) $step['actions'] : array() as $action ) {
					if ( isset( $action['do'] ) && $do === $action['do'] ) {
						$offered = true;
					}
				}
			}
			if ( ! $offered ) {
				wp_send_json_error( array( 'message' => __( 'That step is not available.', 'wp-easycart' ) ) );
			}
			$result = ( 0 === strpos( $do, 'history_' ) ) ? wp_easycart_import_history::next_action( $do, $job ) : $source->next_action( $do );
			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			}
			$message = isset( $result['message'] ) ? (string) $result['message'] : '';
		}
		wp_send_json_success(
			array(
				'steps'     => array_values( $steps() ),
				'message'   => $message,
				'redirects' => wp_easycart_import::redirects_on(),
			)
		);
	}
}
add_action( 'wp_ajax_ecv2_import_next', 'ecv2_import_next' );

if ( ! function_exists( 'ecv2_import_start' ) ) {
	/**
	 * AJAX ecv2_import_start: start an import ( or a trial ) and work on it for a moment.
	 *
	 * @since 6.0.3
	 */
	function ecv2_import_start() {
		ecv2_import_guard();
		$choices = array(
			'entities' => isset( $_POST['entities'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['entities'] ) ) : array(),
			'fields'   => array(),
		);
		if ( isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ) {
			foreach ( wp_unslash( $_POST['fields'] ) as $key => $value ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitized below.
				$choices['fields'][ sanitize_key( $key ) ] = sanitize_key( (string) $value );
			}
		}
		$job = wp_easycart_import::start( isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '', $choices, ! empty( $_POST['trial'] ) );
		if ( is_wp_error( $job ) ) {
			wp_send_json_error( array( 'message' => $job->get_error_message() ) );
		}
		$job = wp_easycart_import::step( 4 );
		wp_send_json_success( array( 'job' => wp_easycart_admin_import::state( $job ) ) );
	}
}
add_action( 'wp_ajax_ecv2_import_start', 'ecv2_import_start' );

if ( ! function_exists( 'ecv2_import_step' ) ) {
	/**
	 * AJAX ecv2_import_step: work on the running import for a few seconds.
	 *
	 * @since 6.0.3
	 */
	function ecv2_import_step() {
		ecv2_import_guard();
		$job = wp_easycart_import::step();
		wp_send_json_success(
			array(
				'job'  => wp_easycart_admin_import::state( $job ),
				'runs' => ( $job && ! wp_easycart_import::is_open( $job ) ) ? wp_easycart_admin_import::runs_state() : null,
			)
		);
	}
}
add_action( 'wp_ajax_ecv2_import_step', 'ecv2_import_step' );

if ( ! function_exists( 'ecv2_import_control' ) ) {
	/**
	 * AJAX ecv2_import_control: pause, resume, cancel or dismiss the import.
	 *
	 * @since 6.0.3
	 */
	function ecv2_import_control() {
		ecv2_import_guard();
		$action = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$job    = wp_easycart_import::control( $action );
		wp_send_json_success(
			array(
				'job'  => wp_easycart_admin_import::state( $job ),
				'runs' => wp_easycart_admin_import::runs_state(),
			)
		);
	}
}
add_action( 'wp_ajax_ecv2_import_control', 'ecv2_import_control' );

if ( ! function_exists( 'ecv2_import_results' ) ) {
	/**
	 * AJAX ecv2_import_results: a page of a run's report.
	 *
	 * @since 6.0.3
	 */
	function ecv2_import_results() {
		ecv2_import_guard();
		$run_id = isset( $_POST['run'] ) ? (int) $_POST['run'] : 0;
		$filter = ( isset( $_POST['filter'] ) && 'notes' === sanitize_key( wp_unslash( $_POST['filter'] ) ) ) ? 'notes' : 'all';
		$offset = isset( $_POST['offset'] ) ? max( 0, (int) $_POST['offset'] ) : 0;
		$rows   = array();
		foreach ( wp_easycart_import::results( $run_id, $filter, $offset, 51 ) as $row ) {
			$rows[] = array(
				'entity' => (string) $row->entity,
				'kind'   => wp_easycart_admin_import::entity_label( $row->entity ),
				'label'  => (string) $row->label,
				'status' => (string) $row->status,
				'result' => wp_easycart_admin_import::status_label( $row->status ),
				'note'   => (string) $row->message,
				'link'   => wp_easycart_admin_import::target_link( $row ),
			);
		}
		$more = count( $rows ) > 50;
		wp_send_json_success(
			array(
				'rows'   => array_slice( $rows, 0, 50 ),
				'more'   => $more,
				'counts' => wp_easycart_import::result_counts( $run_id ),
				'run'    => wp_easycart_import::run( $run_id ),
			)
		);
	}
}
add_action( 'wp_ajax_ecv2_import_results', 'ecv2_import_results' );

if ( ! function_exists( 'ecv2_import_undo' ) ) {
	/**
	 * AJAX ecv2_import_undo: remove what a run added, a slice at a time ( the page asks again until done ).
	 *
	 * @since 6.0.3
	 */
	function ecv2_import_undo() {
		ecv2_import_guard();
		$result         = wp_easycart_import::undo( isset( $_POST['run'] ) ? (int) $_POST['run'] : 0, 8 );
		$result['runs'] = wp_easycart_admin_import::runs_state();
		$result['job']  = wp_easycart_admin_import::state( wp_easycart_import::job() );
		wp_send_json_success( $result );
	}
}
add_action( 'wp_ajax_ecv2_import_undo', 'ecv2_import_undo' );

if ( ! function_exists( 'ecv2_import_redirects' ) ) {
	/**
	 * AJAX ecv2_import_redirects: old addresses redirect, or not.
	 *
	 * @since 6.0.3
	 */
	function ecv2_import_redirects() {
		ecv2_import_guard();
		update_option( wp_easycart_import::REDIRECTS_OPTION, empty( $_POST['on'] ) ? '0' : '1', false );
		wp_send_json_success( array( 'on' => wp_easycart_import::redirects_on() ) );
	}
}
add_action( 'wp_ajax_ecv2_import_redirects', 'ecv2_import_redirects' );

wp_easycart_admin_import::instance();
