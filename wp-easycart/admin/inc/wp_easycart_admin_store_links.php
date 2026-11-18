<?php
/**
 * Diagnostics › Store links ( 6.0.8 ): test an address that says Page not found ( or up to 50 ), the store's link problems with their
 * fixes, the Not found list with Send there, the redirects, what WP EasyCart fixed on its own, and the older repair jobs in plain
 * words. The engine is core ( wp_easycart_store_links ); this is its screen and its AJAX ( ecv2_store_links: trace | trace_many | live |
 * scan | fix | find | forget | unredirect | address, guard ecv2_store_links_guard() ), the products list's delete question's
 * "Send its address to" ( print_delete_choice() ), and an editor's Page address line with its fixes and the Test this page window
 * ( page_address_html(), 6.0.8 polish: found and fixed where the item is edited ).
 *
 * @package WP EasyCart
 * @since   6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_store_links' ) ) :

	/**
	 * Diagnostics › Store links.
	 */
	class wp_easycart_admin_store_links {

		/** AJAX nonce. */
		const NONCE = 'wp-easycart-ecv2-store-links';

		/** User meta: when the person last chose Not now on the Not found notice. */
		const NOTICE_META = 'wp_easycart_store_links_notice_hidden';

		/** Icons the script draws with ( config() ). */
		const JS_ICONS = array( 'check', 'x', 'bang', 'i', 'minus', 'spinner', 'info', 'arrow', 'corner', 'edit', 'link', 'refresh', 'eraser', 'file-text', 'eye', 'zap', 'wand', 'chevron', 'external', 'search', 'play' );

		/** A fix's icon, by its code. */
		const FIX_ICONS = array(
			'refresh'       => 'refresh',
			'htaccess'      => 'file-text',
			'publish_page'  => 'eye',
			'publish_pages' => 'eye',
			'switch_on'     => 'zap',
			'unique_name'   => 'corner',
			'unique_names'  => 'corner',
			'clean_name'    => 'wand',
			'clean_names'   => 'wand',
			'product_page'  => 'link',
			'redirect'      => 'arrow',
			'purge_cache'   => 'eraser',
		);

		/** @var bool The Page address block's styles are on the page. */
		private static $address_css = false;

		/** Hooks. */
		public static function init() {
			add_action( 'wp_ajax_ecv2_store_links', array( __CLASS__, 'ajax' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
			add_action( 'wp_easycart_admin_ecv2_render_modals', array( __CLASS__, 'print_delete_choice' ) );
			add_action( 'wp_easycart_admin_messages', array( __CLASS__, 'notice' ), 20 );
			add_action( 'admin_post_wp_easycart_store_links_notice', array( __CLASS__, 'hide_notice' ) );
		}

		/** The products list's delete question can send a product's address on ( D5 ). */
		public static function sends_on_delete() {
			return class_exists( 'wp_easycart_store_links' ) && class_exists( 'ec_url_redirects' ) && method_exists( 'ec_url_redirects', 'add_item' ) && wp_easycart_store_links::pretty();
		}

		/**
		 * Action wp_easycart_admin_ecv2_render_modals: the delete question's "Send its address to" ( D5: its first category chosen ),
		 * a template the row action's question ( data-ecv2-confirm-extra ) and the bulk delete put in the dialog.
		 *
		 * @param string $table_id The list.
		 */
		public static function print_delete_choice( $table_id ) {
			if ( 'ec_admin_product_list_v2' !== $table_id || ! self::sends_on_delete() ) {
				return;
			}
			?>
			<template id="ecsl2_send_tpl">
				<div class="ecsl2-send" style="margin-top:14px;">
					<label for="ecsl2_send_to" style="display:block;font-weight:600;margin:0 0 6px;"><?php esc_html_e( 'Send the old address to', 'wp-easycart' ); ?></label>
					<select id="ecsl2_send_to" name="wpec_send_to" class="ecv2-select" data-ecv2-confirm-param style="width:100% !important;max-width:100% !important;">
						<option value="category" selected><?php esc_html_e( 'The product’s first category ( else your store page )', 'wp-easycart' ); ?></option>
						<option value="store"><?php esc_html_e( 'Your store page', 'wp-easycart' ); ?></option>
						<option value="none"><?php esc_html_e( 'Nowhere: shoppers get Page not found', 'wp-easycart' ); ?></option>
					</select>
					<p style="margin:6px 0 0;color:#64748b;font-size:12.5px;line-height:1.45;"><?php esc_html_e( 'Links and search results that point at it then land somewhere useful. Diagnostics › Store links lists it under Redirects.', 'wp-easycart' ); ?></p>
				</div>
			</template>
			<?php
		}

		/** This screen is open. */
		public static function is_page() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which screen is loading, read only.
			$page    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			$subpage = isset( $_GET['subpage'] ) ? sanitize_key( wp_unslash( $_GET['subpage'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			return 'wp-easycart-status' === $page && 'store-links' === $subpage;
		}

		/** Diagnostics is open ( either tab ). */
		public static function is_diagnostics() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which screen is loading, read only.
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			return 'wp-easycart-status' === $page;
		}

		/** Who may open the screen ( Diagnostics' capability ). */
		public static function can_view() {
			return current_user_can( 'manage_options' ) || current_user_can( 'wpec_diagnostics' );
		}

		/** Who may test and fix a page from its editor: Diagnostics, or the people who edit products ( a fix checks its own capability ). */
		public static function can_use_editor() {
			return self::can_view() || current_user_can( 'wpec_products' ) || current_user_can( 'wpec_manager' );
		}

		/**
		 * Tooltips and descriptions drawn in this request ( ids ).
		 *
		 * @var int
		 */
		private static $tip_seq = 0;

		/**
		 * Icons the Store links surfaces need that the settings icon set lacks ( Lucide, ISC ).
		 *
		 * @return array name => SVG inner markup.
		 */
		private static function extra_icons() {
			return array(
				'check'    => '<polyline points="20 6 9 17 4 12"/>',
				'x'        => '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
				'bang'     => '<line x1="12" y1="6" x2="12" y2="13"/><line x1="12" y1="18" x2="12.01" y2="18"/>',
				'i'        => '<line x1="12" y1="11" x2="12" y2="17"/><line x1="12" y1="7" x2="12.01" y2="7"/>',
				'minus'    => '<line x1="6" y1="12" x2="18" y2="12"/>',
				'spinner'  => '<path d="M21 12a9 9 0 1 1-6.22-8.56"/>',
				'info'     => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>',
				'eye-off'  => '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>',
				'edit'     => '<path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>',
				'arrow'    => '<line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/>',
				'corner'   => '<polyline points="15 10 20 15 15 20"/><path d="M4 4v7a4 4 0 0 0 4 4h12"/>',
				'history'  => '<path d="M3 3v5h5"/><path d="M3.05 13A9 9 0 1 0 6 5.3L3 8"/><polyline points="12 7 12 12 15 15"/>',
				'link'     => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
				'play'     => '<polygon points="6 3 20 12 6 21 6 3"/>',
				'keyboard' => '<rect x="2" y="6" width="20" height="12" rx="2"/><path d="M6 10h.01M10 10h.01M14 10h.01M18 10h.01M7 14h10"/>',
				'wand'     => '<path d="M15 4V2M15 16v-2M8 9h2M20 9h2M17.8 11.8 19 13M15 9h.01M17.8 6.2 19 5M3 21l9-9M12.2 6.2 11 5"/>',
				'ban'      => '<circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/>',
				'unlink'   => '<path d="m18.84 12.25 1.72-1.71a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="m5.17 11.75-1.71 1.71a5 5 0 0 0 7.07 7.07l1.71-1.71"/><line x1="8" y1="2" x2="8" y2="5"/><line x1="2" y1="8" x2="5" y2="8"/><line x1="16" y1="19" x2="16" y2="22"/><line x1="19" y1="16" x2="22" y2="16"/>',
				'eraser'   => '<path d="m7 21-4.3-4.3c-1-1-1-2.5 0-3.4l9.6-9.6c1-1 2.5-1 3.4 0l5.6 5.6c1 1 1 2.5 0 3.4L13 21"/><path d="M22 21H7"/><path d="m5 11 9 9"/>',
				'chevron'  => '<polyline points="6 9 12 15 18 9"/>',
				'menu'     => '<line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/>',
				'bell-off' => '<path d="M8.7 3A6 6 0 0 1 18 8a21.3 21.3 0 0 0 .6 5"/><path d="M17 17H3s3-2 3-9a4.67 4.67 0 0 1 .3-1.7"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/><line x1="2" y1="2" x2="22" y2="22"/>',
			);
		}

		/**
		 * An icon: one of extra_icons(), else the settings icon set's.
		 *
		 * @param string $name      Icon.
		 * @param string $css_class Its class.
		 * @return string SVG, hidden from screen readers.
		 */
		public static function icon( $name, $css_class = 'ecsl2-i' ) {
			$extra = self::extra_icons();
			if ( isset( $extra[ $name ] ) ) {
				return '<svg class="' . esc_attr( $css_class ) . '" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $extra[ $name ] . '</svg>';
			}
			return class_exists( 'wp_easycart_admin_settings_icons' ) ? wp_easycart_admin_settings_icons::svg( $name, $css_class ) : '';
		}

		/**
		 * A state's round icon: ok ✓, bad ✕, warn !, info i, wait ( spins ), skip –.
		 *
		 * @param string $state State.
		 * @return string HTML.
		 */
		public static function state_icon( $state ) {
			$map = array(
				'ok'   => 'check',
				'bad'  => 'x',
				'warn' => 'bang',
				'info' => 'i',
				'wait' => 'spinner',
				'skip' => 'minus',
			);
			return '<span class="ecsl2-sic is-' . esc_attr( $state ) . '" aria-hidden="true">' . self::icon( isset( $map[ $state ] ) ? $map[ $state ] : 'i' ) . '</span>';
		}

		/**
		 * A tooltip for a control: the words shown on hover and keyboard focus ( store-links-v2.js ), and the same words as its
		 * description for screen readers.
		 *
		 * @param string $text Words.
		 * @return array { the control's attributes, the description to print after it }
		 */
		public static function described( $text ) {
			$text = trim( (string) $text );
			if ( '' === $text ) {
				return array( '', '' );
			}
			++self::$tip_seq;
			$id = 'ecsl2_d' . self::$tip_seq . '_' . substr( md5( $text ), 0, 6 );
			return array( ' data-ecsl2-tip="' . esc_attr( $text ) . '" aria-describedby="' . esc_attr( $id ) . '"', '<span class="screen-reader-text" id="' . esc_attr( $id ) . '">' . esc_html( $text ) . '</span>' );
		}

		/**
		 * An ⓘ that explains, on hover, keyboard focus or a tap.
		 *
		 * @param string $text  The explanation.
		 * @param string $about Its name for screen readers.
		 * @return string HTML.
		 */
		public static function tip( $text, $about = '' ) {
			list( $attrs, $after ) = self::described( $text );
			if ( '' === $attrs ) {
				return '';
			}
			return '<button type="button" class="ecsl2-info"' . $attrs . '><span class="screen-reader-text">' . esc_html( '' !== $about ? $about : __( 'More about this', 'wp-easycart' ) ) . '</span>' . self::icon( 'info' ) . '</button>' . $after;
		}

		/**
		 * A folded section's explanation: on its summary ( hover or keyboard focus ), with an ⓘ as the cue. A button can't sit inside
		 * a summary.
		 *
		 * @param string $text The explanation.
		 * @return array { the summary's attributes, the cue's HTML, the description to print after the summary }
		 */
		public static function summary_tip( $text ) {
			list( $attrs, $after ) = self::described( $text );
			return array( $attrs, '<span class="ecsl2-info is-cue" aria-hidden="true">' . self::icon( 'info' ) . '</span>', $after );
		}

		/**
		 * A store item as a chip: its kind's icon, its name, a product's SKU.
		 *
		 * @param array|null $owner wp_easycart_store_links::owner().
		 * @param string     $words The item in words, for one WP EasyCart can't read.
		 * @return string HTML.
		 */
		public static function item_chip( $owner, $words = '' ) {
			if ( ! $owner ) {
				return '<span class="ecsl2-item">' . self::icon( 'file-text' ) . '<span class="ecsl2-item-name">' . esc_html( trim( (string) $words, '“” ' ) ) . '</span></span>';
			}
			$kinds = array(
				'product'      => array( 'box', __( 'Product', 'wp-easycart' ) ),
				'category'     => array( 'tag', __( 'Category', 'wp-easycart' ) ),
				'manufacturer' => array( 'star', __( 'Brand', 'wp-easycart' ) ),
				'menu'         => array( 'menu', __( 'Store menu item', 'wp-easycart' ) ),
			);
			$kind  = isset( $kinds[ $owner['type'] ] ) ? $kinds[ $owner['type'] ] : array( 'file-text', __( 'Page', 'wp-easycart' ) );
			$title = '' !== (string) $owner['title'] ? (string) $owner['title'] : '#' . (int) $owner['id'];
			$html  = '<span class="ecsl2-item is-' . esc_attr( $owner['type'] ) . '" data-ecsl2-tip="' . esc_attr( $kind[1] ) . '">' . self::icon( $kind[0] ) . '<span class="screen-reader-text">' . esc_html( $kind[1] ) . ': </span><span class="ecsl2-item-name">' . esc_html( $title ) . '</span>';
			if ( 'product' === $owner['type'] && '' !== (string) $owner['sku'] ) {
				/* translators: %s: SKU */
				$html .= ' <span class="ecsl2-item-sku">' . esc_html( sprintf( __( 'SKU %s', 'wp-easycart' ), $owner['sku'] ) ) . '</span>';
			}
			return $html . '</span>';
		}

		/**
		 * A link to an item's editor, as a pencil.
		 *
		 * @param string $url The editor.
		 * @return string HTML.
		 */
		private static function edit_link( $url ) {
			if ( '' === (string) $url ) {
				return '';
			}
			return ' <a class="ecsl2-ib" href="' . esc_url( $url ) . '" data-ecsl2-tip="' . esc_attr__( 'Open its editor', 'wp-easycart' ) . '"><span class="screen-reader-text">' . esc_html__( 'Open its editor', 'wp-easycart' ) . '</span>' . self::icon( 'edit' ) . '</a>';
		}

		/**
		 * A fix as a button, a job or a link: its icon, a short label ( a Move says where to ) with the sentence as its tooltip.
		 *
		 * @param array $fix   wp_easycart_store_links::fix(), job() or link().
		 * @param bool  $small Small.
		 * @param bool  $first Draw it as the first, main fix.
		 * @return string HTML, '' for a fix this person can't run.
		 */
		public static function fix_html( $fix, $small = false, $first = false ) {
			$class = 'ecv2-btn ecsl2-fixbtn' . ( $small ? ' ecv2-btn-sm' : '' ) . ( ( $first && ! $small && '' !== $fix['code'] ) || ! empty( $fix['primary'] ) ? ' ecv2-btn-primary' : '' );
			$label = (string) $fix['label'];
			$tip   = '';
			$shown = esc_html( $label );
			if ( ! empty( $fix['to'] ) ) {
				/* translators: %s: the new address */
				$label = sprintf( __( 'Move to %s', 'wp-easycart' ), '{{to}}' );
				$segs  = preg_split( '#(?<=/)#', (string) $fix['to'], -1, PREG_SPLIT_NO_EMPTY ); /* a long address wraps between its parts, never inside a name */
				$shown = str_replace( '{{to}}', '<span class="ecsl2-path"><span>' . implode( '</span><span>', array_map( 'esc_html', $segs ) ) . '</span></span>', esc_html( $label ) );
				$label = str_replace( '{{to}}', $fix['to'], $label );
				$tip   = (string) $fix['label'];
			}
			list( $attrs, $after ) = self::described( $tip );
			if ( '' !== $fix['code'] ) {
				if ( ! wp_easycart_store_links::can_fix( $fix['code'] ) ) {
					return '';
				}
				$icon = isset( self::FIX_ICONS[ $fix['code'] ] ) ? self::icon( self::FIX_ICONS[ $fix['code'] ] ) : '';
				return '<button type="button" class="' . esc_attr( $class ) . '" data-ecsl2-fix="' . esc_attr( $fix['code'] ) . '" data-args="' . esc_attr( wp_json_encode( (object) $fix['args'] ) ) . '"' . $attrs . '>' . $icon . '<span>' . $shown . '</span></button>' . $after . ' ';
			}
			if ( ! empty( $fix['job'] ) ) {
				return '<a class="' . esc_attr( $class . ' ecds-job' ) . '" data-job="' . esc_attr( $fix['job'] ) . '" data-back="store-links" href="' . esc_url( $fix['url'] ) . '">' . self::icon( 'tool' ) . '<span>' . esc_html( $label ) . '</span></a> ';
			}
			if ( ! empty( $fix['url'] ) ) {
				return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $fix['url'] ) . '">' . self::icon( 'arrow' ) . '<span>' . esc_html( $label ) . '</span></a> ';
			}
			return '';
		}

		/**
		 * Diagnostics' tabs: the checks and Store links.
		 *
		 * @param string $active store-status | store-links.
		 */
		public static function print_tabs( $active ) {
			$tabs  = array(
				'store-status' => __( 'Checks', 'wp-easycart' ),
				'store-links'  => __( 'Store links', 'wp-easycart' ),
			);
			if ( class_exists( 'wp_easycart_admin_product_photos' ) && wp_easycart_admin_product_photos::can_view() ) {
				$tabs['product-photos'] = __( 'Product photos', 'wp-easycart' ); /* 6.0.8: admin/inc/wp_easycart_admin_product_photos.php */
			}
			$needs = self::can_view() && class_exists( 'wp_easycart_store_links' ) ? wp_easycart_store_links::needs( wp_easycart_store_links::scan() ) : array(
				'count' => 0,
				'state' => 'ok',
			);
			echo '<div class="ecv2-tabs ecsl2-tabs" role="tablist">';
			foreach ( $tabs as $key => $label ) {
				$url   = admin_url( 'admin.php?page=wp-easycart-status&subpage=' . $key );
				$count = '';
				if ( 'store-links' === $key ) {
					/* 6.0.8 polish: what needs the store owner shows on the tab, so the second tab isn't missed */
					$count = '<span class="ecsl2-tab-count is-' . esc_attr( $needs['state'] ) . '" id="ecsl2_tab_count"' . ( $needs['count'] ? '' : ' hidden' ) . '><span aria-hidden="true">' . esc_html( number_format_i18n( $needs['count'] ) ) . '</span><span class="screen-reader-text">' . esc_html(
						sprintf(
							/* translators: %s: number of things */
							_n( '( %s thing needs you )', '( %s things need you )', $needs['count'], 'wp-easycart' ),
							number_format_i18n( $needs['count'] )
						)
					) . '</span></span>';
				} elseif ( 'product-photos' === $key ) {
					/* 6.0.8: photos that need the store owner */
					$photos = wp_easycart_admin_product_photos::tab_count();
					$count  = '<span class="ecsl2-tab-count is-' . esc_attr( $photos['state'] ) . '" id="ecph_tab_count"' . ( $photos['count'] ? '' : ' hidden' ) . '><span aria-hidden="true">' . esc_html( number_format_i18n( $photos['count'] ) ) . '</span><span class="screen-reader-text">' . esc_html(
						sprintf(
							/* translators: %s: number of photos */
							_n( '( %s photo needs you )', '( %s photos need you )', $photos['count'], 'wp-easycart' ),
							number_format_i18n( $photos['count'] )
						)
					) . '</span></span>';
				}
				echo '<a class="ecv2-tab' . ( $key === $active ? ' is-active' : '' ) . '" href="' . esc_url( $url ) . '" role="tab"' . ( $key === $active ? ' aria-selected="true"' : '' ) . '>' . esc_html( $label ) . $count . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $count is built from escaped parts above.
			}
			echo '</div>';
		}

		/**
		 * The Checks tab: what Store links found, at the top, with a way there ( 6.0.8 polish ).
		 */
		public static function print_checks_callout() {
			if ( ! self::can_view() || ! class_exists( 'wp_easycart_store_links' ) || ! method_exists( 'wp_easycart_store_links', 'needs' ) ) {
				return;
			}
			$scan  = wp_easycart_store_links::scan();
			$needs = wp_easycart_store_links::needs( $scan );
			if ( ! $needs['count'] ) {
				return;
			}
			$titles = wp_list_pluck( array_slice( $scan['problems'], 0, 3 ), 'title' );
			?>
			<div class="ecv2-tab-notice ecsl2-callout is-<?php echo esc_attr( $needs['state'] ); ?>" role="note">
				<?php echo self::state_icon( $needs['state'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?>
				<div class="ecv2-tab-notice-text">
					<b>
					<?php
					/* translators: %s: number of things */
					echo esc_html( sprintf( _n( 'Store links: %s thing needs you', 'Store links: %s things need you', $needs['count'], 'wp-easycart' ), number_format_i18n( $needs['count'] ) ) );
					?>
					</b>
					<span><?php echo esc_html( implode( ' · ', $titles ) ); ?></span>
				</div>
				<a class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-status&subpage=store-links' ) ); ?>"><?php esc_html_e( 'See and fix them', 'wp-easycart' ); ?></a>
			</div>
			<?php
		}

		/** The screen. */
		public static function render() {
			if ( ! self::can_view() ) {
				return;
			}
			include EC_PLUGIN_DIRECTORY . '/admin/template/status/store-links/store-links.php';
		}

		/** Assets, on this screen only. */
		public static function enqueue() {
			if ( ! self::is_diagnostics() || ! self::can_view() ) {
				return;
			}
			$base = plugins_url( '', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			wp_enqueue_style( 'wp_easycart_store_links_css', $base . '/admin/css/store-links-v2.css', array(), EC_CURRENT_VERSION );
			if ( ! self::is_page() ) {
				return; /* the Checks tab: the tab count and the callout only */
			}
			wp_enqueue_script( 'wp_easycart_store_links_js', $base . '/admin/js/store-links-v2.js', array( 'jquery' ), EC_CURRENT_VERSION, true );
			$test = isset( $_GET['test'] ) ? esc_url_raw( wp_unslash( $_GET['test'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- an address to fill the test box with; tested only on a click or by the page's own request, which is nonce-checked.
			wp_localize_script( 'wp_easycart_store_links_js', 'wpecStoreLinks', self::config( $test ) );
		}

		/**
		 * The editor's Page address assets are queued.
		 *
		 * @var bool
		 */
		private static $editor_assets = false;

		/** An editor's Page address line: the styles and the script ( queued while the page draws: they print in the footer ). */
		private static function enqueue_editor() {
			if ( self::$editor_assets ) {
				return;
			}
			self::$editor_assets = true;
			$base                = plugins_url( '', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			wp_enqueue_style( 'wp_easycart_store_links_css', $base . '/admin/css/store-links-v2.css', array(), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_store_links_js', $base . '/admin/js/store-links-v2.js', array( 'jquery' ), EC_CURRENT_VERSION, true );
			wp_localize_script( 'wp_easycart_store_links_js', 'wpecStoreLinks', self::config( '' ) );
		}

		/**
		 * The script's settings and words.
		 *
		 * @param string $test An address to test on load.
		 * @return array
		 */
		private static function config( $test ) {
			return array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( self::NONCE ),
				'test'  => $test,
				'text'  => array(
					'fixed'    => __( 'Fixed.', 'wp-easycart' ),
					'row_fixed' => __( 'Fixed: shoppers can open its page.', 'wp-easycart' ),
					'retest'   => __( 'Testing the page again…', 'wp-easycart' ),
					/* translators: %s: number of rows */
					'more'     => __( 'Show %s more', 'wp-easycart' ),
					'testing'  => __( 'Testing…', 'wp-easycart' ),
					'live'     => __( 'Opening the page as a shopper…', 'wp-easycart' ),
					'live_t'   => __( 'Live test', 'wp-easycart' ),
					'checking' => __( 'Checking your store…', 'wp-easycart' ),
					'fixing'   => __( 'Fixing…', 'wp-easycart' ),
					'error'    => __( 'That didn’t work. Reload the page and try again.', 'wp-easycart' ),
					/* translators: %s: the address tested */
					'result'   => __( 'Result for %s', 'wp-easycart' ),
					'ok'       => __( 'Works', 'wp-easycart' ),
					'bad'      => __( 'Doesn’t work', 'wp-easycart' ),
					'warn'     => __( 'Works, with a warning', 'wp-easycart' ),
					'info'     => __( 'Not a store address', 'wp-easycart' ),
					/* translators: %s: the cache headers the page came with */
					'cache'    => __( 'Cache: %s', 'wp-easycart' ),
					'not_wp'   => __( 'The server answered without WordPress.', 'wp-easycart' ),
					'reached'  => __( 'The server sent it to WordPress.', 'wp-easycart' ),
					/* translators: %d: number of addresses */
					'many'     => __( 'Testing %d addresses…', 'wp-easycart' ),
					/* translators: %d: the most addresses tested at once */
					'too_many' => sprintf( __( 'Only the first %d addresses were tested.', 'wp-easycart' ), wp_easycart_store_links::TEST_MAX ),
					'details'  => __( 'Details', 'wp-easycart' ),
					'hide'     => __( 'Hide', 'wp-easycart' ),
					'address'  => __( 'Address', 'wp-easycart' ),
					'outcome'  => __( 'Result', 'wp-easycart' ),
					'fix'      => __( 'Fix', 'wp-easycart' ),
					'find'     => __( 'Find a product, category or brand', 'wp-easycart' ),
					'finding'  => __( 'Type two letters or more of its name or SKU.', 'wp-easycart' ),
					'none'     => __( 'Nothing matches. Try another word.', 'wp-easycart' ),
					'send'     => __( 'Send here', 'wp-easycart' ),
					'cancel'   => __( 'Cancel', 'wp-easycart' ),
					/* translators: %s: number of problems */
					'menu_1'   => __( '%s store link problem', 'wp-easycart' ),
					/* translators: %s: number of problems */
					'menu_n'   => __( '%s store link problems', 'wp-easycart' ),
					/* translators: %s: number of things */
					'tab_1'    => __( '( %s thing needs you )', 'wp-easycart' ),
					/* translators: %s: number of things */
					'tab_n'    => __( '( %s things need you )', 'wp-easycart' ),
					/* translators: %s: the new address */
					'move_to'  => __( 'Move to %s', 'wp-easycart' ),
					'about'    => __( 'More about this', 'wp-easycart' ),
				),
				'icons' => array_combine( self::JS_ICONS, array_map( array( __CLASS__, 'icon' ), self::JS_ICONS ) ),
				'fixic' => self::FIX_ICONS,
			);
		}

		/**
		 * The status line: problems, items checked, fixed on their own this week.
		 *
		 * @param array $scan wp_easycart_store_links::scan().
		 * @return array state, title, sub.
		 */
		public static function status( $scan ) {
			$problems = wp_easycart_store_links::needs( $scan )['count']; /* 9 shared addresses are 9 things, not 1 */
			$week     = 0;
			foreach ( wp_easycart_store_links::log_entries( 7 ) as $entry ) {
				$week += $entry['auto'] ? 1 : 0;
			}
			$bad = 0;
			foreach ( $scan['problems'] as $problem ) {
				$bad += 'bad' === $problem['state'] ? 1 : 0;
			}
			$parts = array(
				/* translators: %s: number of store item pages */
				sprintf( _n( '%s product, category and brand page checked', '%s product, category and brand pages checked', $scan['items'], 'wp-easycart' ), number_format_i18n( $scan['items'] ) ),
				/* translators: %s: how long ago */
				sprintf( __( '%s ago', 'wp-easycart' ), human_time_diff( (int) $scan['at'], time() ) ),
			);
			if ( $week ) {
				/* translators: %s: number of fixes */
				$parts[] = sprintf( _n( '%s fixed on its own this week', '%s fixed on their own this week', $week, 'wp-easycart' ), number_format_i18n( $week ) );
			}
			$off = 0;
			foreach ( isset( $scan['dismissed'] ) ? (array) $scan['dismissed'] : array() as $hidden ) {
				$off += (int) $hidden['count'];
			}
			if ( $off ) {
				/* translators: %s: number of problems */
				$parts[] = sprintf( _n( '%s dismissed', '%s dismissed', $off, 'wp-easycart' ), number_format_i18n( $off ) );
			}
			$missed = wp_easycart_store_links::not_found_count( 7 );
			if ( $missed ) {
				/* translators: %s: number of addresses */
				$parts[] = sprintf( _n( '%s store address said Page not found this week', '%s store addresses said Page not found this week', $missed, 'wp-easycart' ), number_format_i18n( $missed ) );
			}
			$ago   = human_time_diff( (int) $scan['at'], time() );
			$tiles = array(
				array(
					'icon'   => 'layers',
					'count'  => (int) $scan['items'],
					'label'  => _n( 'page checked', 'pages checked', (int) $scan['items'], 'wp-easycart' ),
					/* translators: %s: how long ago */
					'tip'    => sprintf( __( 'Product, category and brand pages. Checked %s ago.', 'wp-easycart' ), $ago ),
					'target' => 'ecsl2_needs_h',
					'tone'   => '',
				),
			);
			if ( $week ) {
				$tiles[] = array(
					'icon'   => 'wand',
					'count'  => $week,
					'label'  => __( 'fixed on their own', 'wp-easycart' ),
					'tip'    => __( 'In the last 7 days.', 'wp-easycart' ),
					'target' => 'ecsl2_fixed_h',
					'tone'   => 'ok',
				);
			}
			if ( $missed ) {
				$tiles[] = array(
					'icon'   => 'x',
					'count'  => $missed,
					'label'  => __( 'Page not found', 'wp-easycart' ),
					'tip'    => __( 'Store addresses shoppers hit Page not found on in the last 7 days.', 'wp-easycart' ),
					'target' => 'ecsl2_missing_h',
					'tone'   => 'warn',
				);
			}
			if ( $off ) {
				$tiles[] = array(
					'icon'   => 'bell-off',
					'count'  => $off,
					'label'  => __( 'dismissed', 'wp-easycart' ),
					'tip'    => __( 'Problems you chose to leave as they are. They don’t count.', 'wp-easycart' ),
					'target' => 'ecsl2_dismissed',
					'tone'   => '',
				);
			}
			return array(
				'tiles' => $tiles,
				'when'  => $ago,
				'state' => $problems ? ( $bad ? 'bad' : 'warn' ) : 'ok',
				/* translators: %s: number of problems */
				'title' => $problems ? sprintf( _n( '%s thing needs you.', '%s things need you.', $problems, 'wp-easycart' ), number_format_i18n( $problems ) ) : __( 'Nothing needs you.', 'wp-easycart' ), /* the tiles say how many were checked and dismissed */
				'sub'   => implode( ' · ', $parts ),
			);
		}

		/**
		 * The scan's parts as HTML ( drawn by PHP on load and again after a fix ).
		 *
		 * @param array $scan wp_easycart_store_links::scan().
		 * @return array status, problems, fixed, info: HTML.
		 */
		public static function parts( $scan ) {
			$status = self::status( $scan );
			ob_start();
			?>
			<div class="ecsl2-status is-<?php echo esc_attr( $status['state'] ); ?>" id="ecsl2_status" role="status">
				<div class="ecsl2-status-main"><?php echo self::state_icon( $status['state'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?><b><?php echo esc_html( $status['title'] ); ?></b></div>
				<ul class="ecsl2-stats">
					<?php
					foreach ( $status['tiles'] as $tile ) {
						list( $attrs, $after ) = self::described( $tile['tip'] );
						echo '<li><a class="ecsl2-stat' . ( '' !== $tile['tone'] ? ' is-' . esc_attr( $tile['tone'] ) : '' ) . '" href="#' . esc_attr( $tile['target'] ) . '"' . $attrs . '>' . self::icon( $tile['icon'] ) . '<b>' . esc_html( number_format_i18n( $tile['count'] ) ) . '</b> <span>' . esc_html( $tile['label'] ) . '</span></a>' . $after . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
					}
					?>
				</ul>
			</div>
			<?php
			$status_html = ob_get_clean();

			ob_start();
			if ( $scan['problems'] ) {
				foreach ( $scan['problems'] as $problem ) {
					self::print_problem( $problem, true );
				}
			} else {
				echo '<p class="ecsl2-empty is-ok">' . self::state_icon( 'ok' ) . esc_html__( 'Nothing needs you.', 'wp-easycart' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup.
			}
			self::print_dismissed( isset( $scan['dismissed'] ) ? (array) $scan['dismissed'] : array() );
			$problems_html = ob_get_clean();

			ob_start();
			$log = wp_easycart_store_links::log_entries( 30 );
			if ( $log ) {
				$kinds = array(
					'base'           => 'store',
					'refresh'        => 'refresh',
					'refresh_failed' => 'alert',
					'child_page'     => 'file-text',
					'old_slug'       => 'corner',
					'fix'            => 'wrench',
					'redirect'       => 'arrow',
					'deleted'        => 'trash',
				);
				$shown = array_slice( $log, 0, 12 );
				echo '<ul class="ecsl2-log">';
				foreach ( $shown as $i => $entry ) {
					if ( 5 === $i ) {
						/* translators: %s: number of entries */
						echo '</ul><details class="ecsl2-more"><summary>' . esc_html( sprintf( __( 'Show %s more', 'wp-easycart' ), number_format_i18n( count( $shown ) - 5 ) ) ) . '</summary><ul class="ecsl2-log">';
					}
					$who = $entry['auto'] ? __( 'On its own', 'wp-easycart' ) : ( '' !== $entry['who'] ? $entry['who'] : __( 'You', 'wp-easycart' ) );
					echo '<li class="is-' . ( $entry['auto'] ? 'auto' : 'manual' ) . '"><span class="ecsl2-log-ic" aria-hidden="true">' . self::icon( isset( $kinds[ $entry['kind'] ] ) ? $kinds[ $entry['kind'] ] : 'check' ) . '</span><span class="ecsl2-log-text">' . esc_html( $entry['text'] ) . '</span><span class="ecsl2-log-when">' . self::icon( $entry['auto'] ? 'wand' : 'user' ) . esc_html( $who ) . ' · ' . esc_html( function_exists( 'wp_easycart_admin_date' ) ? wp_easycart_admin_date( (int) $entry['t'] + (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ), 'day_time' ) : gmdate( 'Y-m-d H:i', (int) $entry['t'] ) ) . '</span></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
				}
				echo '</ul>' . ( count( $shown ) > 5 ? '</details>' : '' );
			} else {
				echo '<p class="ecsl2-empty">' . self::icon( 'wand' ) . esc_html__( 'Nothing in the last 30 days.', 'wp-easycart' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup.
			}
			$fixed_html = ob_get_clean();

			ob_start();
			foreach ( $scan['info'] as $info ) {
				self::print_problem( $info );
			}
			$info_html = ob_get_clean();

			$missing = wp_easycart_store_links::not_found( wp_easycart_store_links::NOT_FOUND_DAYS );
			ob_start();
			self::print_not_found( $missing );
			$missing_html = ob_get_clean();

			$redirects = wp_easycart_store_links::redirects();
			ob_start();
			self::print_redirects( $redirects );
			$redirects_html = ob_get_clean();

			return array(
				'status'          => $status_html,
				'problems'        => $problems_html,
				'fixed'           => $fixed_html,
				'info'            => $info_html,
				'count'           => wp_easycart_store_links::needs( $scan )['count'],
				'state'           => $status['state'],
				'not_found'       => $missing_html,
				'not_found_count' => count( $missing ),
				'redirects'       => $redirects_html,
				'redirects_count' => count( $redirects ),
			);
		}

		/** "Google", "your page /blog/june/": where an address's visitors came from. */
		private static function from_words( $row ) {
			switch ( $row['from'] ) {
				case 'google':
					return array( 'search', __( 'Google', 'wp-easycart' ), __( 'From a Google search', 'wp-easycart' ) );
				case 'search':
					return array( 'search', __( 'Search', 'wp-easycart' ), __( 'From a search engine', 'wp-easycart' ) );
				case 'site':
					return array( 'globe', __( 'Other site', 'wp-easycart' ), __( 'From a link on another site', 'wp-easycart' ) );
				case 'own':
					return array( 'corner', __( 'Your site', 'wp-easycart' ), __( 'From a link on one of your own pages', 'wp-easycart' ) );
			}
			return array( 'keyboard', __( 'Typed', 'wp-easycart' ), __( 'Typed, bookmarked or opened from an app', 'wp-easycart' ) );
		}

		/**
		 * The Not found list: each address, its hits, where its visitors came from, the item it most likely meant, Send there,
		 * Choose… and Leave it.
		 *
		 * @param array $rows wp_easycart_store_links::not_found().
		 */
		private static function print_not_found( $rows ) {
			if ( ! $rows ) {
				echo '<p class="ecsl2-empty is-ok">' . self::state_icon( 'ok' ) . esc_html__( 'No Page not found on your store in the last 60 days.', 'wp-easycart' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup.
				return;
			}
			$can = wp_easycart_store_links::can_fix( 'redirect' );
			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- every part below is built from escaped values.
			?>
			<div class="ecsl2-tablewrap">
				<table class="ecsl2-table ecsl2-notfound">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Address', 'wp-easycart' ); ?></th>
							<th scope="col" class="is-num"><?php esc_html_e( 'Hits', 'wp-easycart' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Last', 'wp-easycart' ); ?></th>
							<th scope="col"><?php esc_html_e( 'From', 'wp-easycart' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Best match', 'wp-easycart' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'wp-easycart' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php
						foreach ( $rows as $row ) {
							$from = self::from_words( $row );
							?>
						<tr data-path="<?php echo esc_attr( $row['path'] ); ?>">
							<td class="ecsl2-mono"><?php echo esc_html( wp_easycart_store_links::shown_path( $row['path'] ) ); ?></td>
							<td class="is-num"><span class="ecsl2-hits"><?php echo esc_html( number_format_i18n( $row['hits'] ) ); ?></span></td>
							<td class="ecsl2-sub">
								<?php
								/* translators: %s: how long ago */
								echo esc_html( sprintf( __( '%s ago', 'wp-easycart' ), human_time_diff( $row['last'], time() ) ) );
								?>
							</td>
							<td>
								<span class="ecsl2-from" data-ecsl2-tip="<?php echo esc_attr( $from[2] ); ?>"><?php echo self::icon( $from[0] ); ?><?php echo esc_html( $from[1] ); ?></span>
								<?php
								foreach ( $row['own'] as $own ) {
									echo ' <a class="ecsl2-mono ecsl2-sub" href="' . esc_url( home_url( wp_easycart_store_links::shown_path( $own ) ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( wp_easycart_store_links::shown_path( $own ) ) . '</a>';
								}
								?>
							</td>
							<td>
								<?php
								if ( $row['match'] ) {
									echo '<span class="ecsl2-match">' . esc_html( ucfirst( $row['match']['words'] ) ) . '</span> <span class="ecsl2-mono ecsl2-sub">' . esc_html( $row['match']['path'] ) . '</span>';
									if ( 'old' === $row['match']['why'] ) {
										echo ' <span class="ecsl2-lane" data-ecsl2-tip="' . esc_attr__( 'This was its address before', 'wp-easycart' ) . '">' . self::icon( 'history' ) . '<span class="screen-reader-text">' . esc_html__( '( its old address )', 'wp-easycart' ) . '</span></span>';
									}
								} else {
									echo '<span class="ecsl2-sub">–<span class="screen-reader-text">' . esc_html__( 'None found', 'wp-easycart' ) . '</span></span>';
								}
								?>
							</td>
							<td class="ecsl2-cell-actions">
								<?php if ( $can ) { ?>
									<?php
									if ( $row['match'] ) {
										list( $attrs, $after ) = self::described( __( 'This address goes to the best match from now on.', 'wp-easycart' ) );
										echo '<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary ecsl2-fixbtn" data-ecsl2-fix="redirect" data-args="' . esc_attr( wp_json_encode( array( 'path' => $row['path'], 'post' => (int) $row['match']['post'] ) ) ) . '"' . $attrs . '>' . self::icon( 'arrow' ) . '<span>' . esc_html__( 'Send there', 'wp-easycart' ) . '</span></button>' . $after;
									}
									?>
								<button type="button" class="ecv2-btn ecv2-btn-sm ecsl2-fixbtn" data-ecsl2-choose="<?php echo esc_attr( $row['path'] ); ?>" data-ecsl2-tip="<?php esc_attr_e( 'Pick the product, category or brand it should go to', 'wp-easycart' ); ?>"><?php echo self::icon( 'search' ); ?><span><?php esc_html_e( 'Choose…', 'wp-easycart' ); ?></span></button>
								<button type="button" class="ecsl2-ib" data-ecsl2-forget="<?php echo esc_attr( $row['path'] ); ?>" data-ecsl2-tip="<?php esc_attr_e( 'Leave it: it comes back if shoppers keep hitting it', 'wp-easycart' ); ?>"><span class="screen-reader-text"><?php esc_html_e( 'Leave it', 'wp-easycart' ); ?></span><?php echo self::icon( 'x' ); ?></button>
								<?php } ?>
							</td>
						</tr>
						<?php } ?>
					</tbody>
				</table>
			</div>
			<?php
			// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		/**
		 * The saved redirects: old address, where it goes now, why, how often used, Remove.
		 *
		 * @param array $rows wp_easycart_store_links::redirects().
		 */
		private static function print_redirects( $rows ) {
			if ( ! $rows ) {
				echo '<p class="ecsl2-empty">' . esc_html__( 'No redirects yet.', 'wp-easycart' ) . self::tip( __( 'They are added when a category, brand or store menu item gets a new address or is deleted with its address sent on, when a deleted product’s address is sent on, and with Send there.', 'wp-easycart' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
				return;
			}
			$can = wp_easycart_store_links::can_fix( 'redirect' );
			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- every part below is built from escaped values.
			?>
			<div class="ecsl2-tablewrap">
				<table class="ecsl2-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Old address', 'wp-easycart' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Goes to', 'wp-easycart' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Why', 'wp-easycart' ); ?></th>
							<th scope="col" class="is-num"><?php esc_html_e( 'Used', 'wp-easycart' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'wp-easycart' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( array_slice( $rows, 0, 200 ) as $row ) { ?>
						<tr>
							<td class="ecsl2-mono"><?php echo esc_html( wp_easycart_store_links::shown_path( $row['from'] ) ); ?></td>
							<td>
								<?php
								if ( '' === $row['to'] ) {
									echo '<span class="ecsl2-404" data-ecsl2-tip="' . esc_attr__( 'What it pointed at is switched off or gone, so shoppers get Page not found.', 'wp-easycart' ) . '">' . self::icon( 'x' ) . esc_html__( 'Nowhere now', 'wp-easycart' ) . '</span>';
								} else {
									echo '<span class="ecsl2-goes">' . self::icon( 'arrow' );
									if ( '' !== $row['item'] ) {
										echo '<span class="ecsl2-match">' . esc_html( ucfirst( $row['item'] ) ) . '</span> ';
									}
									echo '<span class="ecsl2-mono ecsl2-sub">' . esc_html( $row['to'] ) . '</span></span>';
								}
								?>
							</td>
							<td class="ecsl2-sub"><?php echo esc_html( $row['note'] ); ?></td>
							<td class="is-num"><?php echo esc_html( number_format_i18n( $row['hits'] ) ); ?></td>
							<td class="ecsl2-cell-actions">
								<?php if ( $can ) { ?>
								<button type="button" class="ecsl2-ib" data-ecsl2-unredirect="<?php echo esc_attr( $row['key'] ); ?>" data-ecsl2-tip="<?php esc_attr_e( 'Remove this redirect', 'wp-easycart' ); ?>"><span class="screen-reader-text"><?php esc_html_e( 'Remove', 'wp-easycart' ); ?></span><?php echo self::icon( 'trash' ); ?></button>
								<?php } ?>
							</td>
						</tr>
						<?php } ?>
					</tbody>
				</table>
			</div>
			<?php
			// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		/**
		 * What the store owner dismissed, with Show again ( 6.0.8 ).
		 *
		 * @param array $hidden scan()'s dismissed: id, state, count, title.
		 */
		private static function print_dismissed( $hidden ) {
			if ( ! $hidden ) {
				return;
			}
			$total = array_sum( wp_list_pluck( $hidden, 'count' ) );
			?>
			<?php list( $attrs, $cue, $after ) = self::summary_tip( __( 'These don’t count in Diagnostics or the menu. Anything new that turns up still shows above. Show them again to see and fix them.', 'wp-easycart' ) ); ?>
			<details class="ecsl2-more ecsl2-dismissed" id="ecsl2_dismissed">
				<summary<?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- described() escapes. ?>>
					<?php
					echo self::icon( 'bell-off' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup.
					/* translators: %s: number of problems */
					echo esc_html( sprintf( __( 'Dismissed ( %s )', 'wp-easycart' ), number_format_i18n( $total ) ) );
					echo $cue; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup.
					?>
				</summary>
				<?php echo $after; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- described() escapes. ?>
				<ul class="ecsl2-items">
					<?php foreach ( $hidden as $problem ) { ?>
					<li><?php echo self::state_icon( $problem['state'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?><span class="ecsl2-row-text"><?php echo esc_html( $problem['title'] ); ?></span> <button type="button" class="ecv2-btn ecv2-btn-sm" data-ecsl2-restore="<?php echo esc_attr( $problem['id'] ); ?>"><?php echo self::icon( 'bell' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?><span><?php esc_html_e( 'Show again', 'wp-easycart' ); ?></span></button></li>
					<?php } ?>
				</ul>
			</details>
			<?php
		}

		/**
		 * One problem ( or a good-to-know line ) with its rows and fixes.
		 *
		 * @param array $problem scan() item.
		 * @param bool  $dismiss A problem the store owner can dismiss ( 6.0.8 ): it, and each of its rows.
		 */
		private static function print_problem( $problem, $dismiss = false ) {
			$one   = $dismiss && isset( $problem['count'] ) && (int) $problem['count'] > 1 ? $problem['id'] : '';
			$state = in_array( $problem['state'], array( 'ok', 'bad', 'warn' ), true ) ? $problem['state'] : 'info';
			?>
			<div class="ecsl2-row is-<?php echo esc_attr( $problem['state'] ); ?>" data-problem="<?php echo esc_attr( $problem['id'] ); ?>">
				<span class="ecsl2-bar" aria-hidden="true"></span>
				<div class="ecsl2-row-body">
					<div class="ecsl2-row-head"><?php echo self::state_icon( $state ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?><b class="ecsl2-row-title"><?php echo esc_html( $problem['title'] ); ?></b><?php echo self::tip( $problem['text'], __( 'Why', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></div>
					<?php
					if ( $problem['rows'] ) {
						$ecsl2_shown = array_slice( $problem['rows'], 0, wp_easycart_store_links::SHOW );
						$ecsl2_more  = array_slice( $problem['rows'], wp_easycart_store_links::SHOW );
						echo '<ul class="ecsl2-items">';
						foreach ( $ecsl2_shown as $row ) {
							self::print_row( $row, $one );
						}
						echo '</ul>';
						if ( $ecsl2_more ) {
							echo '<details class="ecsl2-more"><summary>' . esc_html( sprintf( /* translators: %s: number of rows */ __( 'Show %s more', 'wp-easycart' ), number_format_i18n( count( $ecsl2_more ) ) ) ) . '</summary><ul class="ecsl2-items">';
							foreach ( $ecsl2_more as $row ) {
								self::print_row( $row, $one );
							}
							echo '</ul></details>';
						}
						if ( isset( $problem['count'] ) && (int) $problem['count'] > count( $problem['rows'] ) ) {
							/* translators: %s: number of rows not listed */
							echo '<p class="ecsl2-hint">' . esc_html( sprintf( __( '+%s more', 'wp-easycart' ), number_format_i18n( (int) $problem['count'] - count( $problem['rows'] ) ) ) ) . self::tip( __( 'Not listed here: fix these, then Check again.', 'wp-easycart' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
						}
					}
					?>
					<?php if ( $problem['fixes'] || $dismiss ) { ?>
					<div class="ecsl2-actions">
						<?php
						self::print_fixes( $problem['fixes'] );
						if ( $dismiss ) {
							$count = isset( $problem['count'] ) ? (int) $problem['count'] : 1;
							list( $attrs, $after ) = self::described( __( 'Stop counting this. Anything new that turns up still shows.', 'wp-easycart' ) );
							/* translators: %s: number of problems */
							echo '<button type="button" class="ecv2-btn ecv2-btn-ghost ecsl2-dismiss" data-ecsl2-dismiss="' . esc_attr( $problem['id'] ) . '"' . $attrs . '>' . self::icon( 'bell-off' ) . '<span>' . esc_html( $count > 1 ? sprintf( __( 'Dismiss all %s', 'wp-easycart' ), number_format_i18n( $count ) ) : __( 'Dismiss', 'wp-easycart' ) ) . '</span></button>' . $after; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
						}
						?>
					</div>
					<?php } ?>
				</div>
			</div>
			<?php
		}

		/**
		 * One row of a problem: its words and fixes; a shared address as who shoppers see and who never shows ( 6.0.8 polish ).
		 *
		 * @param array  $row     scan() row.
		 * @param string $problem The problem's id when the row can be dismissed on its own.
		 */
		private static function print_row( $row, $problem = '' ) {
			$dismiss = '' !== $problem && isset( $row['key'] ) ? self::row_dismiss_html( $problem, $row['key'], empty( $row['shared'] ) ? $row['text'] : $row['shared']['path'] ) : '';
			if ( empty( $row['shared'] ) ) {
				echo '<li><span class="ecsl2-row-text">' . esc_html( $row['text'] ) . '</span> ';
				self::print_fixes( $row['fixes'], true );
				echo $dismiss . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- row_dismiss_html() escapes every value.
				return;
			}
			$shared  = $row['shared'];
			$blocked = 'bad' === $shared['state'];
			$keep    = self::item_chip( isset( $shared['keep_owner'] ) ? $shared['keep_owner'] : null, $shared['keep'] ) . self::edit_link( $shared['keep_edit'] );
			$lane    = function ( $icon, $words ) {
				return '<span class="ecsl2-lane" data-ecsl2-tip="' . esc_attr( $words ) . '">' . self::icon( $icon ) . '<span class="screen-reader-text">' . esc_html( $words ) . ': </span></span>';
			};
			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- every part below is built from escaped values.
			?>
			<li class="ecsl2-shared is-<?php echo esc_attr( $shared['state'] ); ?>">
				<div class="ecsl2-shared-head"><a class="ecsl2-mono ecsl2-shared-path" href="<?php echo esc_url( $shared['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $shared['path'] ); ?><?php echo self::icon( 'external' ); ?><span class="screen-reader-text"> <?php esc_html_e( '( opens in a new tab )', 'wp-easycart' ); ?></span></a><?php echo $dismiss; ?></div>
				<ul class="ecsl2-lanes">
					<?php if ( $blocked ) { ?>
					<li class="is-bad"><?php echo $lane( 'x', __( 'Shoppers get', 'wp-easycart' ) ); ?><b class="ecsl2-404"><?php esc_html_e( 'Page not found', 'wp-easycart' ); ?></b></li>
					<li class="is-hidden"><?php echo $lane( 'eye-off', __( 'Should show', 'wp-easycart' ) ); ?><?php echo $keep; ?></li>
					<?php } else { ?>
					<li class="is-shown"><?php echo $lane( 'eye', __( 'Shoppers see', 'wp-easycart' ) ); ?><?php echo $keep; ?></li>
					<?php } ?>
					<?php foreach ( $shared['moved'] as $i => $moved ) { ?>
					<li class="<?php echo $blocked && 0 === $i ? 'is-first' : 'is-hidden'; ?>">
						<?php
						echo $lane( $blocked && 0 === $i ? 'ban' : 'eye-off', $blocked && 0 === $i ? __( 'Found first', 'wp-easycart' ) : __( 'Never shows', 'wp-easycart' ) );
						echo self::item_chip( $moved['owner'], $moved['words'] );
						echo $moved['off'] ? ' <span class="ecsl2-tag">' . esc_html__( 'switched off', 'wp-easycart' ) . '</span>' : '';
						echo $moved['owner'] ? self::edit_link( $moved['owner']['edit'] ) : '';
						echo ' ' . self::fix_html( $moved['fix'], true );
						?>
					</li>
					<?php } ?>
				</ul>
			</li>
			<?php
			// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		/**
		 * A row's own Dismiss ( for a fix that won't work on one item ).
		 *
		 * @param string $problem Problem id.
		 * @param string $key     The row's key.
		 * @param string $words   What the row is, for screen readers.
		 * @return string HTML.
		 */
		private static function row_dismiss_html( $problem, $key, $words ) {
			/* translators: %s: the item or address */
			return ' <button type="button" class="ecsl2-ib ecsl2-dismiss-one" data-ecsl2-dismiss="' . esc_attr( $problem ) . '" data-key="' . esc_attr( $key ) . '" data-ecsl2-tip="' . esc_attr__( 'Dismiss this one', 'wp-easycart' ) . '"><span class="screen-reader-text">' . esc_html( sprintf( __( 'Dismiss %s', 'wp-easycart' ), $words ) ) . '</span>' . self::icon( 'bell-off' ) . '</button>';
		}

		/**
		 * Fix buttons: a fix runs through AJAX, a job through the Diagnostics job runner, a link opens.
		 *
		 * @param array $fixes Fixes.
		 * @param bool  $small Small buttons.
		 */
		public static function print_fixes( $fixes, $small = false ) {
			foreach ( (array) $fixes as $i => $fix ) {
				echo self::fix_html( $fix, $small, 0 === $i ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fix_html() escapes every value.
			}
		}

		/**
		 * The trace's fixes as plain data for the script ( a fix's code and args, a link's address ).
		 *
		 * @param array $trace wp_easycart_store_links::trace().
		 * @return array
		 */
		private static function trace_for_js( $trace ) {
			foreach ( $trace['steps'] as $i => $step ) {
				$fixes = array();
				foreach ( (array) $step['fixes'] as $fix ) {
					if ( '' !== $fix['code'] && ! wp_easycart_store_links::can_fix( $fix['code'] ) ) {
						continue;
					}
					$fixes[] = array(
						'code'  => (string) $fix['code'],
						'label' => (string) $fix['label'],
						'args'  => isset( $fix['args'] ) ? (object) $fix['args'] : new stdClass(),
						'url'   => isset( $fix['url'] ) ? esc_url_raw( $fix['url'] ) : '',
						'to'    => isset( $fix['to'] ) ? (string) $fix['to'] : '',
					);
				}
				$trace['steps'][ $i ]['fixes'] = $fixes;
			}
			unset( $trace['matches'] );
			return $trace;
		}

		/**
		 * Under an editor's page address ( product, category, brand, store menu item ): whether shoppers can open the page, why
		 * not, the fix ( run in place, 6.0.8 polish ), Test this page ( a window with the whole test ), and the old addresses that
		 * come here.
		 *
		 * @param int  $post_id The item's store page.
		 * @param bool       $assets Print the styles and the window and queue the script ( false: a line drawn again by AJAX ).
		 * @param array|null $status page_status() when the caller has it already ( the products list's flag ).
		 * @return string HTML ( '' for a page that isn't a store item page yet ).
		 */
		public static function page_address_html( $post_id, $assets = true, $status = null ) {
			if ( ! class_exists( 'wp_easycart_store_links' ) || ! method_exists( 'wp_easycart_store_links', 'page_status' ) || (int) $post_id <= 0 ) {
				return '';
			}
			$status = is_array( $status ) ? $status : wp_easycart_store_links::page_status( (int) $post_id );
			if ( ! $status ) {
				return '';
			}
			$can  = self::can_use_editor();
			$html = '';
			if ( $assets && ! self::$address_css ) {
				self::$address_css = true;
				/* the line's own look, before store-links-v2.css arrives in the footer */
				$html .= '<style>.ecsl2-addr{display:flex;flex-direction:column;gap:7px;margin-top:8px;font-size:13px;line-height:1.45;color:#475569}.ecsl2-addr svg{flex:none}.ecsl2-addr-top,.ecsl2-addr-actions,.ecsl2-addr-old{display:flex;flex-wrap:wrap;align-items:center;gap:6px 8px}.ecsl2-addr-chip{display:inline-flex;align-items:center;gap:6px;padding:2px 10px 2px 3px;border-radius:999px;font-size:12px;font-weight:600;background:#ecfdf3;color:#15803d}.ecsl2-addr.is-warn .ecsl2-addr-chip{background:#fffbeb;color:#b45309}.ecsl2-addr.is-bad .ecsl2-addr-chip{background:#fef2f2;color:#b91c1c}.ecsl2-addr .ecsl2-sic{width:18px;height:18px}.ecsl2-addr .ecsl2-sic svg{width:12px;height:12px}.ecsl2-addr-others{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:5px}.ecsl2-addr-others li{display:flex;align-items:center;gap:6px;margin:0;min-width:0}.ecsl2-addr-actions .ecv2-btn{height:auto;min-height:30px;line-height:1.3;white-space:normal;text-align:left;padding-top:5px;padding-bottom:5px;display:inline-flex;align-items:center;gap:6px}.ecsl2-path>span{white-space:nowrap}.ecsl2-addr-old{color:#64748b;font-size:12px}.ecsl2-addr-old code{font-size:11.5px;background:#f1f5f9;padding:0 4px;border-radius:3px}.ecsl2-addr-msg{color:#14532d;font-size:12.5px}.ecsl2-addr-msg.is-error{color:#b91c1c}.ecsl2-addr-msg[hidden]{display:none}</style>';
			}
			if ( $assets && $can ) {
				self::enqueue_editor();
				$html .= self::dialog_html();
			}
			$roles = array(
				'shown'  => array( 'eye', __( 'Shoppers see this one instead', 'wp-easycart' ) ),
				'hidden' => array( 'eye-off', __( 'Uses the same address and never shows', 'wp-easycart' ) ),
				'first'  => array( 'ban', __( 'Switched off, but WordPress finds it first', 'wp-easycart' ) ),
			);
			$html .= '<div class="ecsl2-addr is-' . esc_attr( $status['state'] ) . '" data-ecsl2-addr="' . (int) $post_id . '" data-url="' . esc_url( $status['url'] ) . '" data-full="' . esc_url( $status['test'] ) . '">';
			$html .= '<div class="ecsl2-addr-top"><span class="ecsl2-addr-chip">' . self::state_icon( $status['state'] ) . esc_html( $status['chip'] ) . '</span>' . self::tip( $status['text'], __( 'Why', 'wp-easycart' ) ) . '</div>';
			if ( ! empty( $status['others'] ) ) {
				$html .= '<ul class="ecsl2-addr-others">';
				foreach ( $status['others'] as $other ) {
					$role  = isset( $roles[ $other['role'] ] ) ? $roles[ $other['role'] ] : $roles['hidden'];
					$html .= '<li class="is-' . esc_attr( $other['role'] ) . '"><span class="ecsl2-lane" data-ecsl2-tip="' . esc_attr( $role[1] ) . '">' . self::icon( $role[0] ) . '<span class="screen-reader-text">' . esc_html( $role[1] ) . ': </span></span>' . self::item_chip( $other['owner'], $other['words'] ) . '</li>';
				}
				$html .= '</ul>';
			}
			if ( $can ) {
				$html .= '<div class="ecsl2-addr-actions">';
				foreach ( (array) $status['fixes'] as $fix ) {
					if ( '' === $fix['code'] ) {
						continue;
					}
					$html .= self::fix_html( array_merge( $fix, array( 'primary' => true ) ), true );
				}
				list( $attrs, $after ) = self::described( __( 'Follows this page’s address the way WordPress does, and opens it as a shopper would.', 'wp-easycart' ) );
				$html                 .= '<button type="button" class="ecv2-btn ecv2-btn-sm ecsl2-addr-test" data-ecsl2-test aria-haspopup="dialog"' . $attrs . '>' . self::icon( 'play' ) . '<span>' . esc_html__( 'Test this page', 'wp-easycart' ) . '</span></button>' . $after;
				$html                 .= '</div>';
			}
			if ( $status['old'] ) {
				$shown = array_slice( $status['old'], 0, 4 );
				$codes = array();
				foreach ( $shown as $old ) {
					$codes[] = '<code>' . esc_html( $old ) . '</code>';
				}
				$more  = count( $status['old'] ) - count( $shown );
				$words = _n( 'Its old address comes here', 'Its old addresses come here', count( $status['old'] ), 'wp-easycart' );
				$html .= '<div class="ecsl2-addr-old"><span class="ecsl2-lane" data-ecsl2-tip="' . esc_attr( $words ) . '">' . self::icon( 'history' ) . '<span class="screen-reader-text">' . esc_html( $words ) . ': </span></span>' . implode( ' ', $codes );
				/* translators: %d: more addresses */
				$html .= $more > 0 ? ' ' . esc_html( sprintf( __( '+%d more', 'wp-easycart' ), $more ) ) : '';
				$html .= '</div>';
			}
			$html .= '<span class="ecsl2-addr-msg" role="status" aria-live="polite" hidden></span>';
			$html .= '</div>';
			return $html;
		}

		/**
		 * The products list's flag beside a product whose page shoppers can't open ( 6.0.8, Matt: "a small icon to hover next to the
		 * product title that tells the user what is wrong … and quickly navigate to where to correct it" ). The icon's tooltip says what
		 * is wrong; a click opens a panel with the same line the product editor shows ( the problem, its fixes, Test this page ) and a
		 * link to the editor. A product with no store page of its own gets Give it its own page ( fix product_page ).
		 *
		 * @param int    $product_id The product.
		 * @param int    $post_id    Its store page ( ec_product.post_id ).
		 * @param string $edit_url   Its editor.
		 * @return string HTML; '' when its page opens for shoppers or the person can't fix it.
		 */
		public static function row_flag_html( $product_id, $post_id, $edit_url ) {
			if ( ! self::can_use_editor() || ! class_exists( 'wp_easycart_store_links' ) || ! method_exists( 'wp_easycart_store_links', 'page_status' ) ) {
				return '';
			}
			$product_id = (int) $product_id;
			$post_id    = (int) $post_id;
			$status     = $post_id > 0 ? wp_easycart_store_links::page_status( $post_id ) : null;
			if ( $status && 'ok' === $status['state'] ) {
				return '';
			}
			if ( $status ) {
				$state = $status['state'];
				$words = $status['chip'] . ( '' !== $status['text'] ? ': ' . $status['text'] : '' );
				$body  = self::page_address_html( $post_id, false, $status );
			} else {
				$state = 'bad';
				$chip  = __( 'Shoppers get Page not found', 'wp-easycart' );
				$text  = ( $post_id > 0 && get_post( $post_id ) ) ? __( 'It links to a page that isn’t one of your store’s pages.', 'wp-easycart' ) : __( 'It has no store page.', 'wp-easycart' );
				$words = $chip . ': ' . $text;
				$body  = '<div class="ecsl2-addr is-bad ecsl2-addr-nopage" data-ecsl2-nopage="' . $product_id . '">'
					. '<div class="ecsl2-addr-top"><span class="ecsl2-addr-chip">' . self::state_icon( 'bad' ) . esc_html( $chip ) . '</span>' . self::tip( $text, __( 'Why', 'wp-easycart' ) ) . '</div>'
					. '<div class="ecsl2-addr-actions"><button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" data-ecsl2-makepage="' . $product_id . '">' . self::icon( 'wand' ) . '<span>' . esc_html__( 'Give it its own page', 'wp-easycart' ) . '</span></button></div>'
					. '<span class="ecsl2-addr-msg" role="status" aria-live="polite" hidden></span></div>';
			}
			$pop                   = 'ecsl2_rowpop_' . $product_id;
			list( $attrs, $after ) = self::described( $words );
			$html                  = self::row_assets();
			$html                 .= '<button type="button" class="ecsl2-rowflag is-' . esc_attr( $state ) . '" aria-expanded="false" aria-controls="' . esc_attr( $pop ) . '"' . $attrs . '>' . self::icon( 'unlink' ) . '<span class="screen-reader-text">' . esc_html__( 'Page problem', 'wp-easycart' ) . '</span></button>' . $after;
			$html                 .= '<div class="ecsl2-rowpop" id="' . esc_attr( $pop ) . '" data-product="' . $product_id . '" data-post="' . $post_id . '" role="group" aria-label="' . esc_attr__( 'Its page', 'wp-easycart' ) . '" hidden>' . $body
				. '<p class="ecsl2-rowpop-foot"><a class="ecsl2-rowpop-edit" href="' . esc_url( $edit_url ) . '">' . self::icon( 'edit' ) . '<span>' . esc_html__( 'Edit the product', 'wp-easycart' ) . '</span></a></p></div>';
			return $html;
		}

		/**
		 * The row flags' script, styles and Test this page window, once a page.
		 *
		 * @var bool
		 */
		private static $row_assets = false;

		/**
		 * The row flags' script and styles ( store-links-v2.js / .css in the footer ), the flag's own look before they arrive, and the
		 * Test this page window ( the script moves it out of the table ).
		 *
		 * @return string HTML, once a page.
		 */
		private static function row_assets() {
			if ( self::$row_assets ) {
				return '';
			}
			self::$row_assets = true;
			self::enqueue_editor();
			return '<style>.ecsl2-titleline{display:flex;align-items:center;gap:6px;min-width:0}.ecsl2-titleline>.ecv2-product-title-text{min-width:0}.ecsl2-titleline .ecsl2-rowflag{flex:none;margin:0}.ecsl2-rowflag{display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;margin:0 0 0 6px;padding:0;border:0;border-radius:6px;background:#fef2f2;color:#b91c1c;cursor:pointer;vertical-align:middle}.ecsl2-rowflag.is-warn{background:#fffbeb;color:#b45309}.ecsl2-rowflag.is-ok{background:#ecfdf3;color:#15803d}.ecsl2-rowflag svg{width:14px;height:14px}.ecsl2-rowpop[hidden]{display:none}</style>' . self::dialog_html();
		}

		/**
		 * The Test this page window is on the page.
		 *
		 * @var bool
		 */
		private static $dialog = false;

		/** The Test this page window ( once a page ): the test, its fixes and the live test, run where the item is edited. */
		private static function dialog_html() {
			if ( self::$dialog ) {
				return '';
			}
			self::$dialog = true;
			ob_start();
			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- icons and tips are built from escaped values.
			?>
			<dialog class="ecsl2 ecsl2-dlg" id="ecsl2_dlg" aria-labelledby="ecsl2_dlg_h">
				<div class="ecsl2-dlg-head">
					<h2 id="ecsl2_dlg_h"><?php echo self::icon( 'play' ); ?><?php esc_html_e( 'Test this page', 'wp-easycart' ); ?></h2>
					<?php echo self::tip( __( 'Store links follows this page’s address the way WordPress does, says where it stops working, and opens it as a shopper would. A fix runs here and the test runs again.', 'wp-easycart' ), __( 'About this test', 'wp-easycart' ) ); ?>
					<button type="button" class="ecsl2-dlg-x" data-ecsl2-close aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>"><?php echo self::icon( 'x' ); ?></button>
				</div>
				<p class="ecsl2-dlg-url"><?php echo self::icon( 'link' ); ?><a class="ecsl2-mono" id="ecsl2_dlg_url" href="#" target="_blank" rel="noopener noreferrer"></a></p>
				<div class="ecsl2-flash" id="ecsl2_dlg_flash" role="status" aria-live="polite" hidden></div>
				<div class="ecsl2-result" id="ecsl2_dlg_result" aria-live="polite"></div>
				<div class="ecsl2-dlg-foot">
					<a class="ecv2-btn ecv2-btn-sm ecv2-btn-ghost" id="ecsl2_dlg_full" href="#" target="_blank" rel="noopener noreferrer"><?php echo self::icon( 'external' ); ?><span><?php esc_html_e( 'Open in Store links', 'wp-easycart' ); ?></span></a>
					<button type="button" class="ecv2-btn ecv2-btn-sm" data-ecsl2-close><?php esc_html_e( 'Close', 'wp-easycart' ); ?></button>
				</div>
			</dialog>
			<?php
			// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
			return (string) ob_get_clean();
		}

		/**
		 * Action wp_easycart_admin_messages: one notice when shoppers keep hitting Page not found on store links ( Mockup 4 ), never on
		 * Store links itself; Not now hides it for a week.
		 */
		public static function notice() {
			if ( self::is_page() || ! self::can_view() || ! class_exists( 'wp_easycart_store_links' ) || ! method_exists( 'wp_easycart_store_links', 'not_found_summary' ) ) {
				return;
			}
			$hidden = (int) get_user_meta( get_current_user_id(), self::NOTICE_META, true );
			if ( $hidden > time() - WEEK_IN_SECONDS ) {
				return;
			}
			$sum = wp_easycart_store_links::not_found_summary( 7 );
			/**
			 * Hits on store addresses that say Page not found in a week before the notice shows.
			 *
			 * @since 6.0.8
			 * @param int $hits Hits.
			 */
			if ( $sum['addresses'] < 1 || $sum['hits'] < (int) apply_filters( 'wp_easycart_store_links_notice_min_hits', 5 ) ) {
				return;
			}
			/* translators: 1: number of addresses, 2: number of times */
			$text   = sprintf( _n( 'Shoppers hit Page not found on %1$s store link this week ( %2$s times ).', 'Shoppers hit Page not found on %1$s store links this week ( %2$s times ).', $sum['addresses'], 'wp-easycart' ), number_format_i18n( $sum['addresses'] ), number_format_i18n( $sum['hits'] ) );
			/* translators: %s: number of addresses */
			$detail = $sum['matched'] ? sprintf( _n( '%s has a likely match you can send it to in one click.', '%s have a likely match you can send them to in one click.', $sum['matched'], 'wp-easycart' ), number_format_i18n( $sum['matched'] ) ) : __( 'Store links shows each address and lets you send it to the right product, category or brand.', 'wp-easycart' );
			$hide   = wp_nonce_url( admin_url( 'admin-post.php?action=wp_easycart_store_links_notice' ), 'wp-easycart-store-links-notice' );
			$notice = wp_easycart_admin::notice_html(
				'warning',
				$text,
				array(
					'detail'      => $detail,
					'dismissible' => false,
					'class'       => 'ecsl2-notice',
					'actions'     => array(
						array(
							'label'   => __( 'Open Store links', 'wp-easycart' ),
							'url'     => admin_url( 'admin.php?page=wp-easycart-status&subpage=store-links' ),
							'primary' => true,
						),
						array(
							'label' => __( 'Not now', 'wp-easycart' ),
							'url'   => $hide,
							'link'  => true,
						),
					),
				)
			);
			echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- notice_html() escapes every part.
		}

		/** admin-post wp_easycart_store_links_notice: Not now ( a week ). */
		public static function hide_notice() {
			check_admin_referer( 'wp-easycart-store-links-notice' );
			update_user_meta( get_current_user_id(), self::NOTICE_META, time() );
			wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=wp-easycart-products' ) );
			exit;
		}

		/** AJAX ecv2_store_links. */
		public static function ajax() {
			ecv2_store_links_guard();
			$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ecv2_store_links_guard() checked the nonce.
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_store_links_guard() checked the nonce.
			switch ( $do ) {
				case 'trace':
				case 'live':
					$url = wp_easycart_store_links::clean_url( isset( $_POST['url'] ) ? sanitize_text_field( wp_unslash( $_POST['url'] ) ) : '' );
					if ( is_wp_error( $url ) ) {
						wp_send_json_error( array( 'message' => $url->get_error_message() ) );
					}
					if ( 'live' === $do ) {
						wp_send_json_success( wp_easycart_store_links::live( $url ) );
					}
					wp_send_json_success( self::trace_for_js( wp_easycart_store_links::trace( $url ) ) );
					break;

				case 'trace_many':
					$lines = preg_split( '/[\r\n]+/', isset( $_POST['urls'] ) ? sanitize_textarea_field( wp_unslash( $_POST['urls'] ) ) : '' );
					$lines = array_values( array_unique( array_filter( array_map( 'trim', (array) $lines ) ) ) );
					$more  = count( $lines ) > wp_easycart_store_links::TEST_MAX;
					$rows  = array();
					foreach ( array_slice( $lines, 0, wp_easycart_store_links::TEST_MAX ) as $line ) {
						$url = wp_easycart_store_links::clean_url( $line );
						if ( is_wp_error( $url ) ) {
							$rows[] = array(
								'url'   => $line,
								'error' => $url->get_error_message(),
							);
							continue;
						}
						$rows[] = self::trace_for_js( wp_easycart_store_links::trace( $url ) );
					}
					wp_send_json_success(
						array(
							'rows' => $rows,
							'more' => $more,
						)
					);
					break;

				case 'find':
					wp_send_json_success( array( 'items' => wp_easycart_store_links::find_items( isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '' ) ) );
					break;

				case 'forget':
				case 'unredirect':
					if ( ! wp_easycart_store_links::can_fix( 'redirect' ) ) {
						wp_send_json_error( array( 'message' => __( 'You don’t have permission to do that.', 'wp-easycart' ) ) );
					}
					if ( 'forget' === $do ) {
						wp_easycart_store_links::forget_not_found( isset( $_POST['path'] ) ? sanitize_text_field( wp_unslash( $_POST['path'] ) ) : '' );
						$message = __( 'Left as it is. It comes back to the list if shoppers keep hitting it.', 'wp-easycart' );
					} else {
						$key = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
						if ( ! class_exists( 'ec_url_redirects' ) || ! ec_url_redirects::remove( $key ) ) {
							wp_send_json_error( array( 'message' => __( 'That redirect is already gone.', 'wp-easycart' ) ) );
						}
						/* translators: %s: the old address */
						$message = sprintf( __( 'Removed: %s says Page not found again unless something has that address.', 'wp-easycart' ), wp_easycart_store_links::shown_path( rawurldecode( $key ) ) );
					}
					wp_send_json_success( array( 'message' => $message ) + self::parts( wp_easycart_store_links::scan() ) );
					break;

				case 'scan':
					wp_send_json_success( self::parts( wp_easycart_store_links::scan( true ) ) );
					break;

				case 'dismiss':
				case 'restore':
					$problem = isset( $_POST['problem'] ) ? sanitize_key( wp_unslash( $_POST['problem'] ) ) : '';
					if ( 'restore' === $do ) {
						wp_easycart_store_links::restore( $problem );
						$message = __( 'Back on the list.', 'wp-easycart' );
					} else {
						$key  = isset( $_POST['key'] ) ? substr( (string) wp_unslash( $_POST['key'] ), 0, 400 ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared, exactly, with the problem's own keys ( dismiss() ): an address's name keeps its %XX.
						$done = wp_easycart_store_links::dismiss( $problem, $key );
						if ( is_wp_error( $done ) ) {
							wp_send_json_error( array( 'message' => $done->get_error_message() ) + self::parts( wp_easycart_store_links::scan( true ) ) );
						}
						$message = __( 'Dismissed. It doesn’t count in Diagnostics or the menu any more; anything new that turns up still shows. Find it under Dismissed to show it again.', 'wp-easycart' );
					}
					wp_send_json_success( array( 'message' => $message ) + self::parts( wp_easycart_store_links::scan( true ) ) );
					break;

				case 'address':
					$addr = isset( $_POST['addr'] ) ? (int) $_POST['addr'] : 0;
					wp_send_json_success( self::address_answer( $addr ) );
					break;

				case 'fix':
					$code = isset( $_POST['code'] ) ? sanitize_key( wp_unslash( $_POST['code'] ) ) : '';
					$args = isset( $_POST['args'] ) ? json_decode( wp_unslash( $_POST['args'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, each value cleaned below ( sanitize_text_field() would turn an address's %20 into nothing ).
					$args = is_array( $args ) ? $args : array();
					$args = array(
						'product' => isset( $args['product'] ) ? (int) $args['product'] : 0,
						'post'    => isset( $args['post'] ) ? (int) $args['post'] : 0,
						'path'    => isset( $args['path'] ) ? sanitize_text_field( (string) $args['path'] ) : '',
					);
					$addr = isset( $_POST['addr'] ) ? (int) $_POST['addr'] : 0; /* an editor's page: answer its line, not the screen's parts */
					$done = wp_easycart_store_links::run_fix( $code, $args );
					if ( is_wp_error( $done ) ) {
						wp_send_json_error( array( 'message' => $done->get_error_message() ) );
					}
					$scan = wp_easycart_store_links::scan( true ); /* the tab count, the menu badge */
					if ( $addr > 0 ) {
						wp_send_json_success(
							array(
								'message' => $done['message'],
								'code'    => $code,
								'renamed' => in_array( $code, array( 'unique_name', 'clean_name' ), true ) && $args['post'] === $addr,
							) + self::address_answer( $addr )
						);
					}
					wp_send_json_success( array( 'message' => $done['message'] ) + self::parts( $scan ) );
					break;
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			wp_send_json_error( array( 'message' => __( 'Unknown request.', 'wp-easycart' ) ) );
		}

		/**
		 * An editor's page after a fix: its line drawn again, its name ( the editor's address field follows it ) and address.
		 *
		 * @param int $post_id The editor's store page.
		 * @return array address ( HTML ), slug, url, needs.
		 */
		private static function address_answer( $post_id ) {
			clean_post_cache( (int) $post_id );
			$post = get_post( (int) $post_id );
			return array(
				'address' => $post ? self::page_address_html( (int) $post_id, false ) : '',
				'slug'    => $post ? rawurldecode( (string) $post->post_name ) : '',
				'url'     => $post ? (string) get_permalink( $post ) : '',
				'needs'   => wp_easycart_store_links::needs_now(),
			);
		}
	}

	wp_easycart_admin_store_links::init();

endif;

if ( ! function_exists( 'ecv2_store_links_guard' ) ) {
	/**
	 * Store links' AJAX: the nonce, then Diagnostics' capability ( a fix checks its own, wp_easycart_store_links::can_fix() ).
	 */
	function ecv2_store_links_guard() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), wp_easycart_admin_store_links::NONCE ) ) {
			wp_send_json_error( array( 'message' => __( 'This page has expired. Reload it and try again.', 'wp-easycart' ) ), 403 );
		}
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$ok = wp_easycart_admin_store_links::can_view() || ( in_array( $do, array( 'trace', 'live', 'fix', 'address' ), true ) && wp_easycart_admin_store_links::can_use_editor() ); /* an editor's Page address line ( a fix checks its own capability ) */
		if ( ! $ok ) {
			wp_send_json_error( array( 'message' => __( 'You don’t have permission to do that.', 'wp-easycart' ) ), 403 );
		}
	}
}
