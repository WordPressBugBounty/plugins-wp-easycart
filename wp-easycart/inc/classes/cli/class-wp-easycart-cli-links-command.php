<?php
/**
 * WP-CLI: wp easycart links ( Store links, 6.0.8 ): why a product, category or brand page says Page not found, and the fixes.
 *
 * @package WP EasyCart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_cli_links_command' ) ) :

	/**
	 * Check the store's links, test addresses, run a fix, list the addresses shoppers hit Page not found on.
	 */
	class wp_easycart_cli_links_command {

		/**
		 * Check every store link, as Diagnostics › Store links does.
		 *
		 * ## OPTIONS
		 *
		 * [--format=<format>]
		 * : Output format.
		 * ---
		 * default: table
		 * options:
		 *   - table
		 *   - json
		 *   - yaml
		 * ---
		 *
		 * ## EXAMPLES
		 *
		 *     wp easycart links check
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Named arguments.
		 */
		public function check( $args, $assoc_args ) {
			wp_easycart_cli::used( 'links' );
			$scan   = wp_easycart_store_links::scan( true );
			$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';
			$rows   = array();
			foreach ( array( 'problems' => 'needs you', 'info' => 'good to know' ) as $part => $label ) {
				foreach ( $scan[ $part ] as $problem ) {
					$rows[] = array(
						'kind'    => $label,
						'state'   => $problem['state'],
						'problem' => $problem['title'],
						'about'   => $problem['text'],
						'fix'     => self::first_fix( $problem['fixes'] ? $problem['fixes'] : ( $problem['rows'] ? $problem['rows'][0]['fixes'] : array() ) ),
					);
				}
			}
			if ( 'table' !== $format ) {
				WP_CLI::print_value(
					array(
						'checked'   => (int) $scan['items'],
						'problems'  => $rows,
						'dismissed' => isset( $scan['dismissed'] ) ? wp_list_pluck( $scan['dismissed'], 'title' ) : array(),
						'not_found' => self::not_found_rows( wp_easycart_store_links::NOT_FOUND_DAYS ),
					),
					array( 'format' => $format )
				);
				return;
			}
			WP_CLI::log( sprintf( '%d product, category and brand pages checked.', (int) $scan['items'] ) );
			if ( $rows ) {
				\WP_CLI\Utils\format_items( 'table', $rows, array( 'kind', 'state', 'problem', 'fix' ) );
			}
			foreach ( isset( $scan['dismissed'] ) ? $scan['dismissed'] : array() as $hidden ) {
				WP_CLI::log( sprintf( 'Dismissed on Store links ( not counted ): %s', $hidden['title'] ) );
			}
			$missing = count( wp_easycart_store_links::not_found( wp_easycart_store_links::NOT_FOUND_DAYS ) );
			if ( $missing ) {
				WP_CLI::log( sprintf( 1 === $missing ? '%d store address said Page not found in the last 60 days: wp easycart links not-found' : '%d store addresses said Page not found in the last 60 days: wp easycart links not-found', $missing ) );
			}
			if ( ! $scan['problems'] ) {
				WP_CLI::success( 'Nothing needs you. Every store link checks out.' );
			}
		}

		/**
		 * Test store addresses: where each stops working and the fix.
		 *
		 * ## OPTIONS
		 *
		 * <url>...
		 * : Addresses on this site ( a path like /store/blue-mug/ works too ).
		 *
		 * [--live]
		 * : Also open each address as a shopper would.
		 *
		 * [--format=<format>]
		 * : Output format.
		 * ---
		 * default: table
		 * options:
		 *   - table
		 *   - json
		 *   - yaml
		 * ---
		 *
		 * ## EXAMPLES
		 *
		 *     wp easycart links test /store/blue-mug/ --live
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Named arguments.
		 */
		public function test( $args, $assoc_args ) {
			wp_easycart_cli::used( 'links' );
			$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';
			$live   = ! empty( $assoc_args['live'] );
			$rows   = array();
			$full   = array();
			foreach ( array_slice( (array) $args, 0, wp_easycart_store_links::TEST_MAX ) as $raw ) {
				$url = wp_easycart_store_links::clean_url( $raw );
				if ( is_wp_error( $url ) ) {
					$rows[] = array(
						'address' => $raw,
						'result'  => 'error',
						'why'     => $url->get_error_message(),
						'fix'     => '',
						'live'    => '',
					);
					continue;
				}
				$trace = wp_easycart_store_links::trace( $url );
				$fix   = '';
				foreach ( $trace['steps'] as $step ) {
					if ( '' === $fix && in_array( $step['state'], array( 'bad', 'warn' ), true ) ) {
						$fix = self::first_fix( $step['fixes'] );
					}
				}
				$shopper = $live && 'info' !== $trace['verdict']['state'] ? wp_easycart_store_links::live( $url ) : null;
				$rows[]  = array(
					'address' => $trace['path'],
					'result'  => $trace['verdict']['state'],
					'why'     => $trace['verdict']['text'],
					'fix'     => $fix,
					'live'    => $shopper ? $shopper['text'] : '',
				);
				$full[]  = array(
					'trace' => $trace,
					'live'  => $shopper,
				);
			}
			if ( 'table' !== $format ) {
				WP_CLI::print_value( $full ? $full : $rows, array( 'format' => $format ) );
				return;
			}
			\WP_CLI\Utils\format_items( 'table', $rows, $live ? array( 'address', 'result', 'why', 'fix', 'live' ) : array( 'address', 'result', 'why', 'fix' ) );
		}

		/**
		 * Run one of Store links' fixes.
		 *
		 * ## OPTIONS
		 *
		 * <fix>
		 * : The fix, as check and test name it.
		 * ---
		 * options:
		 *   - refresh
		 *   - htaccess
		 *   - switch_on
		 *   - publish_page
		 *   - publish_pages
		 *   - unique_name
		 *   - unique_names
		 *   - clean_name
		 *   - clean_names
		 *   - product_page
		 *   - redirect
		 *   - purge_cache
		 * ---
		 *
		 * [--product=<id>]
		 * : The product ( switch_on, product_page ).
		 *
		 * [--post=<id>]
		 * : The store item page ( publish_page, unique_name, clean_name; redirect: where the address goes ).
		 *
		 * [--address=<path>]
		 * : The address to send on ( redirect ), such as store/blue-mugs ( WP-CLI keeps --path for itself ).
		 *
		 * ## EXAMPLES
		 *
		 *     wp easycart links fix refresh
		 *     wp easycart links fix redirect --address=store/blue-mugs --post=123
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Named arguments.
		 */
		public function fix( $args, $assoc_args ) {
			wp_easycart_cli::used( 'links' );
			$done = wp_easycart_store_links::run_fix(
				sanitize_key( (string) $args[0] ),
				array(
					'product' => isset( $assoc_args['product'] ) ? (int) $assoc_args['product'] : 0,
					'post'    => isset( $assoc_args['post'] ) ? (int) $assoc_args['post'] : 0,
					'path'    => isset( $assoc_args['address'] ) ? trim( sanitize_text_field( (string) $assoc_args['address'] ), '/' ) : '',
				)
			);
			if ( is_wp_error( $done ) ) {
				WP_CLI::error( $done->get_error_message() );
			}
			WP_CLI::success( $done['message'] );
		}

		/**
		 * The store addresses shoppers hit Page not found on, most hits first, with the item each most likely meant.
		 *
		 * ## OPTIONS
		 *
		 * [--days=<days>]
		 * : Hit in the last this many days.
		 * ---
		 * default: 60
		 * ---
		 *
		 * [--format=<format>]
		 * : Output format.
		 * ---
		 * default: table
		 * options:
		 *   - table
		 *   - json
		 *   - yaml
		 *   - csv
		 * ---
		 *
		 * ## EXAMPLES
		 *
		 *     wp easycart links not-found --days=7
		 *
		 * @subcommand not-found
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Named arguments.
		 */
		public function not_found( $args, $assoc_args ) {
			wp_easycart_cli::used( 'links' );
			$rows = self::not_found_rows( isset( $assoc_args['days'] ) ? max( 1, (int) $assoc_args['days'] ) : 60 );
			if ( ! $rows ) {
				WP_CLI::success( 'No store address said Page not found.' );
				return;
			}
			\WP_CLI\Utils\format_items( isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table', $rows, array( 'address', 'hits', 'last', 'from', 'match', 'fix' ) );
		}

		/** The Not found list as rows. */
		private static function not_found_rows( $days ) {
			$rows = array();
			foreach ( wp_easycart_store_links::not_found( $days, 200 ) as $row ) {
				$rows[] = array(
					'address' => wp_easycart_store_links::shown_path( $row['path'] ),
					'hits'    => $row['hits'],
					'last'    => gmdate( 'Y-m-d H:i', $row['last'] ),
					'from'    => $row['from'],
					'match'   => $row['match'] ? $row['match']['words'] . ' ' . $row['match']['path'] : '',
					'fix'     => $row['match'] ? sprintf( 'wp easycart links fix redirect --address=%s --post=%d', $row['path'], (int) $row['match']['post'] ) : '',
				);
			}
			return $rows;
		}

		/** "switch_on --product=3": the first fix a person could run here. */
		private static function first_fix( $fixes ) {
			foreach ( (array) $fixes as $fix ) {
				if ( empty( $fix['code'] ) ) {
					continue;
				}
				$out = $fix['code'];
				foreach ( (array) $fix['args'] as $key => $value ) {
					$out .= ' --' . ( 'path' === $key ? 'address' : $key ) . '=' . $value;
				}
				return $out;
			}
			return '';
		}
	}

endif;
