<?php
/**
 * WP-CLI: wp easycart photos ( Product photos, 6.0.8 ): check every product photo, list what was found, run a fix.
 *
 * @package WP EasyCart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_cli_photos_command' ) ) :

	/**
	 * Check product photos, list the problems, fix them.
	 */
	class wp_easycart_cli_photos_command {

		/**
		 * Check every product photo, as Diagnostics › Product photos does.
		 *
		 * ## EXAMPLES
		 *
		 *     wp easycart photos scan
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Named arguments.
		 */
		public function scan( $args, $assoc_args ) {
			wp_easycart_cli::used( 'photos' );
			self::need_ready();
			$started = microtime( true );
			wp_easycart_product_photo_scan::run(
				function ( $step ) {
					WP_CLI::log( sprintf( 'Checked %d of %d products.', (int) $step['at'], (int) $step['of'] ) );
				}
			);
			$summary = wp_easycart_product_photo_scan::summary();
			WP_CLI::success( sprintf( '%d photos on %d products checked in %.1f seconds: %d need you.', (int) $summary['photos'], (int) $summary['products'], microtime( true ) - $started, (int) $summary['needs'] ) );
		}

		/**
		 * What the last check found, by problem.
		 *
		 * ## OPTIONS
		 *
		 * [--problem=<problem>]
		 * : List the photos with one problem ( missing, small_copy, too_small, too_large, outside, no_copies, odd_shape, gallery_shape, no_alt,
		 * small_in_frame, off_background, duplicate ).
		 *
		 * [--format=<format>]
		 * : Output format.
		 * ---
		 * default: table
		 * options:
		 *   - table
		 *   - json
		 *   - csv
		 *   - yaml
		 * ---
		 *
		 * ## EXAMPLES
		 *
		 *     wp easycart photos report
		 *     wp easycart photos report --problem=too_small --format=csv
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Named arguments.
		 */
		public function report( $args, $assoc_args ) {
			wp_easycart_cli::used( 'photos' );
			self::need_ready();
			$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';
			$state  = wp_easycart_product_photo_scan::state();
			if ( ! $state['done'] ) {
				WP_CLI::error( 'No check has finished yet: wp easycart photos scan' );
			}
			if ( wp_easycart_product_photo_scan::outdated() ) {
				WP_CLI::warning( 'The last check was made before an update changed the checks; WP-Cron checks again soon, or run wp easycart photos scan.' );
			}
			if ( ! empty( $assoc_args['problem'] ) ) {
				$code = sanitize_key( $assoc_args['problem'] );
				if ( ! in_array( $code, wp_easycart_product_photo_scan::CHECKS, true ) ) {
					WP_CLI::error( 'Not a problem the check looks for: ' . implode( ', ', wp_easycart_product_photo_scan::CHECKS ) );
				}
				$rows = array();
				foreach ( wp_easycart_product_photo_scan::photos_with( $code, 10000, 0 ) as $photo ) {
					$rows[] = array(
						'product_id' => (int) $photo->product_id,
						'product'    => wp_strip_all_tags( (string) $photo->title ),
						'products'   => (int) $photo->products,
						'size'       => (int) $photo->width ? (int) $photo->width . 'x' . (int) $photo->height : '',
						'bytes'      => (int) $photo->bytes,
						'source'     => (string) $photo->source,
						'photo'      => wp_easycart_product_photo_fixes::photo_words( $photo ),
						'key'        => (string) $photo->photo_key,
					);
				}
				\WP_CLI\Utils\format_items( $format, $rows, array( 'product_id', 'product', 'products', 'size', 'bytes', 'source', 'photo', 'key' ) );
				return;
			}
			$summary = wp_easycart_product_photo_scan::summary();
			$rows    = array();
			foreach ( wp_easycart_product_photo_scan::CHECKS as $code ) {
				if ( empty( $summary['counts'][ $code ] ) ) {
					continue;
				}
				$rows[] = array(
					'problem' => $code,
					'kind'    => in_array( $code, wp_easycart_product_photo_scan::CHECKS_NEEDS, true ) ? 'needs you' : 'good to know',
					'photos'  => (int) $summary['counts'][ $code ],
					'fix'     => wp_easycart_product_photo_fixes::fix_for( $code ),
				);
			}
			if ( 'table' === $format ) {
				WP_CLI::log( sprintf( '%d photos on %d products, checked %s ago. %d need you, on %d products.', (int) $summary['photos'], (int) $summary['products'], human_time_diff( (int) $state['done'], time() ), (int) $summary['needs'], (int) $summary['products_needing'] ) );
			}
			\WP_CLI\Utils\format_items( $format, $rows, array( 'problem', 'kind', 'photos', 'fix' ) );
		}

		/**
		 * Run a fix: on one photo ( --key ), or on every photo with a problem.
		 *
		 * ## OPTIONS
		 *
		 * <problem>
		 * : small_copy ( use the original ), no_copies ( make the smaller copies ), outside ( move into the media library ), too_large
		 * ( make a web copy ), no_alt ( the product's name as alt text ), missing ( take it off the product ).
		 *
		 * [--key=<key>]
		 * : One photo ( the key wp easycart photos report lists ).
		 *
		 * [--product=<id>]
		 * : With --key: only this product.
		 *
		 * [--yes]
		 * : Fix every photo without asking.
		 *
		 * ## EXAMPLES
		 *
		 *     wp easycart photos fix too_large --yes
		 *     wp easycart photos fix no_alt --key=3f1c… --product=12
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Named arguments.
		 */
		public function fix( $args, $assoc_args ) {
			wp_easycart_cli::used( 'photos' );
			self::need_ready();
			$code = isset( $args[0] ) ? sanitize_key( $args[0] ) : '';
			$fix  = wp_easycart_product_photo_fixes::fix_for( $code );
			if ( '' === $fix ) {
				WP_CLI::error( 'No fix for that problem. Fixes: ' . implode( ', ', array_keys( wp_easycart_product_photo_fixes::FIXES ) ) );
			}
			if ( ! empty( $assoc_args['key'] ) ) {
				$result = wp_easycart_product_photo_fixes::run( $fix, preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $assoc_args['key'] ) ), isset( $assoc_args['product'] ) ? absint( $assoc_args['product'] ) : 0 );
				$batch  = wp_easycart_product_photo_fixes::commit( 'cli' );
				if ( is_wp_error( $result ) ) {
					WP_CLI::error( $result->get_error_message() );
				}
				WP_CLI::success( $result['done'] . ( $batch ? ' Recent changes lists it ( Undo there ).' : '' ) );
				return;
			}
			$count = wp_easycart_product_photo_scan::count_with( $code );
			if ( ! $count ) {
				WP_CLI::success( 'No photo has that problem.' );
				return;
			}
			WP_CLI::confirm( sprintf( 'Fix %d photos ( %s )?', $count, $fix ), $assoc_args );
			$fixed  = 0;
			$failed = array();
			$skip   = array();
			do {
				/* photos a batch tried that still have the problem are handed back, so the next one goes on after them ( 6.0.9 ) */
				$step   = wp_easycart_product_photo_fixes::run_all( $code, 30, 0, $skip );
				$fixed += (int) $step['fixed'];
				$failed = $step['failed'] + $failed;
				$skip   = array_merge( $skip, $step['stuck'] );
				wp_easycart_product_photo_fixes::commit( 'cli' );
				WP_CLI::log( sprintf( 'Fixed %d, %d left.', $fixed, (int) $step['left'] ) );
			} while ( $step['left'] > 0 && $step['tried'] > 0 );
			foreach ( $failed as $key => $why ) {
				WP_CLI::warning( $key . ': ' . $why );
			}
			WP_CLI::success( sprintf( 'Fixed %d photos. Recent changes lists them ( Undo there ).', $fixed ) );
		}

		/**
		 * Stop when the registry is not there yet.
		 */
		private static function need_ready() {
			if ( ! class_exists( 'wp_easycart_product_photo_scan' ) || ! wp_easycart_product_photo_scan::ready() ) {
				WP_CLI::error( 'The photo registry is not there yet: wp easycart db upgrade' );
			}
		}
	}

endif;
