<?php
/**
 * Paged and searchable lists in My Account ( 6.0.6 ): the orders page ( a page at a time, a search box ), the dashboard's downloads and
 * the Elementor Downloads view.
 *
 * Every list reads its page and search from the address ( `<list>_page`, `<list>_search` ). An account page drawn by AJAX ( cache
 * prevention, the dynamic account page ) gets them from the page's address through its holder ( `data-list`, holder_data() ), which
 * the AJAX handler hands back with set_posted(). Links are ordinary links and the search an ordinary GET form, so paging works
 * without scripts. A list with one page and no search shows nothing new.
 *
 * @package wp-easycart
 * @since 6.0.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_account_lists' ) ) :

	/**
	 * Paging and search for My Account's lists.
	 */
	class wp_easycart_account_lists {

		/** Address arguments of the lists: a page each, a search for the orders, the subscriptions shown ( active | ended ). */
		const ARGS = array( 'orders_page', 'orders_search', 'downloads_page', 'subscriptions_page', 'subscriptions_view', 'bookings_page', 'bookings_view' ); /* 6.0.8: bookings */

		/** The saved answer to "does this store sell downloads" ( store_sells_downloads() ). */
		const DOWNLOADS_OPTION = 'wp_easycart_store_downloads';

		/** Longest search kept. */
		const SEARCH_LENGTH = 100;

		/**
		 * List arguments the AJAX-drawn account page sent ( set_posted() ).
		 *
		 * @var array
		 */
		private static $posted = array();

		/**
		 * This request's answer to store_sells_downloads(), null until asked.
		 *
		 * @var bool|null
		 */
		private static $sells_downloads = null;

		/**
		 * The list arguments of the page that asked for an AJAX-drawn account page ( its holder's data-list ).
		 *
		 * @param string $query The page's list arguments as a query string.
		 */
		public static function set_posted( $query ) {
			$args = array();
			wp_parse_str( (string) $query, $args );
			self::$posted = array();
			foreach ( self::ARGS as $key ) {
				if ( isset( $args[ $key ] ) && is_scalar( $args[ $key ] ) ) {
					self::$posted[ $key ] = (string) $args[ $key ];
				}
			}
		}

		/**
		 * The list arguments of this request as a query string, for the AJAX-drawn account page's holder.
		 *
		 * @return string
		 */
		public static function holder_data() {
			$args = array();
			foreach ( self::ARGS as $key ) {
				$value = self::raw( $key );
				if ( '' !== $value ) {
					if ( '_search' === substr( $key, -7 ) ) {
						$args[ $key ] = self::clean_search( $value );
					} elseif ( '_view' === substr( $key, -5 ) ) {
						$args[ $key ] = sanitize_key( $value );
					} else {
						$args[ $key ] = (string) absint( $value );
					}
				}
			}
			return $args ? http_build_query( $args, '', '&' ) : '';
		}

		/**
		 * An argument as sent ( the address, else what the AJAX-drawn page sent ), unslashed and not yet cleaned.
		 *
		 * @param string $key Argument.
		 * @return string
		 */
		private static function raw( $key ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which page of a list to show; read only.
			if ( isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ) {
				return (string) wp_unslash( $_GET[ $key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by page() / search().
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			return isset( self::$posted[ $key ] ) ? self::$posted[ $key ] : '';
		}

		/**
		 * The page of a list asked for ( 1 and up; a page past the end is taken back by slice() ).
		 *
		 * @param string $name orders | downloads.
		 * @return int
		 */
		public static function page( $name ) {
			return max( 1, absint( self::raw( $name . '_page' ) ) );
		}

		/**
		 * The search of a list asked for, cleaned.
		 *
		 * @param string $name orders.
		 * @return string
		 */
		public static function search( $name ) {
			return self::clean_search( self::raw( $name . '_search' ) );
		}

		/**
		 * Which part of a list is shown ( the subscriptions' active | ended pills ).
		 *
		 * @param string $name    subscriptions.
		 * @param array  $views   The parts the list has.
		 * @param string $default The part shown first.
		 * @return string
		 */
		public static function view( $name, $views, $default ) {
			$view = sanitize_key( self::raw( $name . '_view' ) );
			return in_array( $view, (array) $views, true ) ? $view : $default;
		}

		/**
		 * The store sells downloads: a product is a download ( 6.0.6, the Downloads page of My Account; a customer who bought a
		 * download keeps the page whatever the store sells now, through ec_accountpage::downloads_listed() ). The answer is kept, not
		 * asked of ec_product on every page: a day while it is yes, six hours while it is no, and forgotten when a product is added,
		 * saved, deleted, restored or imported ( forget_store_downloads() ).
		 *
		 * @return bool
		 */
		public static function store_sells_downloads() {
			if ( null !== self::$sells_downloads ) {
				return self::$sells_downloads;
			}
			$kept = get_option( self::DOWNLOADS_OPTION );
			if ( is_array( $kept ) && isset( $kept['sells'], $kept['at'] ) && ( time() - (int) $kept['at'] ) < ( $kept['sells'] ? DAY_IN_SECONDS : 6 * HOUR_IN_SECONDS ) ) {
				$found = (bool) $kept['sells'];
			} else {
				global $wpdb;
				$found = (bool) $wpdb->get_var( 'SELECT product_id FROM ec_product WHERE is_download = 1 LIMIT 1' );
				update_option(
					self::DOWNLOADS_OPTION,
					array(
						'sells' => $found ? 1 : 0,
						'at'    => time(),
					),
					true
				);
			}
			/**
			 * Whether the store sells downloads ( My Account's Downloads page ).
			 *
			 * @since 6.0.6
			 * @param bool $sells A product is a download.
			 */
			self::$sells_downloads = (bool) apply_filters( 'wp_easycart_store_sells_downloads', $found );
			return self::$sells_downloads;
		}

		/**
		 * Products changed: store_sells_downloads() asks again next time.
		 */
		public static function forget_store_downloads() {
			self::$sells_downloads = null;
			delete_option( self::DOWNLOADS_OPTION );
		}

		/**
		 * A search as kept: plain text, no more than SEARCH_LENGTH characters.
		 *
		 * @param string $value Typed.
		 * @return string
		 */
		private static function clean_search( $value ) {
			$value = trim( sanitize_text_field( (string) $value ) );
			return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, self::SEARCH_LENGTH ) : substr( $value, 0, self::SEARCH_LENGTH );
		}

		/**
		 * Items on a page of a list.
		 *
		 * @param string $name orders | downloads.
		 * @return int 1 to 100.
		 */
		public static function per_page( $name ) {
			/**
			 * Items on a page of a My Account list.
			 *
			 * @since 6.0.6
			 * @param int    $per_page 10.
			 * @param string $name     orders | downloads.
			 */
			$per_page = (int) apply_filters( 'wp_easycart_account_list_per_page', 10, $name );
			return max( 1, min( 100, $per_page ) );
		}

		/**
		 * Where a page of a list starts and ends.
		 *
		 * @param int $total    Items in the list ( after a search ).
		 * @param int $page     Page asked for.
		 * @param int $per_page Items on a page.
		 * @return array page ( kept within the list ), pages, per_page, offset, total, first and last ( 1-based, 0 when empty ).
		 */
		public static function slice( $total, $page, $per_page ) {
			$total    = max( 0, (int) $total );
			$per_page = max( 1, (int) $per_page );
			$pages    = max( 1, (int) ceil( $total / $per_page ) );
			$page     = min( max( 1, (int) $page ), $pages );
			$offset   = ( $page - 1 ) * $per_page;
			return array(
				'page'     => $page,
				'pages'    => $pages,
				'per_page' => $per_page,
				'offset'   => $offset,
				'total'    => $total,
				'first'    => $total ? $offset + 1 : 0,
				'last'     => min( $total, $offset + $per_page ),
			);
		}

		/**
		 * The page numbers to show: the first and last, the page shown and one either side, with 0 for a gap ( a single page left out
		 * is shown instead of a gap ). At most seven numbers.
		 *
		 * @param int $page  Page shown.
		 * @param int $pages Pages.
		 * @return int[]
		 */
		public static function numbers( $page, $pages ) {
			$pages = max( 1, (int) $pages );
			$page  = min( max( 1, (int) $page ), $pages );
			$show  = array( 1, $pages, $page - 1, $page, $page + 1 );
			if ( $page <= 3 ) {
				$show = array_merge( $show, array( 2, 3, 4 ) );
			}
			if ( $page >= $pages - 2 ) {
				$show = array_merge( $show, array( $pages - 1, $pages - 2, $pages - 3 ) );
			}
			$keep = array();
			foreach ( $show as $number ) {
				if ( $number >= 1 && $number <= $pages ) {
					$keep[ $number ] = $number;
				}
			}
			sort( $keep );
			$out  = array();
			$last = 0;
			foreach ( $keep as $number ) {
				if ( 2 === $number - $last ) {
					$out[] = $number - 1;
				} elseif ( $number - $last > 2 ) {
					$out[] = 0;
				}
				$out[] = $number;
				$last  = $number;
			}
			return $out;
		}

		/**
		 * A list's address with its arguments: the list's own arguments are replaced, empty ones and page 1 left out.
		 *
		 * @param string $base Address of the list's page.
		 * @param array  $args Argument => value.
		 * @return string
		 */
		public static function url( $base, $args ) {
			$base = remove_query_arg( self::ARGS, (string) $base );
			$add  = array();
			foreach ( (array) $args as $key => $value ) {
				$value = (string) $value;
				if ( '' === $value || ( '_page' === substr( $key, -5 ) && (int) $value <= 1 ) ) {
					continue;
				}
				$add[ $key ] = rawurlencode( $value );
			}
			return $add ? add_query_arg( $add, $base ) : $base;
		}

		/**
		 * A GET form's action for an address: the address without its query ( a GET form sends only its own fields ).
		 *
		 * @param string $url Address.
		 * @return string
		 */
		public static function form_action( $url ) {
			$url = (string) $url;
			$cut = strcspn( $url, '?#' );
			return substr( $url, 0, $cut );
		}

		/**
		 * Hidden fields that keep an address's own arguments in a GET form ( ec_page, page_id, an Elementor page's views … ), leaving
		 * out the lists' arguments.
		 *
		 * @param string $url Address.
		 * @return string HTML.
		 */
		public static function hidden_fields( $url ) {
			$query = wp_parse_url( html_entity_decode( (string) $url, ENT_QUOTES, 'UTF-8' ), PHP_URL_QUERY );
			if ( ! is_string( $query ) || '' === $query ) {
				return '';
			}
			$args = array();
			wp_parse_str( $query, $args );
			$html = '';
			foreach ( $args as $key => $value ) {
				if ( in_array( $key, self::ARGS, true ) || ! is_scalar( $value ) ) {
					continue;
				}
				$html .= '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '" />';
			}
			return $html;
		}

		/**
		 * A phrase of the store's language file, else the English.
		 *
		 * @param string $section  Section.
		 * @param string $key      Key.
		 * @param string $fallback English.
		 * @return string Plain text.
		 */
		public static function phrase( $section, $key, $fallback ) {
			if ( class_exists( 'ec_accountpage' ) && method_exists( 'ec_accountpage', 'account_phrase' ) ) {
				return ec_accountpage::account_phrase( $section, $key, $fallback );
			}
			return $fallback;
		}

		/**
		 * "Showing 11–20 of 312".
		 *
		 * @param array $slice slice().
		 * @return string Plain text.
		 */
		public static function range_text( $slice ) {
			return str_replace(
				array( '[first]', '[last]', '[total]' ),
				array( number_format_i18n( (int) $slice['first'] ), number_format_i18n( (int) $slice['last'] ), number_format_i18n( (int) $slice['total'] ) ),
				self::phrase( 'account_navigation', 'account_paging_showing', 'Showing [first]–[last] of [total]' )
			);
		}

		/**
		 * The page links under a list: Previous, the page numbers, Next ( on a phone "Page 2 of 20" between Previous and Next ).
		 * Nothing for a list of one page.
		 *
		 * @param array    $slice slice().
		 * @param callable $url   Page number => its address.
		 * @param string   $label The links' name for screen readers ( default "Pages" ).
		 * @return string HTML.
		 */
		public static function paging_html( $slice, $url, $label = '' ) {
			$pages = (int) $slice['pages'];
			if ( $pages < 2 || ! is_callable( $url ) ) {
				return '';
			}
			$page  = (int) $slice['page'];
			$label = ( '' !== $label ) ? $label : self::phrase( 'account_navigation', 'account_paging_label', 'Pages' );
			$word  = self::phrase( 'account_navigation', 'account_paging_page', 'Page [page]' );
			$html  = '<nav class="ec_account_paging" aria-label="' . esc_attr( $label ) . '"><ul class="ec_account_paging_list">';

			$prev  = self::phrase( 'account_navigation', 'account_paging_previous', 'Previous' );
			$html .= '<li class="ec_account_paging_item ec_account_paging_step ec_account_paging_prev">';
			if ( $page > 1 ) {
				$html .= '<a class="ec_account_paging_link" href="' . esc_url( call_user_func( $url, $page - 1 ) ) . '" rel="prev"><span class="ec_account_paging_arrow" aria-hidden="true">&lsaquo;</span> <span class="ec_account_paging_word">' . esc_html( $prev ) . '</span></a>';
			} else {
				$html .= '<span class="ec_account_paging_link is-disabled" aria-disabled="true"><span class="ec_account_paging_arrow" aria-hidden="true">&lsaquo;</span> <span class="ec_account_paging_word">' . esc_html( $prev ) . '</span></span>';
			}
			$html .= '</li>';

			foreach ( self::numbers( $page, $pages ) as $number ) {
				if ( 0 === $number ) {
					$html .= '<li class="ec_account_paging_item ec_account_paging_gap" aria-hidden="true">&hellip;</li>';
				} elseif ( $number === $page ) {
					$html .= '<li class="ec_account_paging_item ec_account_paging_num"><span class="ec_account_paging_link is-current" aria-current="page"><span class="ec_account_paging_sr">' . esc_html( str_replace( '[page]', '', $word ) ) . '</span>' . esc_html( number_format_i18n( $number ) ) . '</span></li>';
				} else {
					$html .= '<li class="ec_account_paging_item ec_account_paging_num"><a class="ec_account_paging_link" href="' . esc_url( call_user_func( $url, $number ) ) . '" aria-label="' . esc_attr( str_replace( '[page]', number_format_i18n( $number ), $word ) ) . '">' . esc_html( number_format_i18n( $number ) ) . '</a></li>';
				}
			}

			$html .= '<li class="ec_account_paging_item ec_account_paging_status" aria-hidden="true">' . esc_html( str_replace( array( '[page]', '[pages]' ), array( number_format_i18n( $page ), number_format_i18n( $pages ) ), self::phrase( 'account_navigation', 'account_paging_page_of', 'Page [page] of [pages]' ) ) ) . '</li>';

			$next  = self::phrase( 'account_navigation', 'account_paging_next', 'Next' );
			$html .= '<li class="ec_account_paging_item ec_account_paging_step ec_account_paging_next">';
			if ( $page < $pages ) {
				$html .= '<a class="ec_account_paging_link" href="' . esc_url( call_user_func( $url, $page + 1 ) ) . '" rel="next"><span class="ec_account_paging_word">' . esc_html( $next ) . '</span> <span class="ec_account_paging_arrow" aria-hidden="true">&rsaquo;</span></a>';
			} else {
				$html .= '<span class="ec_account_paging_link is-disabled" aria-disabled="true"><span class="ec_account_paging_word">' . esc_html( $next ) . '</span> <span class="ec_account_paging_arrow" aria-hidden="true">&rsaquo;</span></span>';
			}
			$html .= '</li>';

			$html .= '</ul></nav>';
			return $html;
		}
	}

	/* A product added, saved, deleted, restored or imported: the store may now sell downloads, or no longer. */
	foreach ( array( 'wpeasycart_product_added', 'wpeasycart_product_updated', 'wp_easycart_product_updated', 'wpeasycart_product_deleted', 'wpeasycart_product_duplicated', 'wpeasycart_product_restored', 'wp_easycart_import_finished' ) as $wp_easycart_downloads_hook ) {
		add_action( $wp_easycart_downloads_hook, array( 'wp_easycart_account_lists', 'forget_store_downloads' ) );
	}
	unset( $wp_easycart_downloads_hook );

endif;
