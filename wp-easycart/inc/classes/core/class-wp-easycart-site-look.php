<?php
/**
 * WP EasyCart — the site's look for AI assistants ( 6.0.7, the AI store makeover: https://claude.ai/artifact/1vvvHarkMHHENyhbfh4KTw, D1 ).
 *
 * WordPress gives assistants three read-only abilities ( site, user and environment info ), so nothing could change a store's theme
 * colors, fonts, content width, title, logo, pages or menus. This class does it the way the Site Editor does, never touching theme
 * files or plugins:
 *
 *   - the block theme's global styles ( the user's wp_global_styles post ): the theme palette's background and text, WP EasyCart's
 *     own palette entries ( wpec-primary, wpec-on-primary, wpec-secondary, wpec-surface ), links, buttons, headings, the body and
 *     heading fonts ( fonts the theme or its style variations ship ), the content and wide widths;
 *   - the title, tagline, logo ( site_logo ) and site icon;
 *   - the header and footer template parts ( the user's customizations, as the Site Editor saves them ), the header's menu as a
 *     wp_navigation post, the cart icon;
 *   - the store templates: wp-easycart-store ( Store, Cart and Account pages ) and wp-easycart-store-item ( product, category and
 *     brand pages, which WP EasyCart draws as pages ) at the theme's wide width, picked by page_template_hierarchy;
 *   - draft pages ( Home, About, Contact, FAQ ) built from core blocks and the store's own; a draft Home page becomes the home page
 *     when the store owner publishes it.
 *
 * Every write returns what it replaced, so the abilities record it in Recent changes and undo-change puts it back ( kinds site_styles
 * and site_post ). wp_easycart_abilities_site ( abilities/ ) previews and applies these.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_site_look' ) ) :

	/**
	 * The site's look: global styles, parts, templates, menus and pages.
	 */
	class wp_easycart_site_look {

		/** What WP EasyCart made: header_nav, pages ( role => id ). Autoload off. */
		const OPTION = 'wp_easycart_site_look';

		/** A page's role ( home, about, contact, faq ) when WP EasyCart drafted it. */
		const PAGE_META = '_wp_easycart_site_page';

		/** The template for the Store, Cart and Account pages. */
		const STORE_TEMPLATE = 'wp-easycart-store';

		/** The template for product, category and brand pages. */
		const ITEM_TEMPLATE = 'wp-easycart-store-item';

		/** The cart icon WP EasyCart draws itself ( no icon font needed ). */
		const CART_ICON = 'wpec-cart';

		/** A page's description for search engines ( create-site-pages ). */
		const DESCRIPTION_META = '_wp_easycart_meta_description';

		/** Hook in ( every request: templates, publishing, the cart icon, page descriptions, Undo ). */
		public static function init() {
			add_filter( 'page_template_hierarchy', array( __CLASS__, 'store_hierarchy' ) );
			add_action( 'transition_post_status', array( __CLASS__, 'page_published' ), 10, 3 );
			add_filter( 'wp_easycart_cart_icon_html', array( __CLASS__, 'cart_icon_html' ), 10, 2 );
			add_action( 'wp_head', array( __CLASS__, 'meta_description' ), 1 );
			add_action( 'add_meta_boxes_page', array( __CLASS__, 'description_box' ) );
			add_action( 'save_post_page', array( __CLASS__, 'save_description_box' ), 10, 2 );
			add_filter( 'wp_easycart_settings_history_undo_site_styles', array( __CLASS__, 'undo_styles' ), 10, 2 );
			add_filter( 'wp_easycart_settings_history_undo_site_post', array( __CLASS__, 'undo_post' ), 10, 2 );
			add_filter( 'wp_easycart_settings_history_undo_site_media', array( __CLASS__, 'undo_media' ), 10, 2 );
		}

		/**
		 * The page editor's Search description box ( 6.0.7, Batch 7: _wp_easycart_meta_description had no field ), while no SEO plugin
		 * writes descriptions; a page shows it in its sidebar.
		 *
		 * @param WP_Post $post The page.
		 */
		public static function description_box( $post ) {
			if ( class_exists( 'wp_easycart_product_schema' ) && '' !== wp_easycart_product_schema::seo_plugin() ) {
				return;
			}
			add_meta_box(
				'wpec_search_description',
				__( 'Search description', 'wp-easycart' ),
				array( __CLASS__, 'print_description_box' ),
				'page',
				'side',
				'low'
			);
		}

		/**
		 * Draw the Search description box.
		 *
		 * @param WP_Post $post The page.
		 */
		public static function print_description_box( $post ) {
			wp_nonce_field( 'wpec_search_description', 'wpec_search_description_nonce' );
			echo '<p><label for="wpec_search_description_text">' . esc_html__( 'What search engines show under the page’s title: one sentence, 155 characters at most.', 'wp-easycart' ) . '</label></p>';
			echo '<textarea id="wpec_search_description_text" name="wpec_search_description" rows="4" maxlength="320" style="width:100%">' . esc_textarea( (string) get_post_meta( $post->ID, self::DESCRIPTION_META, true ) ) . '</textarea>';
		}

		/**
		 * Save the Search description box.
		 *
		 * @param int     $post_id The page.
		 * @param WP_Post $post    The page.
		 */
		public static function save_description_box( $post_id, $post ) {
			if ( ! isset( $_POST['wpec_search_description_nonce'], $_POST['wpec_search_description'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpec_search_description_nonce'] ) ), 'wpec_search_description' ) ) {
				return;
			}
			if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
				return;
			}
			self::put_description( $post_id, self::description( sanitize_textarea_field( wp_unslash( $_POST['wpec_search_description'] ) ) ) );
		}

		/**
		 * Print a page's description for search engines ( wp_head ) when WP EasyCart wrote one and no SEO plugin prints its own.
		 */
		public static function meta_description() {
			if ( ! is_page() ) {
				return;
			}
			foreach ( array( 'model_number', 'menuid', 'submenuid', 'subsubmenuid' ) as $key ) {
				if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: a product or menu shown on the store page prints its own description.
					return;
				}
			}
			if ( class_exists( 'wp_easycart_product_schema' ) && method_exists( 'wp_easycart_product_schema', 'seo_plugin' ) && '' !== (string) wp_easycart_product_schema::seo_plugin() ) {
				return;
			}
			$description = (string) get_post_meta( (int) get_queried_object_id(), self::DESCRIPTION_META, true );
			if ( '' !== $description ) {
				echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
			}
		}

		/**
		 * A description for search engines from words: one line, at most 155 characters, cut at a word.
		 *
		 * @param string $text Words.
		 * @return string
		 */
		public static function description( $text ) {
			$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' );
			$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
			if ( function_exists( 'mb_strlen' ) && mb_strlen( $text ) > 155 ) {
				$text = rtrim( preg_replace( '/\s+\S*$/u', '', mb_substr( $text, 0, 155 ) ), ' ,;:' ) . '…';
			}
			return $text;
		}

		/**
		 * Write or remove a page's description for search engines.
		 *
		 * @param int    $post_id     Page.
		 * @param string $description Words ( '' removes it ).
		 */
		public static function put_description( $post_id, $description ) {
			if ( '' === (string) $description ) {
				delete_post_meta( (int) $post_id, self::DESCRIPTION_META );
			} else {
				update_post_meta( (int) $post_id, self::DESCRIPTION_META, (string) $description );
			}
		}

		/**
		 * Put a photo's alt text, title and caption back ( filter wp_easycart_settings_history_undo_site_media ), only while they still
		 * hold what was written.
		 *
		 * @param true|WP_Error $result Result so far.
		 * @param object        $row    History row.
		 * @return true|WP_Error
		 */
		public static function undo_media( $result, $row ) {
			if ( ! preg_match( '/^media:(\d+)$/', (string) $row->setting_key, $m ) ) {
				return $result;
			}
			$id   = (int) $m[1];
			$post = get_post( $id );
			if ( ! $post || 'attachment' !== $post->post_type ) {
				return new WP_Error( 'gone', __( 'It was deleted.', 'wp-easycart' ) );
			}
			$old = self::history_value( $row->old_value );
			$new = self::history_value( $row->new_value );
			$now = array(
				'alt'     => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
				'title'   => (string) $post->post_title,
				'caption' => (string) $post->post_excerpt,
			);
			if ( ! is_array( $old ) || $now !== $new ) {
				return new WP_Error( 'changed', __( 'It was changed again since.', 'wp-easycart' ) );
			}
			update_post_meta( $id, '_wp_attachment_image_alt', (string) $old['alt'] );
			wp_update_post(
				wp_slash(
					array(
						'ID'           => $id,
						'post_title'   => (string) $old['title'],
						'post_excerpt' => (string) $old['caption'],
					)
				)
			);
			return true;
		}

		/* ---- Reading ---- */

		/** The active theme is a block theme ( global styles, template parts ). */
		public static function block_theme() {
			return function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() && class_exists( 'WP_Theme_JSON_Resolver' );
		}

		/** The active theme's folder name ( what its templates and global styles belong to ). */
		public static function stylesheet() {
			return (string) get_stylesheet();
		}

		/**
		 * The theme's settings and styles as WordPress merges them now ( theme, style variations chosen, the user's ).
		 *
		 * @return array settings, styles
		 */
		public static function merged() {
			if ( ! class_exists( 'WP_Theme_JSON_Resolver' ) ) {
				return array(
					'settings' => array(),
					'styles'   => array(),
				);
			}
			$raw = WP_Theme_JSON_Resolver::get_merged_data()->get_raw_data();
			return array(
				'settings' => isset( $raw['settings'] ) ? (array) $raw['settings'] : array(),
				'styles'   => isset( $raw['styles'] ) ? (array) $raw['styles'] : array(),
			);
		}

		/**
		 * The content and wide widths.
		 *
		 * @return array content, wide ( '645px' … ), narrow ( content under 800px )
		 */
		public static function widths() {
			$m       = self::merged();
			$layout  = isset( $m['settings']['layout'] ) ? (array) $m['settings']['layout'] : array();
			$content = isset( $layout['contentSize'] ) ? (string) $layout['contentSize'] : '';
			$wide    = isset( $layout['wideSize'] ) ? (string) $layout['wideSize'] : '';
			return array(
				'content' => $content,
				'wide'    => $wide,
				'narrow'  => '' !== $content && self::px( $content ) > 0 && self::px( $content ) < 800,
			);
		}

		/**
		 * A size in px ( 0 for anything else: rem, %, clamp() ).
		 *
		 * @param string $size Size.
		 * @return int
		 */
		public static function px( $size ) {
			return preg_match( '/^(\d{2,4})px$/', trim( (string) $size ), $m ) ? (int) $m[1] : 0;
		}

		/**
		 * The theme-origin palette ( slug, name, color ) as it stands now.
		 *
		 * @return array
		 */
		public static function theme_palette() {
			$m       = self::merged();
			$palette = isset( $m['settings']['color']['palette'] ) ? (array) $m['settings']['color']['palette'] : array();
			return isset( $palette['theme'] ) ? array_values( (array) $palette['theme'] ) : array();
		}

		/**
		 * A palette color's hex, followed through var:preset references once.
		 *
		 * @param string $value A color or a reference.
		 * @return string
		 */
		public static function resolve_color( $value ) {
			$value = (string) $value;
			if ( preg_match( '/^var(?::preset\|color\||\(--wp--preset--color--)([a-z0-9-]+)\)?$/', $value, $m ) ) {
				$m2 = self::merged();
				foreach ( array( 'custom', 'theme', 'default' ) as $origin ) {
					$list = isset( $m2['settings']['color']['palette'][ $origin ] ) ? (array) $m2['settings']['color']['palette'][ $origin ] : array();
					foreach ( $list as $item ) {
						if ( isset( $item['slug'], $item['color'] ) && $item['slug'] === $m[1] ) {
							return (string) $item['color'];
						}
					}
				}
			}
			return $value;
		}

		/**
		 * The fonts a block theme can use without installing anything: the theme's own and those its style variations ship
		 * ( TT5: Beiruti, Literata, Vollkorn, Platypi … ), with WordPress's font definition for each.
		 *
		 * @return array slug => array( name, family ( definition ), from theme | variation, in_use )
		 */
		public static function fonts() {
			$out    = array();
			$m      = self::merged();
			$merged = isset( $m['settings']['typography']['fontFamilies'] ) ? (array) $m['settings']['typography']['fontFamilies'] : array();
			foreach ( array( 'theme', 'custom' ) as $origin ) {
				foreach ( isset( $merged[ $origin ] ) ? (array) $merged[ $origin ] : array() as $family ) {
					if ( ! empty( $family['slug'] ) ) {
						$out[ $family['slug'] ] = array(
							'name'   => isset( $family['name'] ) ? (string) $family['name'] : (string) $family['slug'],
							'family' => $family,
							'from'   => 'theme' === $origin ? 'theme' : 'library',
							'in_use' => true,
						);
					}
				}
			}
			$dirs = array_unique( array( get_stylesheet_directory() . '/styles', get_template_directory() . '/styles' ) );
			foreach ( $dirs as $dir ) {
				if ( ! is_dir( $dir ) ) {
					continue;
				}
				$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
				foreach ( $files as $file ) {
					if ( 'json' !== strtolower( pathinfo( (string) $file, PATHINFO_EXTENSION ) ) ) {
						continue;
					}
					$json = json_decode( (string) file_get_contents( (string) $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a theme's own JSON file.
					if ( ! is_array( $json ) || empty( $json['settings']['typography']['fontFamilies'] ) ) {
						continue;
					}
					$families = (array) $json['settings']['typography']['fontFamilies'];
					$families = isset( $families['theme'] ) ? (array) $families['theme'] : $families;
					foreach ( $families as $family ) {
						if ( is_array( $family ) && ! empty( $family['slug'] ) && ! isset( $out[ $family['slug'] ] ) ) {
							$out[ $family['slug'] ] = array(
								'name'   => isset( $family['name'] ) ? (string) $family['name'] : (string) $family['slug'],
								'family' => $family,
								'from'   => 'variation',
								'in_use' => false,
							);
						}
					}
				}
			}
			return $out;
		}

		/**
		 * The body and heading fonts in use ( slugs ).
		 *
		 * @return array body, headings
		 */
		public static function fonts_in_use() {
			$m        = self::merged();
			$styles   = $m['styles'];
			$slug     = function ( $value ) {
				return preg_match( '/font-family(?:\||--)([a-z0-9-]+)/', (string) $value, $mm ) ? $mm[1] : '';
			};
			$body     = isset( $styles['typography']['fontFamily'] ) ? $slug( $styles['typography']['fontFamily'] ) : '';
			$headings = isset( $styles['elements']['heading']['typography']['fontFamily'] ) ? $slug( $styles['elements']['heading']['typography']['fontFamily'] ) : $body;
			return array(
				'body'     => $body,
				'headings' => $headings,
			);
		}

		/** What WP EasyCart made ( header_nav, pages ). */
		public static function made() {
			$made = get_option( self::OPTION, array() );
			return is_array( $made ) ? wp_parse_args(
				$made,
				array(
					'header_nav' => 0,
					'pages'      => array(),
				)
			) : array(
				'header_nav' => 0,
				'pages'      => array(),
			);
		}

		/**
		 * Remember what WP EasyCart made.
		 *
		 * @param array $made header_nav, pages.
		 */
		public static function remember( $made ) {
			update_option( self::OPTION, $made, false );
		}

		/**
		 * The pages WP EasyCart drafted, by role, as they are now ( a deleted one is left out ).
		 *
		 * @return array role => WP_Post
		 */
		public static function site_pages() {
			$out   = array();
			$posts = get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
					'meta_key'       => self::PAGE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a handful of pages.
					'posts_per_page' => 20,
					'orderby'        => 'ID',
					'order'          => 'ASC',
				)
			);
			foreach ( $posts as $post ) {
				$role = (string) get_post_meta( $post->ID, self::PAGE_META, true );
				if ( '' !== $role && ! isset( $out[ $role ] ) ) {
					$out[ $role ] = $post;
				}
			}
			return $out;
		}

		/**
		 * A block template or part customization of the active theme ( the post the Site Editor saves ), or null.
		 *
		 * @param string $post_type wp_template | wp_template_part.
		 * @param string $slug      Slug.
		 * @return WP_Post|null
		 */
		public static function theme_post( $post_type, $slug ) {
			$posts = get_posts(
				array(
					'post_type'      => $post_type,
					'name'           => $slug,
					'post_status'    => array( 'publish', 'draft', 'auto-draft' ),
					'posts_per_page' => 1,
					'no_found_rows'  => true,
					'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- one theme term.
						array(
							'taxonomy' => 'wp_theme',
							'field'    => 'name',
							'terms'    => self::stylesheet(),
						),
					),
				)
			);
			return $posts ? $posts[0] : null;
		}

		/* ---- Colors ---- */

		/**
		 * A #RRGGBB color, or ''.
		 *
		 * @param mixed $value Color.
		 * @return string
		 */
		public static function hex( $value ) {
			$value = strtoupper( trim( (string) $value ) );
			if ( preg_match( '/^#?([0-9A-F]{3})$/', $value, $m ) ) {
				$value = '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
			}
			if ( preg_match( '/^#?([0-9A-F]{6})$/', $value, $m ) ) {
				return '#' . $m[1];
			}
			return '';
		}

		/**
		 * WCAG contrast ratio of two #RRGGBB colors.
		 *
		 * @param string $a Color.
		 * @param string $b Color.
		 * @return float
		 */
		public static function contrast( $a, $b ) {
			$la = self::luminance( $a );
			$lb = self::luminance( $b );
			return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
		}

		/**
		 * The nearest shade of a color, mixed toward black in 5% steps, that reads at 4.5:1 against every color given ( 6.0.7,
		 * case study L17: the owner's caramel under the store's white button text ). '' when no shade does.
		 *
		 * @param string $hex     Color.
		 * @param array  $against Colors it must read against.
		 * @return string
		 */
		public static function readable_shade( $hex, $against ) {
			$hex = ltrim( self::hex( $hex ), '#' );
			if ( 6 !== strlen( $hex ) ) {
				return '';
			}
			for ( $step = 0; $step <= 20; $step++ ) {
				$mix = '#';
				foreach ( array( 0, 2, 4 ) as $at ) {
					$mix .= sprintf( '%02X', (int) round( hexdec( substr( $hex, $at, 2 ) ) * ( 1 - $step / 20 ) ) );
				}
				$ok = true;
				foreach ( (array) $against as $color ) {
					if ( self::contrast( $mix, $color ) < 4.5 ) {
						$ok = false;
						break;
					}
				}
				if ( $ok ) {
					return $mix;
				}
			}
			return '';
		}

		/**
		 * WCAG relative luminance of a #RRGGBB color.
		 *
		 * @param string $hex Color.
		 * @return float
		 */
		private static function luminance( $hex ) {
			$hex = ltrim( self::hex( $hex ), '#' );
			if ( 6 !== strlen( $hex ) ) {
				return 0.0;
			}
			$out = array();
			foreach ( array( 0, 2, 4 ) as $at ) {
				$c     = hexdec( substr( $hex, $at, 2 ) ) / 255;
				$out[] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			}
			return 0.2126 * $out[0] + 0.7152 * $out[1] + 0.0722 * $out[2];
		}

		/**
		 * The text color that reads best on a color: the first of the candidates at 4.5:1, else the best.
		 *
		 * @param string $on         Background.
		 * @param array  $candidates Colors.
		 * @return string
		 */
		public static function readable_on( $on, $candidates ) {
			$best  = '';
			$ratio = 0;
			foreach ( $candidates as $candidate ) {
				$candidate = self::hex( $candidate );
				if ( '' === $candidate ) {
					continue;
				}
				$r = self::contrast( $on, $candidate );
				if ( $r >= 4.5 ) {
					return $candidate;
				}
				if ( $r > $ratio ) {
					$ratio = $r;
					$best  = $candidate;
				}
			}
			return $best;
		}

		/* ---- Global styles ---- */

		/**
		 * The user's global styles post for the active theme ( made when $create ).
		 *
		 * @param bool $create Make it when missing.
		 * @return array post fields ( ID, post_content ), or array()
		 */
		public static function styles_post( $create ) {
			if ( ! self::block_theme() ) {
				return array();
			}
			$post = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme(), $create );
			return is_array( $post ) ? $post : array();
		}

		/**
		 * The user's global styles as stored ( the JSON the Site Editor saves ).
		 *
		 * @return array
		 */
		public static function user_styles() {
			$post = self::styles_post( false );
			$json = ! empty( $post['post_content'] ) ? json_decode( (string) $post['post_content'], true ) : null;
			if ( ! is_array( $json ) ) {
				$json = array();
			}
			return array_merge(
				array(
					'version'                     => 3,
					'isGlobalStylesUserThemeJSON' => true,
				),
				$json
			);
		}

		/**
		 * The user's global styles with the look applied ( nothing written ).
		 *
		 * @param array $look colors ( background, text, primary, on_primary, secondary, surface ), headings_in_primary, fonts ( body,
		 *                    headings: slugs ), widths ( content, wide ).
		 * @return array
		 */
		public static function styles_with( $look ) {
			$json = self::user_styles();
			if ( ! empty( $look['colors'] ) ) {
				$c       = $look['colors'];
				$palette = self::theme_palette();
				$slugs   = wp_list_pluck( $palette, 'slug' );
				$has     = in_array( 'base', $slugs, true ) && in_array( 'contrast', $slugs, true );
				if ( $has ) {
					foreach ( $palette as $at => $item ) {
						if ( 'base' === $item['slug'] ) {
							$palette[ $at ]['color'] = $c['background'];
						} elseif ( 'contrast' === $item['slug'] ) {
							$palette[ $at ]['color'] = $c['text'];
						}
					}
					$json['settings']['color']['palette']['theme'] = array_values( $palette );
				}
				$custom = array(
					array(
						'slug'  => 'wpec-primary',
						'name'  => __( 'Store primary', 'wp-easycart' ),
						'color' => $c['primary'],
					),
					array(
						'slug'  => 'wpec-on-primary',
						'name'  => __( 'Text on primary', 'wp-easycart' ),
						'color' => $c['on_primary'],
					),
					array(
						'slug'  => 'wpec-secondary',
						'name'  => __( 'Store secondary', 'wp-easycart' ),
						'color' => $c['secondary'],
					),
					array(
						'slug'  => 'wpec-surface',
						'name'  => __( 'Store surface', 'wp-easycart' ),
						'color' => $c['surface'],
					),
				);
				if ( ! $has ) {
					$custom[] = array(
						'slug'  => 'wpec-background',
						'name'  => __( 'Store background', 'wp-easycart' ),
						'color' => $c['background'],
					);
					$custom[] = array(
						'slug'  => 'wpec-text',
						'name'  => __( 'Store text', 'wp-easycart' ),
						'color' => $c['text'],
					);
				}
				$kept = array();
				foreach ( isset( $json['settings']['color']['palette']['custom'] ) ? (array) $json['settings']['color']['palette']['custom'] : array() as $item ) {
					if ( isset( $item['slug'] ) && 0 !== strpos( (string) $item['slug'], 'wpec-' ) ) {
						$kept[] = $item;
					}
				}
				$json['settings']['color']['palette']['custom'] = array_merge( $kept, $custom );
				$bg                                    = $has ? 'var:preset|color|base' : 'var:preset|color|wpec-background';
				$text                                  = $has ? 'var:preset|color|contrast' : 'var:preset|color|wpec-text';
				$json['styles']['color']['background'] = $bg;
				$json['styles']['color']['text']       = $text;
				$link                                  = ! empty( $c['links_in_primary'] ) ? 'var:preset|color|wpec-primary' : $text;
				$json['styles']['elements']['link']['color']['text']                          = $link;
				$json['styles']['elements']['link'][':hover']['color']['text']                = $link;
				$json['styles']['elements']['link'][':hover']['typography']['textDecoration'] = 'underline';
				$json['styles']['elements']['button']['color']['background']                  = 'var:preset|color|wpec-primary';
				$json['styles']['elements']['button']['color']['text']                        = 'var:preset|color|wpec-on-primary';
				$json['styles']['elements']['button'][':hover']['color']['background']        = 'color-mix(in srgb, var(--wp--preset--color--wpec-primary) 85%, #000)';
				$json['styles']['elements']['button'][':hover']['color']['text']              = 'var:preset|color|wpec-on-primary';
				if ( ! empty( $look['headings_in_primary'] ) ) {
					$json['styles']['elements']['heading']['color']['text'] = 'var:preset|color|wpec-primary';
				} elseif ( isset( $json['styles']['elements']['heading']['color']['text'] ) && 'var:preset|color|wpec-primary' === $json['styles']['elements']['heading']['color']['text'] ) {
					unset( $json['styles']['elements']['heading']['color']['text'] );
				}
			}
			if ( ! empty( $look['fonts'] ) ) {
				$fonts   = self::fonts();
				$current = self::merged();
				$theme   = isset( $current['settings']['typography']['fontFamilies']['theme'] ) ? array_values( (array) $current['settings']['typography']['fontFamilies']['theme'] ) : array();
				$have    = wp_list_pluck( $theme, 'slug' );
				foreach ( array( 'body', 'headings' ) as $part ) {
					$slug = isset( $look['fonts'][ $part ] ) ? (string) $look['fonts'][ $part ] : '';
					if ( '' === $slug || ! isset( $fonts[ $slug ] ) ) {
						continue;
					}
					if ( 'variation' === $fonts[ $slug ]['from'] && ! in_array( $slug, $have, true ) ) {
						$theme[] = $fonts[ $slug ]['family'];
						$have[]  = $slug;
					}
					if ( 'body' === $part ) {
						$json['styles']['typography']['fontFamily'] = 'var:preset|font-family|' . $slug;
					} else {
						$json['styles']['elements']['heading']['typography']['fontFamily'] = 'var:preset|font-family|' . $slug;
					}
				}
				if ( $theme ) {
					$json['settings']['typography']['fontFamilies']['theme'] = $theme;
				}
			}
			if ( ! empty( $look['widths'] ) ) {
				if ( ! empty( $look['widths']['content'] ) ) {
					$json['settings']['layout']['contentSize'] = (string) $look['widths']['content'];
				}
				if ( ! empty( $look['widths']['wide'] ) ) {
					$json['settings']['layout']['wideSize'] = (string) $look['widths']['wide'];
				}
			}
			return $json;
		}

		/**
		 * Save the user's global styles.
		 *
		 * @param array $json Styles.
		 * @return array|WP_Error old ( the stored content before, '' when there was no post ), new ( content ).
		 */
		public static function save_styles( $json ) {
			$before = self::styles_post( false );
			$old    = isset( $before['post_content'] ) ? (string) $before['post_content'] : '';
			$post   = self::styles_post( true );
			if ( empty( $post['ID'] ) ) {
				return new WP_Error( 'wp_easycart_site_styles', __( 'WordPress did not make the theme’s global styles.', 'wp-easycart' ) );
			}
			$content = wp_json_encode( $json );
			$saved   = wp_update_post(
				wp_slash(
					array(
						'ID'           => (int) $post['ID'],
						'post_content' => $content,
					)
				),
				true
			);
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			self::styles_changed();
			return array(
				'old' => $old,
				'new' => $content,
			);
		}

		/** Forget WordPress's cached theme data after a write. */
		public static function styles_changed() {
			if ( class_exists( 'WP_Theme_JSON_Resolver' ) ) {
				WP_Theme_JSON_Resolver::clean_cached_data();
			}
			if ( function_exists( 'wp_clean_theme_json_cache' ) ) {
				wp_clean_theme_json_cache();
			}
		}

		/* ---- Template parts, templates, menus ---- */

		/**
		 * Save a block template or part customization for the active theme.
		 *
		 * @param string $post_type wp_template | wp_template_part.
		 * @param string $slug      Slug.
		 * @param string $title     Title.
		 * @param string $content   Block markup.
		 * @param string $area      A part's area ( header, footer ).
		 * @return array|WP_Error id, old ( null when WP EasyCart made it now, else array( content, title ) )
		 */
		public static function save_theme_post( $post_type, $slug, $title, $content, $area = '' ) {
			$post = self::theme_post( $post_type, $slug );
			$old  = $post ? array(
				'content' => (string) $post->post_content,
				'title'   => (string) $post->post_title,
			) : null;
			$args = array(
				'post_type'    => $post_type,
				'post_name'    => $slug,
				'post_title'   => $title,
				'post_content' => $content,
				'post_status'  => 'publish',
			);
			if ( $post ) {
				$args['ID'] = (int) $post->ID;
				$id         = wp_update_post( wp_slash( $args ), true );
			} else {
				$id = wp_insert_post( wp_slash( $args ), true );
			}
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			wp_set_object_terms( (int) $id, self::stylesheet(), 'wp_theme' );
			if ( '' !== $area ) {
				wp_set_object_terms( (int) $id, $area, 'wp_template_part_area' );
			}
			return array(
				'id'  => (int) $id,
				'old' => $old,
			);
		}

		/**
		 * Save the header menu ( a wp_navigation post WP EasyCart keeps ).
		 *
		 * @param string $content navigation-link blocks.
		 * @return array|WP_Error id, old ( null when made now, else array( content, title ) )
		 */
		public static function save_header_nav( $content ) {
			$made = self::made();
			$post = $made['header_nav'] ? get_post( (int) $made['header_nav'] ) : null;
			$post = ( $post && 'wp_navigation' === $post->post_type && 'trash' !== $post->post_status ) ? $post : null;
			$old  = $post ? array(
				'content' => (string) $post->post_content,
				'title'   => (string) $post->post_title,
			) : null;
			$args = array(
				'post_type'    => 'wp_navigation',
				'post_title'   => __( 'Header menu', 'wp-easycart' ),
				'post_content' => $content,
				'post_status'  => 'publish',
			);
			if ( $post ) {
				$args['ID'] = (int) $post->ID;
				$id         = wp_update_post( wp_slash( $args ), true );
			} else {
				$id = wp_insert_post( wp_slash( $args ), true );
			}
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			$made['header_nav'] = (int) $id;
			self::remember( $made );
			return array(
				'id'  => (int) $id,
				'old' => $old,
			);
		}

		/**
		 * Filter page_template_hierarchy: WP EasyCart's store templates first for the Store, Cart and Account pages and for store items
		 * ( product, category and brand pages, drawn as pages by ec_force_page_type() ), once a template of that slug exists.
		 *
		 * @param array $templates Template file names.
		 * @return array
		 */
		public static function store_hierarchy( $templates ) {
			if ( ! self::block_theme() || ! is_array( $templates ) ) {
				return $templates;
			}
			global $wp;
			$item = isset( $wp->query_vars['post_type'] ) && 'ec_store' === $wp->query_vars['post_type'];
			$id   = (int) get_queried_object_id();
			$page = $id && in_array( $id, array_map( 'intval', array( get_option( 'ec_option_storepage' ), get_option( 'ec_option_cartpage' ), get_option( 'ec_option_accountpage' ) ) ), true );
			if ( ! $item && ! $page ) {
				return $templates;
			}
			$own = get_page_template_slug( $id );
			if ( '' !== (string) $own && ! $item ) {
				return $templates; // the store owner picked a template for this page.
			}
			$slug = $item ? self::ITEM_TEMPLATE : self::STORE_TEMPLATE;
			if ( ! self::theme_post( 'wp_template', $slug ) ) {
				return $templates;
			}
			array_unshift( $templates, $slug . '.php' );
			return $templates;
		}

		/**
		 * A draft Home page WP EasyCart made becomes the home page when it is published ( the store owner publishes it; nothing
		 * changes while the home page is already a page the owner chose ).
		 *
		 * @param string  $new_status New status.
		 * @param string  $old_status Old status.
		 * @param WP_Post $post Post.
		 */
		public static function page_published( $new_status, $old_status, $post ) {
			if ( 'publish' !== $new_status || 'publish' === $old_status || ! $post instanceof WP_Post || 'page' !== $post->post_type ) {
				return;
			}
			self::relink_published( $post );
			self::policy_published( $post );
			if ( 'home' !== (string) get_post_meta( $post->ID, self::PAGE_META, true ) ) {
				return;
			}
			if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) && 'publish' === get_post_status( (int) get_option( 'page_on_front' ) ) ) {
				return;
			}
			/* 6.0.7: the home page is WordPress's Settings › Reading, so only a user who may change it ( or WordPress itself publishing a
			   scheduled page, with nobody signed in ) makes the drafted Home page the home page. */
			if ( is_user_logged_in() && ! current_user_can( 'manage_options' ) ) {
				return;
			}
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', (int) $post->ID );
		}

		/**
		 * Links WP EasyCart's menus hold to a page that was a draft carry its draft address ( ?page_id= ); once the page is published
		 * they get its own ( 6.0.7, case study L33: the header and footer kept the draft address, answered through a redirect, until
		 * the menu was set again ). Only the header menu and the footer part WP EasyCart wrote.
		 *
		 * @param WP_Post $post Page just published.
		 */
		private static function relink_published( $post ) {
			$url   = (string) get_permalink( $post );
			$made  = self::made();
			$posts = array();
			if ( $made['header_nav'] ) {
				$posts[] = get_post( (int) $made['header_nav'] );
			}
			$posts[] = self::theme_post( 'wp_template_part', 'footer' );
			foreach ( array_filter( $posts ) as $holder ) {
				if ( false === strpos( (string) $holder->post_content, '"id":' . (int) $post->ID ) ) {
					continue;
				}
				$changed = false;
				$blocks  = self::relink_blocks( parse_blocks( (string) $holder->post_content ), (int) $post->ID, $url, $changed );
				if ( $changed ) {
					wp_update_post(
						array(
							'ID'           => (int) $holder->ID,
							'post_content' => serialize_blocks( $blocks ),
						)
					);
				}
			}
		}

		/**
		 * Navigation links to one post get its address ( relink_published() ).
		 *
		 * @param array  $blocks  Parsed blocks.
		 * @param int    $id      Post.
		 * @param string $url     Its address.
		 * @param bool   $changed Set when a link changed.
		 * @return array
		 */
		private static function relink_blocks( $blocks, $id, $url, &$changed ) {
			foreach ( $blocks as $at => $block ) {
				if ( 'core/navigation-link' === $block['blockName'] && isset( $block['attrs']['id'] ) && (int) $block['attrs']['id'] === $id && ( ! isset( $block['attrs']['url'] ) || $block['attrs']['url'] !== $url ) ) {
					$blocks[ $at ]['attrs']['url'] = $url;
					$changed                       = true;
				}
				if ( ! empty( $block['innerBlocks'] ) ) {
					$blocks[ $at ]['innerBlocks'] = self::relink_blocks( $block['innerBlocks'], $id, $url, $changed );
				}
			}
			return $blocks;
		}

		/**
		 * A terms, privacy or returns draft WP EasyCart made ( meta _wp_easycart_policy ) becomes the store's page for it when the store
		 * owner publishes it, while the store has none: checkout's terms box and policy links then point at it. A page the store already
		 * links is never replaced.
		 *
		 * @param WP_Post $post Page just published.
		 */
		private static function policy_published( $post ) {
			$type = (string) get_post_meta( $post->ID, '_wp_easycart_policy', true );
			if ( '' === $type ) {
				return;
			}
			$set = function ( $url ) {
				return class_exists( 'wp_easycart_checkout_policies' ) ? wp_easycart_checkout_policies::link_set( $url ) : '' !== trim( (string) $url );
			};
			if ( 'terms' === $type && ! $set( get_option( 'ec_option_terms_link', '' ) ) ) {
				update_option( 'ec_option_terms_link', get_permalink( $post ) );
			} elseif ( 'privacy' === $type && ! $set( get_option( 'ec_option_privacy_link', '' ) ) ) {
				$wp_page = (int) get_option( 'wp_page_for_privacy_policy', 0 );
				if ( ! $wp_page || 'publish' !== get_post_status( $wp_page ) ) {
					update_option( 'wp_page_for_privacy_policy', (int) $post->ID );
				}
				update_option( 'ec_option_privacy_link', get_permalink( $post ) );
			} elseif ( 'returns' === $type && ! (int) get_option( 'ec_option_returns_page', 0 ) ) {
				update_option( 'ec_option_returns_page', (int) $post->ID );
			}
		}

		/**
		 * The cart icon without an icon font ( [ec_cart_icon cart_icon="wpec-cart"], the header WP EasyCart builds ).
		 *
		 * @param string $html Icon markup.
		 * @param string $icon Icon class.
		 * @return string
		 */
		public static function cart_icon_html( $html, $icon ) {
			if ( self::CART_ICON !== (string) $icon ) {
				return $html;
			}
			return '<svg class="wpec-cart-svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M6 7h12l-1 13H7L6 7z"/><path d="M9 7V5a3 3 0 0 1 6 0v2"/></svg><span class="screen-reader-text">' . esc_html__( 'Cart', 'wp-easycart' ) . '</span>';
		}

		/* ---- Undo ---- */

		/**
		 * Put the global styles back ( filter wp_easycart_settings_history_undo_site_styles ), only while they still hold what was written.
		 *
		 * @param true|WP_Error $result Result so far.
		 * @param object        $row    History row.
		 * @return true|WP_Error
		 */
		public static function undo_styles( $result, $row ) {
			if ( 'site:styles:' . self::stylesheet() !== (string) $row->setting_key ) {
				return new WP_Error( 'theme', __( 'Another theme is active now.', 'wp-easycart' ) );
			}
			$old  = self::history_value( $row->old_value );
			$new  = self::history_value( $row->new_value );
			$post = self::styles_post( false );
			if ( empty( $post['ID'] ) || md5( (string) $post['post_content'] ) !== (string) $new ) {
				return new WP_Error( 'changed', __( 'It was changed again since.', 'wp-easycart' ) );
			}
			$content = '' !== (string) $old ? (string) $old : wp_json_encode(
				array(
					'version'                     => 3,
					'isGlobalStylesUserThemeJSON' => true,
				)
			);
			$saved   = wp_update_post(
				wp_slash(
					array(
						'ID'           => (int) $post['ID'],
						'post_content' => $content,
					)
				),
				true
			);
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			self::styles_changed();
			return true;
		}

		/**
		 * Put a template, part, menu or drafted page back ( filter wp_easycart_settings_history_undo_site_post ): its content as it
		 * was, or, when WP EasyCart made it, gone ( a template or part to the theme's own; a page, only while still an untouched
		 * draft, to the trash ). Only while it still holds what was written.
		 *
		 * @param true|WP_Error $result Result so far.
		 * @param object        $row    History row.
		 * @return true|WP_Error
		 */
		public static function undo_post( $result, $row ) {
			if ( ! preg_match( '/^site:post:(\d+)$/', (string) $row->setting_key, $m ) ) {
				return $result;
			}
			$post = get_post( (int) $m[1] );
			if ( ! $post || 'trash' === $post->post_status ) {
				return new WP_Error( 'gone', __( 'It was deleted.', 'wp-easycart' ) );
			}
			$old = self::history_value( $row->old_value );
			$new = (string) self::history_value( $row->new_value );
			if ( is_array( $old ) && ! empty( $old['description_only'] ) ) {
				// Only the description was written ( the store page ): its content is the store owner's.
				self::put_description( (int) $post->ID, isset( $old['description'] ) ? $old['description'] : '' );
				return true;
			}
			if ( md5( (string) $post->post_content ) !== $new ) {
				return new WP_Error( 'changed', __( 'It was changed again since.', 'wp-easycart' ) );
			}
			if ( is_array( $old ) && array_key_exists( 'description', $old ) ) {
				self::put_description( (int) $post->ID, $old['description'] );
			}
			if ( is_array( $old ) && isset( $old['content'] ) ) {
				$saved = wp_update_post(
					wp_slash(
						array(
							'ID'           => (int) $post->ID,
							'post_content' => (string) $old['content'],
							'post_title'   => isset( $old['title'] ) ? (string) $old['title'] : $post->post_title,
						)
					),
					true
				);
				return is_wp_error( $saved ) ? $saved : true;
			}
			if ( 'page' === $post->post_type ) {
				if ( 'draft' !== $post->post_status ) {
					return new WP_Error( 'published', __( 'The store owner published it, so it stays.', 'wp-easycart' ) );
				}
				return wp_trash_post( (int) $post->ID ) ? true : new WP_Error( 'trash', __( 'WordPress did not move it to the trash.', 'wp-easycart' ) );
			}
			if ( 'wp_navigation' === $post->post_type ) {
				$made = self::made();
				if ( (int) $made['header_nav'] === (int) $post->ID ) {
					$made['header_nav'] = 0;
					self::remember( $made );
				}
			}
			return wp_delete_post( (int) $post->ID, true ) ? true : new WP_Error( 'delete', __( 'WordPress did not remove it.', 'wp-easycart' ) );
		}

		/**
		 * A history value as stored ( {"v": …} ).
		 *
		 * @param string|null $raw Stored.
		 * @return mixed
		 */
		private static function history_value( $raw ) {
			$value = json_decode( (string) $raw, true );
			return is_array( $value ) && array_key_exists( 'v', $value ) ? $value['v'] : null;
		}

		/* ---- Blocks ---- */

		/**
		 * A block's serialized markup.
		 *
		 * @param string      $name  Block name without core/.
		 * @param array       $attrs Attributes.
		 * @param string|null $inner Inner HTML and blocks, or null for a self-closing block.
		 * @return string
		 */
		public static function block( $name, $attrs = array(), $inner = null ) {
			$json = $attrs ? ' ' . serialize_block_attributes( $attrs ) : '';
			if ( null === $inner ) {
				return '<!-- wp:' . $name . $json . ' /-->';
			}
			return '<!-- wp:' . $name . $json . " -->\n" . $inner . "\n<!-- /wp:" . $name . ' -->';
		}

		/**
		 * A heading block.
		 *
		 * @param string $text  Words.
		 * @param int    $level 1–6.
		 * @param string $align '' | center.
		 * @return string
		 */
		public static function heading( $text, $level = 2, $align = '' ) {
			$attrs = array();
			if ( 2 !== $level ) {
				$attrs['level'] = $level;
			}
			$class = 'wp-block-heading';
			if ( 'center' === $align ) {
				$attrs['textAlign'] = 'center';
				$class             .= ' has-text-align-center';
			}
			return self::block( 'heading', $attrs, '<h' . $level . ' class="' . $class . '">' . esc_html( $text ) . '</h' . $level . '>' );
		}

		/**
		 * A paragraph block ( plain words, or simple HTML already escaped ).
		 *
		 * @param string $html  Escaped HTML.
		 * @param string $align '' | center.
		 * @return string
		 */
		public static function paragraph( $html, $align = '' ) {
			if ( 'center' === $align ) {
				return self::block( 'paragraph', array( 'align' => 'center' ), '<p class="has-text-align-center">' . $html . '</p>' );
			}
			return self::block( 'paragraph', array(), '<p>' . $html . '</p>' );
		}

		/**
		 * A buttons block with one button.
		 *
		 * @param string $label   Words.
		 * @param string $url     Link.
		 * @param string $justify left | center.
		 * @return string
		 */
		public static function button( $label, $url, $justify = 'left' ) {
			$button = self::block( 'button', array(), '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></div>' );
			$attrs  = 'center' === $justify ? array(
				'layout' => array(
					'type'           => 'flex',
					'justifyContent' => 'center',
				),
			) : array();
			return self::block( 'buttons', $attrs, '<div class="wp-block-buttons">' . "\n" . $button . "\n" . '</div>' );
		}

		/**
		 * An image block from the media library.
		 *
		 * @param int    $id    Attachment.
		 * @param string $ratio Aspect ratio ( '', 1, 4/3, 3/2 ).
		 * @return string
		 */
		public static function image( $id, $ratio = '' ) {
			$url = wp_get_attachment_image_url( (int) $id, 'large' );
			if ( ! $url ) {
				return '';
			}
			$alt   = (string) get_post_meta( (int) $id, '_wp_attachment_image_alt', true );
			$attrs = array(
				'id'              => (int) $id,
				'sizeSlug'        => 'large',
				'linkDestination' => 'none',
			);
			$style = '';
			if ( '' !== $ratio ) {
				$attrs = array(
					'id'              => (int) $id,
					'aspectRatio'     => $ratio,
					'scale'           => 'cover',
					'sizeSlug'        => 'large',
					'linkDestination' => 'none',
				);
				$style = ' style="aspect-ratio:' . esc_attr( $ratio ) . ';object-fit:cover"';
			}
			return self::block( 'image', $attrs, '<figure class="wp-block-image size-large"><img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '" class="wp-image-' . (int) $id . '"' . $style . '/></figure>' );
		}

		/**
		 * A group block ( constrained, or aligned wide / full with a background ).
		 *
		 * @param string $inner Blocks.
		 * @param array  $args  align ( '' | wide | full ), background ( palette slug ), text ( palette slug ), padding ( spacing preset
		 *                      such as 60 ), layout ( constrained | default ).
		 * @return string
		 */
		public static function group( $inner, $args = array() ) {
			$args    = wp_parse_args(
				$args,
				array(
					'align'      => '',
					'background' => '',
					'text'       => '',
					'padding'    => '',
					'layout'     => 'constrained',
				)
			);
			$attrs   = array();
			$classes = array( 'wp-block-group' );
			$styles  = '';
			if ( '' !== $args['align'] ) {
				$attrs['align'] = $args['align'];
				$classes[]      = 'align' . $args['align'];
			}
			if ( '' !== $args['padding'] ) {
				$pad                       = 'var:preset|spacing|' . $args['padding'];
				$attrs['style']['spacing'] = array(
					'padding' => array(
						'top'    => $pad,
						'bottom' => $pad,
					),
				);
				$styles                    = 'padding-top:var(--wp--preset--spacing--' . $args['padding'] . ');padding-bottom:var(--wp--preset--spacing--' . $args['padding'] . ')';
			}
			if ( '' !== $args['text'] ) {
				// On a colored section, links and headings take its text color ( headings in the primary color would vanish on the
				// primary ), and buttons swap: the text color behind, the section color for their words.
				$attrs['style']['elements']['link']['color']['text']    = 'var:preset|color|' . $args['text'];
				$attrs['style']['elements']['heading']['color']['text'] = 'var:preset|color|' . $args['text'];
				if ( '' !== $args['background'] ) {
					$attrs['style']['elements']['button']['color'] = array(
						'background' => 'var:preset|color|' . $args['text'],
						'text'       => 'var:preset|color|' . $args['background'],
					);
				}
			}
			if ( '' !== $args['background'] ) {
				$attrs['backgroundColor'] = $args['background'];
			}
			if ( '' !== $args['text'] ) {
				$attrs['textColor'] = $args['text'];
				$classes[]          = 'has-' . $args['text'] . '-color';
			}
			if ( '' !== $args['background'] ) {
				$classes[] = 'has-' . $args['background'] . '-background-color';
			}
			if ( '' !== $args['text'] ) {
				$classes[] = 'has-text-color';
			}
			if ( '' !== $args['background'] ) {
				$classes[] = 'has-background';
			}
			if ( '' !== $args['text'] ) {
				$classes[] = 'has-link-color';
			}
			$attrs['layout'] = array( 'type' => $args['layout'] );
			return self::block( 'group', $attrs, '<div class="' . implode( ' ', $classes ) . '"' . ( '' !== $styles ? ' style="' . $styles . '"' : '' ) . '>' . "\n" . $inner . "\n" . '</div>' );
		}

		/**
		 * Columns of blocks.
		 *
		 * @param array  $columns Each column's blocks.
		 * @param string $align   '' | wide.
		 * @return string
		 */
		public static function columns( $columns, $align = 'wide' ) {
			$inner = array();
			foreach ( $columns as $column ) {
				$inner[] = self::block( 'column', array(), '<div class="wp-block-column">' . "\n" . $column . "\n" . '</div>' );
			}
			$attrs = '' !== $align ? array( 'align' => $align ) : array();
			return self::block( 'columns', $attrs, '<div class="wp-block-columns' . ( '' !== $align ? ' align' . $align : '' ) . '">' . "\n" . implode( "\n", $inner ) . "\n" . '</div>' );
		}

		/**
		 * A cover block with a photo from the media library.
		 *
		 * @param int    $id    Attachment.
		 * @param string $inner Blocks inside.
		 * @param int    $dim   Overlay 0–100.
		 * @return string
		 */
		public static function cover( $id, $inner, $dim = 40 ) {
			$url = wp_get_attachment_image_url( (int) $id, 'full' );
			if ( ! $url ) {
				return self::group(
					$inner,
					array(
						'align'      => 'full',
						'background' => 'wpec-primary',
						'text'       => 'wpec-on-primary',
						'padding'    => '80',
					)
				);
			}
			$alt   = (string) get_post_meta( (int) $id, '_wp_attachment_image_alt', true );
			$dim   = max( 0, min( 100, (int) round( $dim / 10 ) * 10 ) );
			$attrs = array(
				'url'                => $url,
				'id'                 => (int) $id,
				'alt'                => $alt,
				'dimRatio'           => $dim,
				'overlayColor'       => 'contrast',
				'isUserOverlayColor' => true,
				'minHeight'          => 560,
				'minHeightUnit'      => 'px',
				'align'              => 'full',
				'layout'             => array( 'type' => 'constrained' ),
			);
			$html  = '<div class="wp-block-cover alignfull" style="min-height:560px"><span aria-hidden="true" class="wp-block-cover__background has-contrast-background-color has-background-dim-' . $dim . ' has-background-dim"></span><img class="wp-block-cover__image-background wp-image-' . (int) $id . '" alt="' . esc_attr( $alt ) . '" src="' . esc_url( $url ) . '" data-object-fit="cover"/><div class="wp-block-cover__inner-container">' . "\n" . $inner . "\n" . '</div></div>';
			return self::block( 'cover', $attrs, $html );
		}

		/**
		 * A shortcode block.
		 *
		 * @param string $shortcode The shortcode.
		 * @return string
		 */
		public static function shortcode( $shortcode ) {
			return self::block( 'shortcode', array(), $shortcode );
		}

		/**
		 * A custom HTML block: WordPress prints it as it is ( a shortcode inside is run, never wrapped in a paragraph ).
		 *
		 * @param string $html HTML.
		 * @return string
		 */
		public static function html( $html ) {
			return self::block( 'html', array(), $html );
		}

		/**
		 * A details block ( an FAQ entry ).
		 *
		 * @param string $question Question.
		 * @param string $answer   Answer ( plain words ).
		 * @return string
		 */
		public static function details( $question, $answer ) {
			return self::block( 'details', array(), '<details class="wp-block-details"><summary>' . esc_html( $question ) . '</summary>' . self::paragraph( esc_html( $answer ) ) . '</details>' );
		}

		/**
		 * A navigation link block.
		 *
		 * @param string $label Words.
		 * @param string $url   Link.
		 * @param int    $id    Post linked to ( a draft is hidden until published ), or 0.
		 * @param string $type  Its post type.
		 * @return string
		 */
		public static function nav_link( $label, $url, $id = 0, $type = 'page' ) {
			$attrs = array(
				'label' => $label,
				'url'   => $url,
			);
			if ( $id ) {
				$attrs['type'] = $type;
				$attrs['id']   = (int) $id;
				$attrs['kind'] = 'post-type';
			} else {
				$attrs['kind'] = 'custom';
			}
			return self::block( 'navigation-link', $attrs );
		}
	}

	wp_easycart_site_look::init();

endif;
