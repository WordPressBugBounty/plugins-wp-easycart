<?php
/**
 * WP EasyCart: product photos where merchants edit ( 6.0.8, the product photos plan's PR 4 ).
 *
 * The product editor, the product builder, Quick edit and the products list ask wp_easycart_product_photo_check about a photo the
 * moment it's chosen: each tile gets its size and a mark, a note says what the photo means for this store with its fixes ( Fit to the
 * cards' shape, the full photo of a small copy, Choose another photo, Keep it ), and Photo details lists where it shows and how well,
 * with its alt text. The products list's thumbnail opens the product's photos: the Photos panel on the Free plan ( its photo slots ),
 * WP EasyCart PRO's Manage Images window with a license.
 *
 * Assets: admin/js/product-photo-check-v2.js ( window.wpecPhotoCheck ) and admin/css/product-photo-check-v2.css.
 *
 * @package WP EasyCart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'ecv2_product_photo_check_guard' ) ) {
	/**
	 * Nonce and capability for the photo check's AJAX. Plain function so the nonce sniff credits it.
	 *
	 * @since 6.0.8
	 * @return bool
	 */
	function ecv2_product_photo_check_guard() {
		return wp_easycart_admin_product_photo_check::can_use() && false !== check_ajax_referer( wp_easycart_admin_product_photo_check::NONCE, 'nonce', false );
	}
}

