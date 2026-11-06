<?php
/**
 * AI assistant abilities: photos ( 6.0.7, the AI store makeover's Batch 4: https://claude.ai/artifact/NyZiEAqhEEpsZVQ3UkhztK ).
 *
 * The Fernhollow run found photos with no smaller copies ( a store card loaded a 4.4 MB original, case study L18 ) and no way to crop a
 * photo: square photos only worked because Pexels crops by address ( L27 ). rebuild-media-sizes makes the copies WordPress makes on upload
 * and says why when the server's image editor can't; preview-media-crop and update-media-crop crop a photo to a shape around a focus point
 * as a new photo ( the original stays, D6 ) and put it on the products that showed the old one, with Undo.
 *
 * @package WP EasyCart
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_abilities_media' ) ) :

	/**
	 * Photo abilities.
	 */
	class wp_easycart_abilities_media {

		/** Photos rebuilt in one call. */
		const MAX_REBUILD = 20;

		/** Shapes: width and height of the ratio. */
		const SHAPES = array(
			'square'    => array( 1, 1 ),
			'portrait'  => array( 4, 5 ),
			'landscape' => array( 3, 2 ),
			'wide'      => array( 16, 9 ),
			'original'  => array( 0, 0 ),
		);

		/**
		 * Hook Undo for crops ( Recent changes, undo-change ).
		 */
		public static function init() {
			add_filter( 'wp_easycart_settings_history_undo_media_crop', array( __CLASS__, 'undo_crop' ), 10, 2 );
		}

		/**
		 * The definitions ( see wp_easycart_abilities::definitions() ).
		 *
		 * @return array
		 */
		public static function definitions() {
			$products = array( 'wpec_products' );
			$focus    = array(
				'type'        => array( 'string', 'object' ),
				'description' => 'What to keep in the picture: top, middle ( default ), bottom, left or right, or { x, y } in percent of the width and height ( 50, 70 keeps a cup low in the frame ).',
			);
			return array(
				'rebuild-media-sizes' => array(
					'label'       => __( 'Rebuild photos\' smaller copies', 'wp-easycart' ),
					'description' => 'Make the smaller copies WordPress makes of a photo on upload ( thumbnail, medium, large ), for photos find-media lists with smaller_copies 0: without them a store card loads the full file. Up to 20 photo ids; answers each photo\'s copies, or why the server could not make them ( its image editor can\'t read the file type, or ran out of memory ).',
					'category'    => 'wp-easycart-catalog',
					'kind'        => 'change',
					'caps'        => $products,
					'idempotent'  => true,
					'input'       => array(
						'ids' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'Photo ids from find-media.',
						),
					),
					'required'    => array( 'ids' ),
					'callback'    => array( __CLASS__, 'rebuild' ),
				),
				'preview-media-crop'  => array(
					'label'       => __( 'Preview a photo crop', 'wp-easycart' ),
					'description' => 'Check a crop before making it: a photo ( id from find-media ) cut to a shape ( square, portrait 4:5, landscape 3:2, wide 16:9, or original to only make it smaller ) around a focus point, at most max pixels on its long side ( default 2000 ). Answers the size before and after, the part kept, the products and option choices that show the photo now, and a plan_id for update-media-crop. Nothing changes until then.',
					'category'    => 'wp-easycart-catalog',
					'kind'        => 'preview',
					'caps'        => $products,
					'input'       => array(
						'id'    => array( 'type' => 'integer' ),
						'shape' => array(
							'type' => 'string',
							'enum' => array_keys( self::SHAPES ),
						),
						'focus' => $focus,
						'max'   => array(
							'type'        => 'integer',
							'description' => 'Longest side in pixels, 400 to 4000 ( default 2000 ).',
						),
					),
					'required'    => array( 'id', 'shape' ),
					'callback'    => array( __CLASS__, 'preview_crop' ),
				),
				'update-media-crop'   => array(
					'label'       => __( 'Crop a photo', 'wp-easycart' ),
					'description' => 'Make the crop a preview-media-crop answer showed, by its plan_id: a new photo in the media library ( the original stays ) that takes the original\'s place on the products and option choices that showed it. Recent changes lists it; undo-change puts the original back on them.',
					'category'    => 'wp-easycart-catalog',
					'kind'        => 'change',
					'ask'         => true,
					'caps'        => $products,
					'input'       => array(
						'plan_id' => array( 'type' => 'string' ),
					),
					'required'    => array( 'plan_id' ),
					'callback'    => array( __CLASS__, 'update_crop' ),
				),
			);
		}

		/* ---- Smaller copies ---- */

		/**
		 * A photo's smaller copies: how many, and why there are none when it is large.
		 *
		 * @param int $id Attachment.
		 * @return array copies, note ( '' when fine ), bytes.
		 */
		public static function sizes_state( $id ) {
			$meta  = wp_get_attachment_metadata( $id );
			$file  = get_attached_file( $id );
			$bytes = ( $file && file_exists( $file ) ) ? (int) filesize( $file ) : 0;
			$count = ( is_array( $meta ) && ! empty( $meta['sizes'] ) ) ? count( $meta['sizes'] ) : 0;
			$width = is_array( $meta ) && isset( $meta['width'] ) ? (int) $meta['width'] : 0;
			$note  = '';
			if ( 0 === $count && ( 0 === $width || $width > 400 || $bytes > 300 * 1024 ) ) {
				/* translators: %s: file size, such as 4.4 MB */
				$note = sprintf( __( 'No smaller copies: store cards and product pages load the whole file ( %s ). rebuild-media-sizes makes them.', 'wp-easycart' ), size_format( $bytes, 1 ) );
			}
			return array(
				'copies' => $count,
				'note'   => $note,
				'bytes'  => $bytes,
			);
		}

		/**
		 * Make a photo's smaller copies again.
		 *
		 * @param int $id Attachment.
		 * @return true|WP_Error
		 */
		public static function rebuild_one( $id ) {
			if ( ! function_exists( 'wp_update_image_subsizes' ) ) {
				require_once ABSPATH . 'wp-admin/includes/image.php';
			}
			$file = get_attached_file( $id );
			if ( ! $file || ! file_exists( $file ) ) {
				return new WP_Error( 'wp_easycart_media_file', __( 'The photo\'s file is missing from the server.', 'wp-easycart' ) );
			}
			$mime = (string) get_post_mime_type( $id );
			if ( ! wp_image_editor_supports( array( 'mime_type' => $mime ) ) ) {
				/* translators: %s: file type, such as image/webp */
				return new WP_Error( 'wp_easycart_media_editor', sprintf( __( 'This server\'s image editor can\'t read %s files, so WordPress can\'t make smaller copies. Ask the host to turn on WebP / AVIF support in GD or Imagick, or add the photo as a JPEG.', 'wp-easycart' ), $mime ) );
			}
			$meta = wp_get_attachment_metadata( $id );
			if ( ! is_array( $meta ) || empty( $meta['width'] ) ) {
				$meta = wp_generate_attachment_metadata( $id, $file );
				if ( is_array( $meta ) ) {
					wp_update_attachment_metadata( $id, $meta );
				}
			} else {
				$meta = wp_update_image_subsizes( $id );
			}
			if ( is_wp_error( $meta ) ) {
				return $meta;
			}
			$state = self::sizes_state( $id );
			if ( 0 === $state['copies'] && '' !== $state['note'] ) {
				return new WP_Error( 'wp_easycart_media_sizes', __( 'WordPress made no smaller copies: the server may lack the memory for a photo this large. Add a smaller version ( 2000 pixels on its long side is plenty ).', 'wp-easycart' ) );
			}
			return true;
		}

		/**
		 * rebuild-media-sizes.
		 *
		 * @param array $in ids.
		 * @return array|WP_Error
		 */
		public static function rebuild( $in ) {
			$ids = array_slice( array_values( array_unique( array_filter( array_map( 'intval', isset( $in['ids'] ) ? (array) $in['ids'] : array() ) ) ) ), 0, self::MAX_REBUILD + 1 );
			if ( ! $ids ) {
				return new WP_Error( 'wp_easycart_media_none', __( 'Give the ids of the photos ( find-media lists them ).', 'wp-easycart' ) );
			}
			if ( count( $ids ) > self::MAX_REBUILD ) {
				/* translators: %d: photos */
				return new WP_Error( 'wp_easycart_media_many', sprintf( __( 'Rebuild at most %d photos at a time.', 'wp-easycart' ), self::MAX_REBUILD ) );
			}
			$done   = array();
			$failed = array();
			foreach ( $ids as $id ) {
				if ( 'attachment' !== get_post_type( $id ) || ! wp_attachment_is_image( $id ) ) {
					$failed[] = array(
						'id'  => $id,
						'why' => __( 'That id is not a photo in the media library.', 'wp-easycart' ),
					);
					continue;
				}
				$result = self::rebuild_one( $id );
				if ( is_wp_error( $result ) ) {
					$failed[] = array(
						'id'  => $id,
						'why' => wp_strip_all_tags( $result->get_error_message() ),
					);
					continue;
				}
				$state  = self::sizes_state( $id );
				$done[] = array(
					'id'             => $id,
					'smaller_copies' => $state['copies'],
				);
			}
			return wp_easycart_abilities::answer(
				/* translators: %d: photos */
				sprintf( _n( '%d photo has its smaller copies.', '%d photos have their smaller copies.', count( $done ), 'wp-easycart' ), count( $done ) ) . ( $failed ? ' ' . __( 'Some could not be rebuilt; see failed.', 'wp-easycart' ) : '' ),
				array(
					'rebuilt' => $done,
					'failed'  => $failed,
				)
			);
		}

		/* ---- Crops ---- */

		/**
		 * A focus point given by an assistant, in percent.
		 *
		 * @param mixed $focus Words or { x, y }.
		 * @return array x, y.
		 */
		private static function focus_of( $focus ) {
			$named = array(
				'top'    => array( 50, 0 ),
				'bottom' => array( 50, 100 ),
				'left'   => array( 0, 50 ),
				'right'  => array( 100, 50 ),
				'middle' => array( 50, 50 ),
				'center' => array( 50, 50 ),
			);
			if ( is_string( $focus ) && isset( $named[ strtolower( trim( $focus ) ) ] ) ) {
				$point = $named[ strtolower( trim( $focus ) ) ];
			} elseif ( is_array( $focus ) && isset( $focus['x'], $focus['y'] ) ) {
				$point = array( (float) $focus['x'], (float) $focus['y'] );
			} else {
				$point = array( 50, 50 );
			}
			return array(
				'x' => max( 0, min( 100, $point[0] ) ),
				'y' => max( 0, min( 100, $point[1] ) ),
			);
		}

		/**
		 * The crop a request asks for.
		 *
		 * @param array $in id, shape, focus, max.
		 * @return array|WP_Error id, file, shape, from, box ( x, y, w, h ), to ( w, h ), uses.
		 */
		private static function crop_plan( $in ) {
			$id = isset( $in['id'] ) ? (int) $in['id'] : 0;
			if ( ! $id || 'attachment' !== get_post_type( $id ) || ! wp_attachment_is_image( $id ) ) {
				return new WP_Error( 'wp_easycart_media_id', __( 'That id is not a photo in the media library ( find-media lists them ).', 'wp-easycart' ) );
			}
			$shape = isset( $in['shape'] ) ? sanitize_key( (string) $in['shape'] ) : '';
			if ( ! isset( self::SHAPES[ $shape ] ) ) {
				return new WP_Error( 'wp_easycart_media_shape', __( 'The shape is square, portrait, landscape, wide or original.', 'wp-easycart' ) );
			}
			$file = function_exists( 'wp_get_original_image_path' ) ? wp_get_original_image_path( $id ) : '';
			$file = ( $file && file_exists( $file ) ) ? $file : get_attached_file( $id );
			if ( ! $file || ! file_exists( $file ) ) {
				return new WP_Error( 'wp_easycart_media_file', __( 'The photo\'s file is missing from the server.', 'wp-easycart' ) );
			}
			$size = function_exists( 'wp_getimagesize' ) ? wp_getimagesize( $file ) : getimagesize( $file );
			if ( ! $size || empty( $size[0] ) || empty( $size[1] ) ) {
				return new WP_Error( 'wp_easycart_media_read', __( 'The photo\'s size could not be read.', 'wp-easycart' ) );
			}
			if ( ! wp_image_editor_supports( array( 'mime_type' => (string) get_post_mime_type( $id ) ) ) ) {
				return new WP_Error( 'wp_easycart_media_editor', __( 'This server\'s image editor can\'t read this file type, so the photo can\'t be cropped here.', 'wp-easycart' ) );
			}
			$w     = (int) $size[0];
			$h     = (int) $size[1];
			$max   = isset( $in['max'] ) ? max( 400, min( 4000, (int) $in['max'] ) ) : 2000;
			$ratio = self::SHAPES[ $shape ];
			if ( $ratio[0] ) {
				$want = $ratio[0] / $ratio[1];
				if ( $w / $h > $want ) {
					$cw = (int) round( $h * $want );
					$ch = $h;
				} else {
					$cw = $w;
					$ch = (int) round( $w / $want );
				}
			} else {
				$cw = $w;
				$ch = $h;
			}
			$focus = self::focus_of( isset( $in['focus'] ) ? $in['focus'] : 'middle' );
			$cx    = (int) round( ( $w - $cw ) * $focus['x'] / 100 );
			$cy    = (int) round( ( $h - $ch ) * $focus['y'] / 100 );
			$scale = min( 1, $max / max( $cw, $ch ) );
			$tw    = max( 1, (int) round( $cw * $scale ) );
			$th    = max( 1, (int) round( $ch * $scale ) );
			if ( 'original' === $shape && $scale >= 1 ) {
				return new WP_Error( 'wp_easycart_media_same', __( 'The photo is already that size or smaller: nothing to crop.', 'wp-easycart' ) );
			}
			return array(
				'id'    => $id,
				'file'  => $file,
				'shape' => $shape,
				'from'  => array(
					'w' => $w,
					'h' => $h,
				),
				'box'   => array(
					'x' => $cx,
					'y' => $cy,
					'w' => $cw,
					'h' => $ch,
				),
				'to'    => array(
					'w' => $tw,
					'h' => $th,
				),
				'focus' => $focus,
				'uses'  => self::uses( $id ),
			);
		}

		/**
		 * Where a photo is shown: products ( gallery ids, or a picture column holding its address ) and option choices.
		 *
		 * @param int $id Attachment.
		 * @return array products ( product_id => title ), choices ( optionitemimage_id => product_id ).
		 */
		public static function uses( $id ) {
			global $wpdb;
			$url      = (string) wp_get_attachment_url( $id );
			$like     = '%' . $wpdb->esc_like( (string) $id ) . '%';
			$products = array();
			$rows     = $wpdb->get_results( $wpdb->prepare( 'SELECT product_id, title, product_images, image1, image2, image3, image4, image5 FROM ec_product WHERE product_images LIKE %s OR image1 = %s OR image2 = %s OR image3 = %s OR image4 = %s OR image5 = %s', $like, $url, $url, $url, $url, $url ) );
			foreach ( (array) $rows as $row ) {
				if ( self::holds( $row, $id, $url ) ) {
					$products[ (int) $row->product_id ] = wp_strip_all_tags( (string) $row->title );
				}
			}
			$choices = array();
			$rows    = $wpdb->get_results( $wpdb->prepare( 'SELECT optionitemimage_id, product_id, product_images, image1, image2, image3, image4, image5 FROM ec_optionitemimage WHERE product_images LIKE %s OR image1 = %s OR image2 = %s OR image3 = %s OR image4 = %s OR image5 = %s', $like, $url, $url, $url, $url, $url ) );
			foreach ( (array) $rows as $row ) {
				if ( self::holds( $row, $id, $url ) ) {
					$choices[ (int) $row->optionitemimage_id ] = (int) $row->product_id;
				}
			}
			return array(
				'products' => $products,
				'choices'  => $choices,
			);
		}

		/**
		 * Whether a row's pictures hold a photo ( its id as a gallery token, or its address in a picture column ).
		 *
		 * @param object $row Row.
		 * @param int    $id  Attachment.
		 * @param string $url Its address.
		 * @return bool
		 */
		private static function holds( $row, $id, $url ) {
			$tokens = array_map( 'trim', explode( ',', (string) $row->product_images ) );
			if ( in_array( (string) $id, $tokens, true ) ) {
				return true;
			}
			foreach ( array( 'image1', 'image2', 'image3', 'image4', 'image5' ) as $column ) {
				if ( '' !== $url && (string) $row->$column === $url ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * preview-media-crop.
		 *
		 * @param array $in id, shape, focus, max.
		 * @return array|WP_Error
		 */
		public static function preview_crop( $in ) {
			$plan = self::crop_plan( $in );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
			$data = array(
				'id'       => $plan['id'],
				'shape'    => $plan['shape'],
				'from'     => $plan['from']['w'] . '×' . $plan['from']['h'],
				'kept'     => $plan['box'],
				'to'       => $plan['to']['w'] . '×' . $plan['to']['h'],
				'products' => $plan['uses']['products'],
				'choices'  => count( $plan['uses']['choices'] ),
			);
			if ( ! $plan['uses']['products'] && ! $plan['uses']['choices'] ) {
				$data['note'] = __( 'No product shows this photo yet: the crop is added to the media library only.', 'wp-easycart' );
			}
			$data['plan_id'] = wp_easycart_abilities::plan_save( 'media-crop', $in, wp_easycart_abilities::fingerprint( array( $plan['id'], $plan['box'], $plan['to'], $plan['uses'] ) ) );
			/* translators: 1: size before, 2: size after, 3: products */
			return wp_easycart_abilities::answer( sprintf( __( 'Crop %1$s to %2$s; it takes the photo\'s place on %3$d products. Show it to the store owner, then update-media-crop with this plan_id.', 'wp-easycart' ), $data['from'], $data['to'], count( $plan['uses']['products'] ) ), $data );
		}

		/**
		 * update-media-crop: a new photo, put on the products and choices that showed the old one.
		 *
		 * @param array $in plan_id.
		 * @return array|WP_Error
		 */
		public static function update_crop( $in ) {
			global $wpdb;
			$saved = wp_easycart_abilities::plan_get( isset( $in['plan_id'] ) ? $in['plan_id'] : '', 'media-crop' );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$plan = self::crop_plan( $saved['args'] );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
			if ( wp_easycart_abilities::fingerprint( array( $plan['id'], $plan['box'], $plan['to'], $plan['uses'] ) ) !== $saved['fingerprint'] ) {
				return new WP_Error( 'wp_easycart_plan_moved', __( 'The photo or the products showing it changed since the preview. Run preview-media-crop again.', 'wp-easycart' ) );
			}
			if ( ! current_user_can( 'upload_files' ) ) {
				return new WP_Error( 'wp_easycart_media_cap', __( 'The WordPress user the assistant signs in as can’t add files to the media library.', 'wp-easycart' ) );
			}
			$editor = wp_get_image_editor( $plan['file'] );
			if ( is_wp_error( $editor ) ) {
				return $editor;
			}
			$cropped = $editor->crop( $plan['box']['x'], $plan['box']['y'], $plan['box']['w'], $plan['box']['h'], $plan['to']['w'], $plan['to']['h'] );
			if ( is_wp_error( $cropped ) ) {
				return $cropped;
			}
			$dir    = dirname( $plan['file'] );
			$info   = pathinfo( $plan['file'] );
			$name   = preg_replace( '/-scaled$/', '', $info['filename'] ) . '-' . $plan['shape'] . '.' . $info['extension'];
			$target = trailingslashit( $dir ) . wp_unique_filename( $dir, $name );
			$file   = $editor->save( $target );
			if ( is_wp_error( $file ) ) {
				return $file;
			}
			$old = $plan['id'];
			$new = wp_insert_attachment(
				array(
					'post_mime_type' => $file['mime-type'],
					'post_title'     => get_the_title( $old ),
					'post_excerpt'   => (string) get_post_field( 'post_excerpt', $old ),
					'post_content'   => '',
					'post_status'    => 'inherit',
					'post_parent'    => (int) get_post_field( 'post_parent', $old ),
				),
				$file['path'],
				0,
				true
			);
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
				require_once ABSPATH . 'wp-admin/includes/image.php';
			}
			wp_update_attachment_metadata( $new, wp_generate_attachment_metadata( $new, $file['path'] ) );
			$alt = (string) get_post_meta( $old, '_wp_attachment_image_alt', true );
			if ( '' !== $alt ) {
				update_post_meta( $new, '_wp_attachment_image_alt', $alt );
			}
			update_post_meta( $new, '_wp_easycart_cropped_from', $old );
			update_post_meta( $new, '_wp_easycart_assistant_added', time() );
			/* Put it in the old photo's place, keeping each row's pictures as they were for Undo. */
			$old_url = (string) wp_get_attachment_url( $old );
			$new_url = (string) wp_get_attachment_url( $new );
			$kept    = array(
				'products' => array(),
				'choices'  => array(),
			);
			$columns = array( 'product_images', 'image1', 'image2', 'image3', 'image4', 'image5' );
			$swap    = function ( $row ) use ( $old, $new, $old_url, $new_url, $columns ) {
				$out    = array();
				$tokens = array_map( 'trim', explode( ',', (string) $row->product_images ) );
				foreach ( $tokens as $at => $token ) {
					if ( (string) $old === $token ) {
						$tokens[ $at ] = (string) $new;
					}
				}
				$out['product_images'] = '' === trim( (string) $row->product_images ) ? (string) $row->product_images : implode( ',', $tokens );
				foreach ( array_slice( $columns, 1 ) as $column ) {
					$out[ $column ] = ( '' !== $old_url && (string) $row->$column === $old_url ) ? $new_url : (string) $row->$column;
				}
				return $out;
			};
			foreach ( array_keys( $plan['uses']['products'] ) as $product_id ) {
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, product_images, image1, image2, image3, image4, image5 FROM ec_product WHERE product_id = %d', $product_id ) );
				if ( ! $row ) {
					continue;
				}
				$kept['products'][ $product_id ] = array_intersect_key( (array) $row, array_flip( $columns ) );
				$wpdb->update( 'ec_product', $swap( $row ), array( 'product_id' => $product_id ) );
				if ( class_exists( 'wp_easycart_product_writer' ) && method_exists( 'wp_easycart_product_writer', 'updated' ) ) {
					wp_easycart_product_writer::updated( $product_id );
				}
			}
			foreach ( array_keys( $plan['uses']['choices'] ) as $choice_id ) {
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT optionitemimage_id, product_images, image1, image2, image3, image4, image5 FROM ec_optionitemimage WHERE optionitemimage_id = %d', $choice_id ) );
				if ( ! $row ) {
					continue;
				}
				$kept['choices'][ $choice_id ] = array_intersect_key( (array) $row, array_flip( $columns ) );
				$wpdb->update( 'ec_optionitemimage', $swap( $row ), array( 'optionitemimage_id' => $choice_id ) );
			}
			if ( class_exists( 'ec_db' ) && method_exists( 'ec_db', 'product_cache_changed' ) ) {
				ec_db::product_cache_changed();
			}
			wp_easycart_settings_history::note(
				array(
					'kind'     => 'media_crop',
					'key'      => 'media:' . $new . ':crop',
					/* translators: %s: shape */
					'label'    => sprintf( __( 'Photo cropped ( %s )', 'wp-easycart' ), $plan['shape'] ),
					'old'      => $kept,
					'new'      => $new,
					'old_text' => wp_basename( $plan['file'] ),
					'new_text' => wp_basename( $file['path'] ),
				)
			);
			$batch = wp_easycart_abilities::commit();
			wp_easycart_abilities::plan_drop( $saved['id'] );
			return wp_easycart_abilities::answer(
				/* translators: 1: size, 2: products */
				sprintf( __( 'The cropped photo ( %1$s ) is in the media library and on %2$d products. Recent changes lists it; undo-change with this batch puts the original back.', 'wp-easycart' ), $plan['to']['w'] . '×' . $plan['to']['h'], count( $kept['products'] ) ),
				array(
					'id'       => (int) $new,
					'url'      => $new_url,
					'products' => array_keys( $kept['products'] ),
					'batch'    => $batch,
				),
				array( __( 'Media library', 'wp-easycart' ) => admin_url( 'upload.php?item=' . (int) $new ) )
			);
		}

		/**
		 * Put the original photo back where a crop replaced it ( filter wp_easycart_settings_history_undo_media_crop ): each row only while
		 * it still shows the crop. The cropped photo stays in the media library.
		 *
		 * @param true|WP_Error $result Result so far.
		 * @param object        $row    History row.
		 * @return true|WP_Error
		 */
		public static function undo_crop( $result, $row ) {
			global $wpdb;
			if ( ! preg_match( '/^media:(\d+):crop$/', (string) $row->setting_key, $m ) ) {
				return $result;
			}
			$new  = (int) $m[1];
			$old  = json_decode( (string) $row->old_value, true );
			$kept = is_array( $old ) && isset( $old['v'] ) && is_array( $old['v'] ) ? $old['v'] : null;
			if ( ! $kept ) {
				return new WP_Error( 'none', __( 'Nothing was kept to put back.', 'wp-easycart' ) );
			}
			$url  = (string) wp_get_attachment_url( $new );
			$back = 0;
			foreach ( array(
				'products' => array( 'ec_product', 'product_id' ),
				'choices'  => array( 'ec_optionitemimage', 'optionitemimage_id' ),
			) as $part => $table ) {
				foreach ( isset( $kept[ $part ] ) ? (array) $kept[ $part ] : array() as $id => $values ) {
					$now = $wpdb->get_row( $wpdb->prepare( 'SELECT product_images, image1, image2, image3, image4, image5 FROM ' . $table[0] . ' WHERE ' . $table[1] . ' = %d', (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table and column come from the list above.
					if ( ! $now || ! self::holds( $now, $new, $url ) ) {
						continue;
					}
					$wpdb->update( $table[0], array_map( 'strval', (array) $values ), array( $table[1] => (int) $id ) );
					++$back;
					if ( 'products' === $part && class_exists( 'wp_easycart_product_writer' ) && method_exists( 'wp_easycart_product_writer', 'updated' ) ) {
						wp_easycart_product_writer::updated( (int) $id );
					}
				}
			}
			if ( class_exists( 'ec_db' ) && method_exists( 'ec_db', 'product_cache_changed' ) ) {
				ec_db::product_cache_changed();
			}
			return $back || ( empty( $kept['products'] ) && empty( $kept['choices'] ) ) ? true : new WP_Error( 'changed', __( 'The products show other photos now.', 'wp-easycart' ) );
		}
	}

endif;