if ( ! class_exists( 'wp_easycart_admin_product_photo_check' ) ) :

	/**
	 * The photo check's admin side.
	 *
	 * @since 6.0.8
	 */
	final class wp_easycart_admin_product_photo_check {

		/** The AJAX nonce. */
		const NONCE = 'wp-easycart-ecv2-product-photo-check';

		/** Register hooks. */
		public static function init() {
			add_action( 'wp_ajax_ecv2_product_photo_check', array( __CLASS__, 'ajax' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
			add_action( 'wp_easycart_admin_ecv2_render_modals', array( __CLASS__, 'print_panel' ) );
		}

		/** Who may check photos ( the people who edit products ). */
		public static function can_use() {
			return current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) || current_user_can( 'wpec_manager' );
		}

		/** Who may make fitted copies ( they add to the media library ). */
		public static function can_upload() {
			return self::can_use() && current_user_can( 'upload_files' );
		}

		/**
		 * The products screen being shown: list | edit | add ( the builder ) | ''.
		 *
		 * @return string
		 */
		public static function screen() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which screen this is, read only.
			$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			$sub    = isset( $_GET['subpage'] ) ? sanitize_key( wp_unslash( $_GET['subpage'] ) ) : 'products';
			$action = isset( $_GET['ec_admin_form_action'] ) ? sanitize_key( wp_unslash( $_GET['ec_admin_form_action'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			if ( 'wp-easycart-products' !== $page || 'products' !== $sub ) {
				return '';
			}
			if ( 'edit' === $action ) {
				return 'edit';
			}
			if ( 'add-new' === $action ) {
				return 'add';
			}
			return '' === $action ? 'list' : '';
		}

		/** The script and styles on the products list, the editor and the builder. */
		public static function enqueue() {
			$screen = self::screen();
			if ( '' === $screen || ! self::can_use() || ! class_exists( 'wp_easycart_product_photo_check' ) ) {
				return;
			}
			wp_enqueue_media();
			wp_enqueue_style( 'wp-easycart-product-photo-check-v2', plugins_url( 'wp-easycart/admin/css/product-photo-check-v2.css', EC_PLUGIN_DIRECTORY ), array(), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp-easycart-product-photo-measure-v2', plugins_url( 'wp-easycart/admin/js/product-photo-measure-v2.js', EC_PLUGIN_DIRECTORY ), array(), EC_CURRENT_VERSION, true );
			wp_enqueue_script( 'wp-easycart-product-photo-check-v2', plugins_url( 'wp-easycart/admin/js/product-photo-check-v2.js', EC_PLUGIN_DIRECTORY ), array( 'jquery', 'wp-easycart-product-photo-measure-v2' ), EC_CURRENT_VERSION, true );
			wp_localize_script( 'wp-easycart-product-photo-check-v2', 'wpecPhotoCheck', self::config( $screen ) );
		}

		/**
		 * What the script needs. wp_localize_script() hands values over as text: the script reads '1' / '0'.
		 *
		 * @param string $screen list | edit | add.
		 * @return array
		 */
		public static function config( $screen ) {
			$ai = class_exists( 'wp_easycart_admin_ai' ) ? wp_easycart_admin_ai::state() : array( 'ready' => false );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which product is open, read only.
			$product = 'edit' === $screen && isset( $_GET['product_id'] ) ? absint( wp_unslash( $_GET['product_id'] ) ) : 0;
			return array(
				/* the product editor measures how wide the store shows photos when that isn't known yet ( wp_easycart_product_photo_sizes ) */
				'measure'   => 'edit' === $screen && class_exists( 'wp_easycart_product_photo_sizes' ) ? wp_easycart_product_photo_sizes::config( $product ) : array( 'stale' => '0' ),
				'ajax'      => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( self::NONCE ),
				'screen'    => $screen,
				'canUpload' => self::can_upload() ? '1' : '0',
				'ai'        => ! empty( $ai['ready'] ) ? '1' : '0',
				'freeSlots' => (string) (int) apply_filters( 'wp_easycart_admin_free_image_slot_limit', 2 ),
				'tab'       => class_exists( 'wp_easycart_admin_product_photos' ) ? wp_easycart_admin_product_photos::url() : '',
				'text'      => array(
					'checking'      => __( 'Checking the photo…', 'wp-easycart' ),
					'choose'        => __( 'Choose another photo', 'wp-easycart' ),
					'keep'          => __( 'Keep it', 'wp-easycart' ),
					'fitting'       => __( 'Making a fitted copy… this can take a few seconds.', 'wp-easycart' ),
					'drawing'       => __( 'Drawing the ways to fit it…', 'wp-easycart' ),
					'fitted'        => __( 'Done: the new photo is in its place. Save to keep it; the photo it replaced stays in your media library.', 'wp-easycart' ),
					'fitted_saved'  => __( 'Done: the new photo is in its place and saved. The photo it replaced stays in your media library.', 'wp-easycart' ),
					'got_it'        => __( 'Got it', 'wp-easycart' ),
					'details'       => __( 'Photo details', 'wp-easycart' ),
					'details_short' => __( 'Details', 'wp-easycart' ),
					'where'         => __( 'Where this photo shows', 'wp-easycart' ),
					'alt'           => __( 'Alt text', 'wp-easycart' ),
					'alt_hint'      => __( 'What the photo shows, for screen readers and search engines.', 'wp-easycart' ),
					'alt_name'      => __( 'From the product name', 'wp-easycart' ),
					'alt_ai'        => __( 'Write with AI', 'wp-easycart' ),
					'alt_save'      => __( 'Save alt text', 'wp-easycart' ),
					'alt_saved'     => __( 'Alt text saved.', 'wp-easycart' ),
					'writing'       => __( 'Writing…', 'wp-easycart' ),
					'all_good'      => __( 'This photo fits your store.', 'wp-easycart' ),
					'failed'        => __( 'That didn’t work. Reload the page and try again.', 'wp-easycart' ),
					'photos'        => __( 'Photos', 'wp-easycart' ),
					'main'          => __( 'Main', 'wp-easycart' ),
					/* translators: %d: a photo's place among the product's photos */
					'photo_n'       => __( 'Photo %d', 'wp-easycart' ),
					/* translators: 1: product name, 2: number */
					'alt_photo_n'   => __( '%1$s, photo %2$d', 'wp-easycart' ),
					'make_main'     => __( 'Make it the main photo', 'wp-easycart' ),
					'replace'       => __( 'Replace', 'wp-easycart' ),
					'add'           => __( 'Add a photo', 'wp-easycart' ),
					'remove'        => __( 'Remove', 'wp-easycart' ),
					'save'          => __( 'Save photos', 'wp-easycart' ),
					'saving'        => __( 'Saving…', 'wp-easycart' ),
					'saved'         => __( 'Photos saved.', 'wp-easycart' ),
					'open'          => __( 'Open in the editor', 'wp-easycart' ),
					'close'         => __( 'Close', 'wp-easycart' ),
					'select'        => __( 'Choose a photo', 'wp-easycart' ),
					'use'           => __( 'Use this photo', 'wp-easycart' ),
					'unsaved'       => __( 'Your changes to these photos aren’t saved. Close anyway?', 'wp-easycart' ),
					'recommend'     => __( 'Recommended', 'wp-easycart' ),
					'all_photos'    => __( 'All photos in Diagnostics', 'wp-easycart' ),
					/* 6.0.8, Matt's review: every photo's mark opens its note, the line above it, what a fix improved */
					'main_photo'    => __( 'Main photo', 'wp-easycart' ),
					/* translators: 1: a choice, such as Blue, 2: the photo's place in its image set */
					'set_photo'     => __( '%1$s · photo %2$s', 'wp-easycart' ),
					'photo'         => __( 'Photo', 'wp-easycart' ),
					/* translators: 1: which photo, such as Main photo, 2: its size, such as 1920×1280, 3: what the check found */
					'mark_label'    => __( '%1$s, %2$s: %3$s', 'wp-easycart' ),
					'fits'          => __( 'Fits your store', 'wp-easycart' ),
					/* translators: 1: photos that could be better, 2: photos */
					'sum_some'      => __( '%1$s of %2$s photos could be better', 'wp-easycart' ),
					'sum_one'       => __( 'This photo could be better', 'wp-easycart' ),
					/* translators: 1: photos that could still be better, 2: photos */
					'sum_still'     => __( '%1$s of %2$s could still be better', 'wp-easycart' ),
					'sum_one_still' => __( 'It could still be better', 'wp-easycart' ),
					/* translators: %s: photos */
					'sum_all'       => __( 'All %s photos fit your store', 'wp-easycart' ),
					'sum_all_one'   => __( 'This photo fits your store', 'wp-easycart' ),
					/* translators: %s: photos fixed on this page */
					'sum_fixed'     => __( '%s fixed', 'wp-easycart' ),
					'sum_pick'      => __( 'Photos that could be better', 'wp-easycart' ),
					'next'          => __( 'Next', 'wp-easycart' ),
					'next_look'     => __( 'Take a look', 'wp-easycart' ),
					'still'         => __( 'Still', 'wp-easycart' ),
					/* translators: %s: a website, such as example.com */
					'on_host'       => __( 'On %s', 'wp-easycart' ),
					'old_folder'    => __( 'Old WP EasyCart folder', 'wp-easycart' ),
					'done'          => array(
						'frame'    => __( 'Fitted to your cards', 'wp-easycart' ),
						'bigger'   => __( 'The full photo is in place', 'wp-easycart' ),
						'move_in'  => __( 'Moved into your media library', 'wp-easycart' ),
						'web_copy' => __( 'A lighter copy is in place', 'wp-easycart' ),
						'rebuild'  => __( 'Smaller copies made', 'wp-easycart' ),
						'gallery'  => __( 'Same shape as your main photo', 'wp-easycart' ),
					),
					'done_any'      => __( 'Fixed', 'wp-easycart' ),
					'saved_now'     => __( 'Saved', 'wp-easycart' ),
					'save_keep'     => __( 'Save to keep it', 'wp-easycart' ),
					'doing'         => array(
						'move_in'  => __( 'Copying it into your media library… a photo from another site takes a few seconds.', 'wp-easycart' ),
						'web_copy' => __( 'Making a lighter copy… this can take a few seconds.', 'wp-easycart' ),
						'rebuild'  => __( 'Making the smaller copies…', 'wp-easycart' ),
					),
					/* translators: %s: size, such as 1,600 × 1,600 */
					'gain_full'     => __( 'The full photo, %s, so it looks sharp on your product page and in zoom.', 'wp-easycart' ),
				),
				'icons'     => self::icons(),
			);
		}

		/**
		 * The icons the script draws ( static markup from WP EasyCart's icon set ).
		 *
		 * @return array name => SVG.
		 */
		private static function icons() {
			$out = array();
			if ( ! class_exists( 'wp_easycart_admin_store_links' ) ) {
				return $out;
			}
			foreach ( array( 'check', 'check-circle', 'x', 'bang', 'image', 'grid', 'search', 'target', 'download', 'external', 'eye', 'palette', 'layers', 'type', 'zap', 'arrow' ) as $name ) {
				$out[ $name ] = wp_easycart_admin_store_links::icon( $name, 'ecpc-i' );
			}
			return $out;
		}

		/** AJAX: do = check | fits | fit | alt | alt_ai | panel | panel_save | measure. */
		public static function ajax() {
			if ( ! ecv2_product_photo_check_guard() ) {
				wp_send_json_error( array( 'message' => __( 'That page has expired. Reload it and try again.', 'wp-easycart' ) ), 403 );
			}
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by ecv2_product_photo_check_guard().
			$do      = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			$id      = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
			$value   = isset( $_POST['value'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['value'] ) ) ) : '';
			$slot    = isset( $_POST['slot'] ) ? max( 1, min( 5, absint( $_POST['slot'] ) ) ) : 1;
			$main    = ! isset( $_POST['main'] ) || '1' === sanitize_key( wp_unslash( $_POST['main'] ) );
			$product = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
			/* a gallery photo: the shape of the photo leading its gallery ( height / width ) */
			$gallery = $main || ! isset( $_POST['gallery'] ) ? 0 : wp_easycart_product_photo_check::clean_ratio( sanitize_text_field( wp_unslash( $_POST['gallery'] ) ) );
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			switch ( $do ) {
				case 'check':
					$source = $id ? $id : $value;
					if ( ! $id && '' !== $value && class_exists( 'wp_easycart_product_photos' ) && preg_match( '#^(https?:)?//#i', $value ) ) {
						$found  = wp_easycart_product_photos::attachment_id( $value );
						$source = $found && ! preg_match( '/-\d+x\d+\.[a-z0-9]+(?:[?#].*)?$/i', $value ) ? (int) $found : $value;
					}
					self::answer(
						wp_easycart_product_photo_check::check(
							$source,
							array(
								'slot'    => $slot,
								'main'    => $main,
								'gallery' => $gallery,
							)
						)
					);
					break;
				case 'fits':
					if ( ! $id ) {
						wp_send_json_error( array( 'message' => __( 'That fix does not apply to this photo.', 'wp-easycart' ) ) );
					}
					wp_send_json_success( array( 'options' => wp_easycart_product_photo_check::previews( $id, self::fit_ratio( $id, $main, $gallery ) ) ) );
					break;
				case 'fit':
					if ( ! self::can_upload() ) {
						wp_send_json_error( array( 'message' => __( 'You don\'t have permission to add photos to the media library.', 'wp-easycart' ) ), 403 );
					}
					// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by ecv2_product_photo_check_guard().
					$fit    = isset( $_POST['fit'] ) ? sanitize_key( wp_unslash( $_POST['fit'] ) ) : '';
					$before = wp_easycart_product_photo_check::check(
						$id,
						array(
							'main'    => $main,
							'gallery' => $gallery,
						)
					);
					$new    = wp_easycart_product_photo_check::fit( $id, $fit, self::fit_ratio( $before, $main, $gallery ) );
					if ( is_wp_error( $new ) ) {
						wp_send_json_error( array( 'message' => $new->get_error_message() ) );
					}
					self::answer_fixed( $before, (int) $new, $main, $gallery );
					break;
				case 'move_in':
				case 'web_copy':
				case 'rebuild':
					self::fix( $do, $id, $value, $slot, $main, $product, $gallery );
					break;
				case 'alt':
					self::save_alt( $id );
					break;
				case 'alt_ai':
					self::write_alt( $id, $product );
					break;
				case 'panel':
					wp_send_json_success( self::panel( $product ) );
					break;
				case 'panel_save':
					self::panel_save( $product );
					break;
				case 'measure':
					if ( class_exists( 'wp_easycart_product_photo_sizes' ) ) {
						// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by ecv2_product_photo_check_guard().
						$saved = wp_easycart_product_photo_sizes::save( wp_easycart_product_photo_sizes::posted( wp_unslash( $_POST ) ) );
						wp_send_json_success( array( 'changed' => $saved['changed'] ) );
					}
					break;
			}
			wp_send_json_error( array( 'message' => __( 'Reload the page and try again.', 'wp-easycart' ) ) );
		}

		/**
		 * Answer a check, or its error.
		 *
		 * @param array|WP_Error $check The check.
		 */
		private static function answer( $check ) {
			if ( is_wp_error( $check ) ) {
				wp_send_json_error( array( 'message' => $check->get_error_message() ) );
			}
			wp_send_json_success( $check );
		}

		/**
		 * The shape a fit makes: a gallery photo's main photo's when its shape is what it fixes, else the cards' ( 0 ).
		 *
		 * @param int|array|WP_Error $photo   The photo, or its check.
		 * @param bool               $main    It leads the product's photos.
		 * @param float              $gallery A gallery photo: the shape of the photo leading its gallery.
		 * @return float
		 */
		private static function fit_ratio( $photo, $main, $gallery ) {
			if ( $main || $gallery <= 0 ) {
				return 0;
			}
			if ( ! is_array( $photo ) ) {
				$photo = wp_easycart_product_photo_check::check(
					(int) $photo,
					array(
						'main'    => false,
						'gallery' => $gallery,
					)
				);
			}
			return is_array( $photo ) && isset( $photo['problems']['gallery_shape'] ) ? (float) $gallery : 0;
		}

		/**
		 * Answer the photo a fix made ( or the same photo checked again ), with what the fix improved ( gains ).
		 *
		 * @param array|WP_Error $before  The photo's check before the fix.
		 * @param int            $new     The photo now.
		 * @param bool           $main    It leads the product's photos.
		 * @param float          $gallery A gallery photo: the shape of the photo leading its gallery.
		 */
		private static function answer_fixed( $before, $new, $main, $gallery = 0 ) {
			if ( class_exists( 'wp_easycart_product_photo_scan' ) ) {
				wp_easycart_product_photo_scan::forget(); /* the photo is measured again ( its copies, its file ) */
			}
			if ( class_exists( 'wp_easycart_product_photos' ) ) {
				wp_easycart_product_photos::forget();
			}
			$after = wp_easycart_product_photo_check::check(
				(int) $new,
				array(
					'main'    => $main,
					'gallery' => $gallery,
				)
			);
			if ( is_wp_error( $after ) ) {
				wp_send_json_error( array( 'message' => $after->get_error_message() ) );
			}
			$after['gains'] = is_wp_error( $before ) ? array() : wp_easycart_product_photo_check::gains( $before, $after );
			wp_send_json_success( $after );
		}

		/**
		 * A fix before the product is saved: a photo on another site or in an old folder copied into the media library ( move_in ), a
		 * lighter copy of a very large one ( web_copy ), the smaller copies WordPress never made ( rebuild ). Nothing on the product
		 * changes here: the screen puts the new photo in place.
		 *
		 * @param string $fix        move_in | web_copy | rebuild.
		 * @param int    $id         The photo ( a media library one ).
		 * @param string $value      The photo's address or file name ( move_in ).
		 * @param int    $slot       Its photo slot ( a file name's folder ).
		 * @param bool   $main       It leads the product's photos.
		 * @param int    $product_id The product ( 0 in the builder ).
		 * @param float  $gallery    A gallery photo: the shape of the photo leading its gallery.
		 */
		private static function fix( $fix, $id, $value, $slot, $main, $product_id, $gallery = 0 ) {
			if ( ! self::can_upload() || ! class_exists( 'wp_easycart_product_photo_fixes' ) ) {
				wp_send_json_error( array( 'message' => __( 'You don\'t have permission to add photos to the media library.', 'wp-easycart' ) ), 403 );
			}
			$before = wp_easycart_product_photo_check::check(
				$id ? $id : $value,
				array(
					'slot'    => $slot,
					'main'    => $main,
					'gallery' => $gallery,
				)
			);
			if ( is_wp_error( $before ) ) {
				wp_send_json_error( array( 'message' => $before->get_error_message() ) );
			}
			if ( ! in_array( $fix, wp_list_pluck( $before['fixes'], 'fix' ), true ) ) {
				wp_send_json_error( array( 'message' => __( 'That fix does not apply to this photo.', 'wp-easycart' ) ) );
			}
			if ( 'move_in' === $fix ) {
				global $wpdb;
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by ecv2_product_photo_check_guard().
				$title = $product_id ? (string) $wpdb->get_var( $wpdb->prepare( 'SELECT title FROM ec_product WHERE product_id = %d', $product_id ) ) : ( isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '' );
				$row   = (object) array(
					'source' => $before['source'],
					'url'    => $before['url'],
					'value'  => $value,
					'field'  => 'image' . $slot,
				);
				$new   = wp_easycart_product_photo_fixes::copy_in( $row, trim( wp_strip_all_tags( $title ) ), $product_id );
			} elseif ( 'web_copy' === $fix ) {
				$new = wp_easycart_product_photo_fixes::lighter_copy( (int) $before['id'] );
			} else {
				$new = wp_easycart_product_photo_fixes::make_copies( (int) $before['id'] );
				$new = is_wp_error( $new ) ? $new : (int) $before['id'];
			}
			if ( is_wp_error( $new ) ) {
				wp_send_json_error( array( 'message' => $new->get_error_message() ) );
			}
			self::answer_fixed( $before, (int) $new, $main, $gallery );
		}

		/**
		 * Save a photo's alt text ( the media library's own field ), listed in Recent changes with Undo.
		 *
		 * @param int $id The photo.
		 */
		private static function save_alt( $id ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by ecv2_product_photo_check_guard().
			$alt = isset( $_POST['alt'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['alt'] ) ) ) : '';
			if ( ! $id || ! wp_attachment_is_image( $id ) || ! current_user_can( 'edit_post', $id ) ) {
				wp_send_json_error( array( 'message' => __( 'You can\'t change that photo.', 'wp-easycart' ) ), 403 );
			}
			$alt = substr( $alt, 0, 250 );
			$old = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
			if ( $old !== $alt ) {
				update_post_meta( $id, '_wp_attachment_image_alt', $alt );
				if ( ! class_exists( 'wp_easycart_settings_history' ) && function_exists( 'wp_easycart_settings_history_load' ) ) {
					wp_easycart_settings_history_load();
				}
				if ( class_exists( 'wp_easycart_settings_history' ) && class_exists( 'wp_easycart_product_photo_fixes' ) ) {
					wp_easycart_settings_history::note(
						array(
							'kind'     => wp_easycart_product_photo_fixes::KIND,
							'page'     => 'product-photos',
							'key'      => 'photo:alt:' . $id,
							'label'    => __( 'Product photo alt text', 'wp-easycart' ),
							'old'      => array( 'alt' => $old ),
							'new'      => array( 'alt' => $alt ),
							'old_text' => '' !== $old ? $old : __( 'None', 'wp-easycart' ),
							'new_text' => '' !== $alt ? $alt : __( 'None', 'wp-easycart' ),
						)
					);
					wp_easycart_settings_history::commit( 'product-photos' );
				}
				if ( class_exists( 'wp_easycart_product_photo_scan' ) ) {
					wp_easycart_product_photo_scan::forget();
				}
			}
			wp_send_json_success(
				array(
					'alt'     => $alt,
					'message' => __( 'Alt text saved.', 'wp-easycart' ),
				)
			);
		}

		/**
		 * Alt text written by the site's AI from the product's facts ( Write with AI, one photo ).
		 *
		 * @param int $id         The photo.
		 * @param int $product_id The product it's on ( 0: from the builder's name ).
		 */
		private static function write_alt( $id, $product_id ) {
			if ( ! class_exists( 'wp_easycart_admin_ai' ) ) {
				wp_send_json_error( array( 'message' => __( 'No AI service is set up on this site yet.', 'wp-easycart' ) ) );
			}
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by ecv2_product_photo_check_guard().
			$title  = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
			$number = isset( $_POST['number'] ) ? max( 1, absint( $_POST['number'] ) ) : 1;
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$facts = $product_id ? wp_easycart_admin_ai::product_facts( $product_id, array( 'title' => $title ) ) : null;
			if ( ! $facts ) {
				$facts = array(
					'name'       => '' !== $title ? $title : (string) get_the_title( $id ),
					'kind'       => '',
					'how'        => array(),
					'brand'      => '',
					'categories' => array(),
					'options'    => array(),
					'modifiers'  => array(),
					'size'       => '',
					'weight'     => '',
					'texts'      => array(),
				);
			}
			$prompt  = wp_easycart_admin_ai::product_prompt( 'photo_alt', $facts );
			$prompt .= "\n" . ( $number > 1 ? 'This is photo ' . $number . ' of the product, not its main photo.' : 'This is the product\'s main photo.' );
			$caption = $id ? (string) wp_get_attachment_caption( $id ) : '';
			if ( '' !== $caption ) {
				$prompt .= "\nThe photo's caption: " . wp_strip_all_tags( $caption );
			}
			$text = wp_easycart_admin_ai::generate( $prompt, 'photo_alt', $facts );
			if ( is_wp_error( $text ) ) {
				wp_send_json_error( array( 'message' => $text->get_error_message() ) );
			}
			wp_send_json_success( array( 'alt' => $text ) );
		}

		/**
		 * The Photos panel's data for a product ( the Free plan: its photo slots ).
		 *
		 * @param int $product_id Product.
		 * @return array
		 */
		public static function panel( $product_id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, title, model_number, image1, image2, image3, image4, image5, product_images, use_optionitem_images, square_id FROM ec_product WHERE product_id = %d', $product_id ) );
			if ( ! $row ) {
				wp_send_json_error( array( 'message' => __( 'Product not found.', 'wp-easycart' ) ) );
			}
			$limit  = (int) apply_filters( 'wp_easycart_admin_free_image_slot_limit', 2 );
			$locked = class_exists( 'wp_easycart_product_lock' ) && wp_easycart_product_lock::is_locked( $row, 'images' );
			$slots  = array();
			$frame  = 0;
			for ( $i = 1; $i <= $limit; $i++ ) {
				$value = trim( (string) $row->{ 'image' . $i } );
				/* the other slots are checked against the main photo's shape, the product page's frame ( once it fits the cards ) */
				$check = '' !== $value ? wp_easycart_product_photo_check::check(
					$value,
					array(
						'slot'    => $i,
						'main'    => 1 === $i,
						'gallery' => 1 === $i ? 0 : $frame,
					)
				) : null;
				if ( 1 === $i && is_array( $check ) && empty( $check['problems']['odd_shape'] ) && ! empty( $check['ratio'] ) ) {
					$frame = (float) $check['ratio'];
				}
				$slots[] = array(
					'slot'  => $i,
					'value' => $value,
					'check' => is_wp_error( $check ) ? null : $check,
				);
			}
			$gallery = '' !== trim( (string) $row->product_images ) || ! empty( $row->use_optionitem_images );
			return array(
				'product_id' => (int) $row->product_id,
				'title'      => html_entity_decode( wp_strip_all_tags( wp_unslash( (string) $row->title ) ), ENT_QUOTES, 'UTF-8' ),
				'sku'        => (string) $row->model_number,
				'slots'      => $slots,
				'limit'      => $limit,
				'locked'     => $locked ? ( class_exists( 'wp_easycart_product_lock' ) ? wp_easycart_product_lock::message( $row ) : __( 'Another service manages this product\'s photos.', 'wp-easycart' ) ) : '',
				'gallery'    => $gallery ? __( 'This product\'s photos are a gallery made with WP EasyCart PRO. Open it in the editor to change them.', 'wp-easycart' ) : '',
				'edit_url'   => admin_url( 'admin.php?page=wp-easycart-products&subpage=products&ec_admin_form_action=edit&product_id=' . (int) $row->product_id . '&section=media' ),
			);
		}

		/**
		 * Save the Photos panel's slots ( image1 … ), as the editor's Media section saves them.
		 *
		 * @param int $product_id Product.
		 */
		private static function panel_save( $product_id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', $product_id ) );
			if ( ! $row ) {
				wp_send_json_error( array( 'message' => __( 'Product not found.', 'wp-easycart' ) ) );
			}
			if ( class_exists( 'wp_easycart_product_lock' ) && wp_easycart_product_lock::is_locked( $row, 'images' ) ) {
				wp_send_json_error( array( 'message' => wp_easycart_product_lock::message( $row ) ) );
			}
			if ( '' !== trim( (string) $row->product_images ) || ! empty( $row->use_optionitem_images ) ) {
				wp_send_json_error( array( 'message' => __( 'This product\'s photos are a gallery made with WP EasyCart PRO. Open it in the editor to change them.', 'wp-easycart' ) ) );
			}
			$limit = (int) apply_filters( 'wp_easycart_admin_free_image_slot_limit', 2 );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by ecv2_product_photo_check_guard(); each value is cleaned below.
			$posted = isset( $_POST['slots'] ) ? (array) wp_unslash( $_POST['slots'] ) : array();
			$extra  = array();
			for ( $i = 1; $i <= $limit; $i++ ) {
				$value = isset( $posted[ $i - 1 ] ) ? trim( (string) $posted[ $i - 1 ] ) : '';
				if ( '' !== $value && ! preg_match( '#^(https?:)?//#i', $value ) && $value !== (string) $row->{ 'image' . $i } ) {
					wp_send_json_error( array( 'message' => __( 'Choose photos from your media library.', 'wp-easycart' ) ) );
				}
				$extra[ 'image' . $i ] = '' === $value ? '' : ( preg_match( '#^(https?:)?//#i', $value ) ? esc_url_raw( $value ) : $value );
			}
			/* the main photo leads: an empty first slot takes the second */
			if ( '' === $extra['image1'] && isset( $extra['image2'] ) && '' !== $extra['image2'] ) {
				$extra['image1'] = $extra['image2'];
				$extra['image2'] = '';
			}
			$done = wp_easycart_product_writer::save(
				array(
					'product_id' => (int) $product_id,
					'extra'      => $extra,
				)
			);
			if ( is_wp_error( $done ) ) {
				wp_send_json_error( array( 'message' => $done->get_error_message() ) );
			}
			if ( class_exists( 'wp_easycart_product_photo_scan' ) ) {
				wp_easycart_product_photo_scan::scan_product( (int) $product_id, true );
			}
			$thumb = '' !== $extra['image1'] && class_exists( 'wp_easycart_product_photos' ) ? wp_easycart_product_photos::src( $extra['image1'], 'cart' ) : $extra['image1'];
			wp_send_json_success(
				array(
					'message' => __( 'Photos saved.', 'wp-easycart' ),
					'thumb'   => (string) $thumb,
					'needs'   => self::needs( (int) $product_id ),
					'panel'   => self::panel( (int) $product_id ),
				)
			);
		}

		/**
		 * Whether a product's photos need the store owner ( the list's dot ), from the registry.
		 *
		 * @param int $product_id Product.
		 * @return bool
		 */
		public static function needs( $product_id ) {
			global $wpdb;
			if ( ! class_exists( 'wp_easycart_product_photo_scan' ) || ! wp_easycart_product_photo_scan::ready() ) {
				return false;
			}
			return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . wp_easycart_product_photo_scan::TABLE . ' WHERE product_id = %d AND needs = 1 LIMIT 1', $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant.
		}

		/**
		 * The products on a list page whose photos need the store owner, in one query ( the thumbnails' dots ).
		 *
		 * @param int[] $product_ids Products.
		 * @return array product_id => problem codes.
		 */
		public static function needing( $product_ids ) {
			global $wpdb;
			$ids = array_filter( array_map( 'intval', (array) $product_ids ) );
			if ( ! $ids || ! class_exists( 'wp_easycart_product_photo_scan' ) || ! wp_easycart_product_photo_scan::ready() || ! wp_easycart_product_photo_scan::state()['done'] ) {
				return array();
			}
			$rows = $wpdb->get_results( 'SELECT product_id, problems FROM ' . wp_easycart_product_photo_scan::TABLE . ' WHERE needs = 1 AND product_id IN ( ' . implode( ',', $ids ) . ' )' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant, the ids are integers.
			$out  = array();
			foreach ( (array) $rows as $one ) {
				$codes                         = array_intersect( array_filter( explode( ',', (string) $one->problems ) ), wp_easycart_product_photo_scan::CHECKS_NEEDS );
				$out[ (int) $one->product_id ] = array_values( array_unique( array_merge( isset( $out[ (int) $one->product_id ] ) ? $out[ (int) $one->product_id ] : array(), $codes ) ) );
			}
			return $out;
		}

		/**
		 * The thumbnail's dot and the words a hover reads ( the products list ).
		 *
		 * @param array $codes Problem codes.
		 * @return string HTML.
		 */
		public static function dot( $codes ) {
			if ( ! $codes ) {
				return '';
			}
			$words = array_map( array( 'wp_easycart_product_photo_check', 'problem_words' ), (array) $codes );
			/* translators: %s: problems, such as Small for your product page, Not your cards' shape */
			$text = sprintf( __( 'Photos: %s', 'wp-easycart' ), implode( ', ', $words ) );
			return '<span class="ecpc-dot" title="' . esc_attr( $text ) . '"><span class="screen-reader-text">' . esc_html( $text ) . '</span></span>';
		}

		/** The Photos panel ( a dialog the products list opens ), printed once on the list. */
		public static function print_panel() {
			if ( 'list' !== self::screen() || ! self::can_use() ) {
				return;
			}
			echo '<dialog class="ecpc-panel" id="ecpc_panel" aria-labelledby="ecpc_panel_title" data-ecv2-layer>';
			echo '<div class="ecpc-panel-box">';
			echo '<div class="ecpc-panel-head"><h3 id="ecpc_panel_title">' . esc_html__( 'Photos', 'wp-easycart' ) . '</h3><span class="ecpc-panel-sub" id="ecpc_panel_sub"></span>';
			echo '<button type="button" class="ecpc-x" data-ecpc-close aria-label="' . esc_attr__( 'Close', 'wp-easycart' ) . '">&times;</button></div>';
			echo '<div class="ecpc-panel-body" id="ecpc_panel_body" aria-live="polite"></div>';
			echo '<div class="ecpc-panel-foot"><a class="ecv2-btn ecv2-btn-sm" id="ecpc_panel_edit" href="#">' . esc_html__( 'Open in the editor', 'wp-easycart' ) . '</a>';
			echo '<span class="ecpc-panel-spacer"></span>';
			echo '<button type="button" class="ecv2-btn ecv2-btn-sm" data-ecpc-close>' . esc_html__( 'Close', 'wp-easycart' ) . '</button>';
			echo '<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" id="ecpc_panel_save" disabled>' . esc_html__( 'Save photos', 'wp-easycart' ) . '</button></div>';
			echo '</div></dialog>';
		}
	}

	wp_easycart_admin_product_photo_check::init();

endif;
