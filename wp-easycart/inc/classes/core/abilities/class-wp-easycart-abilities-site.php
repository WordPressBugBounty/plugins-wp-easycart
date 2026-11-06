<?php
/**
 * WP EasyCart — the site-look abilities for AI assistants ( 6.0.7, the AI store makeover's D1:
 * https://claude.ai/artifact/1vvvHarkMHHENyhbfh4KTw ): read how the site looks, then preview and apply its colors, fonts, widths,
 * title, logo and icon; draft its Home, About, Contact and FAQ pages; set its header menu and footer. wp_easycart_site_look does the
 * writing the way the Site Editor does; every change is previewed with a plan_id, listed in Recent changes and undone there. Never a
 * theme or plugin installed or switched, a theme file edited, custom CSS, or a page published: the store owner publishes.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_abilities_site' ) ) :

	/**
	 * The site-look abilities.
	 */
	class wp_easycart_abilities_site {

		/** Narrowest and widest content width accepted ( px ). */
		const MIN_WIDTH = 480;
		const MAX_WIDTH = 2000;

		/**
		 * The definitions ( see wp_easycart_abilities::definitions() ).
		 *
		 * @return array
		 */
		public static function definitions() {
			$caps     = array( 'wpec_settings' );
			$plan_id  = array(
				'plan_id' => array(
					'type'        => 'string',
					'description' => 'The plan_id the preview answered.',
				),
			);
			$color    = array(
				'type'        => 'string',
				'description' => 'A color as #RRGGBB.',
			);
			$describe = array(
				'type'        => 'string',
				'description' => 'What search engines show under the page\'s title: one sentence, 155 characters at most ( made from the page\'s words when left out ).',
			);
			$link     = array(
				'type'       => 'object',
				'properties' => array(
					'label'      => array( 'type' => 'string' ),
					'page'       => array(
						'type'        => 'string',
						'description' => 'A page by role: store, cart, account, home, about, contact, faq, terms, privacy, returns.',
					),
					'page_id'    => array( 'type' => 'integer' ),
					'product_id' => array(
						'type'        => 'integer',
						'description' => 'A product\'s own page ( hidden until the product is on ).',
					),
					'url'        => array( 'type' => 'string' ),
				),
				'required'   => array( 'label' ),
			);
			return array(
				'get-site-look'      => array(
					'label'       => __( 'Get the site’s look', 'wp-easycart' ),
					'description' => 'How the whole WordPress site looks, beyond the store: the theme and whether it is a block theme ( only a block theme\'s colors, fonts and widths can be changed ), the content and wide widths ( a narrow content width squeezes the store ), the colors of the background, text, links, buttons and headings, the body and heading fonts and the fonts available without installing anything, the site title, tagline, logo and icon, what the home page shows, the pages ( store, cart, account, policies and the pages WP EasyCart drafted ), the header menu and footer, and whether the store pages use the wide store template. Start here before preview-site-look, preview-site-pages and preview-site-menu.',
					'category'    => 'wp-easycart-site',
					'caps'        => $caps,
					'callback'    => array( __CLASS__, 'get_look' ),
				),
				'preview-site-look'  => array(
					'label'       => __( 'Preview the site’s look', 'wp-easycart' ),
					'description' => 'Preview changes to the whole site\'s look before making them: colors ( background, text, a primary color for buttons, links and headings, a secondary color and a soft surface color; every pair is checked for readable contrast and a primary too light or dark for its text is refused ), the body and heading fonts ( slugs from get-site-look; at most two typefaces ), the content and wide widths ( such as 960px and 1340px ), whether the store, cart, account and product pages use the wide width ( on by default when the content width is narrow ), the site title and tagline, the logo and site icon ( media library ids from find-media; the icon square, 512px or more ), and whether the store\'s own colors follow. Answers each change from and to, the contrast checks, anything refused, and a plan_id for apply-site-look. Block themes only, except title, tagline, logo and icon.',
					'category'    => 'wp-easycart-site',
					'kind'        => 'preview',
					'caps'        => $caps,
					'wp_caps'     => array( 'edit_theme_options' ), /* 6.0.7: what WordPress itself asks for this change */
					'input'       => array(
						'colors'              => array(
							'type'       => 'object',
							'properties' => array(
								'background' => $color,
								'text'       => $color,
								'primary'    => $color,
								'secondary'  => $color,
								'surface'    => $color,
							),
						),
						'links_in_primary'    => array(
							'type'        => 'boolean',
							'description' => 'Links in the primary color ( default true when it reads well on the background ).',
						),
						'headings_in_primary' => array(
							'type'        => 'boolean',
							'description' => 'Headings in the primary color ( default true when it reads well on the background ).',
						),
						'fonts'               => array(
							'type'       => 'object',
							'properties' => array(
								'body'     => array( 'type' => 'string' ),
								'headings' => array( 'type' => 'string' ),
							),
						),
						'content_width'       => array(
							'type'        => array( 'string', 'integer' ),
							'description' => 'Width of the text column, such as 960px.',
						),
						'wide_width'          => array(
							'type'        => array( 'string', 'integer' ),
							'description' => 'Width of wide sections, such as 1340px.',
						),
						'store_pages_wide'    => array(
							'type'        => 'boolean',
							'description' => 'The store, cart, account and product pages at the wide width.',
						),
						'store_colors'        => array(
							'type'        => 'boolean',
							'description' => 'The store\'s own buttons, links and highlights follow the primary and secondary colors ( default true; the secondary is checked behind the store\'s white button text and as link text, and a darker shade is used when it doesn\'t read ).',
						),
						'match_theme'         => array(
							'type'        => 'boolean',
							'description' => 'The store follows the site\'s look ( Settings › Design › Match my theme: product cards, prices, titles, labels and checkout in the site\'s colors and fonts; default true ). The preview\'s store part says how a card\'s price, a sale price and a button read.',
						),
						'title'               => array( 'type' => 'string' ),
						'tagline'             => array( 'type' => 'string' ),
						'logo_id'             => array(
							'type'        => 'integer',
							'description' => 'A media library image for the logo; 0 takes it off.',
						),
						'icon_id'             => array(
							'type'        => 'integer',
							'description' => 'A square media library image for the browser tab and phone home screen; 0 takes it off.',
						),
					),
					'callback'    => array( __CLASS__, 'preview_look' ),
				),
				'apply-site-look'    => array(
					'label'       => __( 'Apply the site’s look', 'wp-easycart' ),
					'description' => 'Make the changes a preview-site-look answer listed, by its plan_id ( 30 minutes ). They are the theme\'s global styles, as the Site Editor saves them; Recent changes lists them and undo-change puts them back.',
					'category'    => 'wp-easycart-site',
					'kind'        => 'change',
					'caps'        => $caps,
					'wp_caps'     => array( 'edit_theme_options' ), /* 6.0.7: what WordPress itself asks for this change */
					'input'       => $plan_id,
					'required'    => array( 'plan_id' ),
					'callback'    => array( __CLASS__, 'apply_look' ),
				),
				'preview-site-pages' => array(
					'label'       => __( 'Preview site pages', 'wp-easycart' ),
					'description' => 'Preview the pages a small business site needs, written from what the store owner tells you and drafted as WordPress pages: home ( a photo with a one-line promise and a shop button, featured products from the store, the owner\'s short story, how to get the products such as shipping and pickup, a closing line ), about ( a photo and the story ), contact ( email, phone, where and when ) and faq ( questions and answers ). Photos are media library ids. Answers each page\'s sections and a plan_id for create-site-pages. Pages are drafts until the store owner publishes them; a published Home page becomes the site\'s home page.',
					'category'    => 'wp-easycart-site',
					'kind'        => 'preview',
					'caps'        => $caps,
					'wp_caps'     => array( 'edit_pages' ), /* 6.0.7: what WordPress itself asks for this change */
					'input'       => array(
						'home'              => array(
							'type'       => 'object',
							'properties' => array(
								'headline'             => array( 'type' => 'string' ),
								'text'                 => array( 'type' => 'string' ),
								'button_label'         => array( 'type' => 'string' ),
								'image_id'             => array( 'type' => 'integer' ),
								'featured_title'       => array( 'type' => 'string' ),
								'featured_product_ids' => array(
									'type'  => 'array',
									'items' => array( 'type' => 'integer' ),
								),
								'story_title'          => array( 'type' => 'string' ),
								'story_text'           => array( 'type' => 'string' ),
								'story_image_id'       => array( 'type' => 'integer' ),
								'ways_title'           => array( 'type' => 'string' ),
								'ways'                 => array(
									'type'  => 'array',
									'items' => array(
										'type'       => 'object',
										'properties' => array(
											'title' => array( 'type' => 'string' ),
											'text'  => array( 'type' => 'string' ),
										),
									),
								),
								'closing_title'        => array( 'type' => 'string' ),
								'closing_text'         => array( 'type' => 'string' ),
								'description'          => $describe,
							),
						),
						'about'             => array(
							'type'       => 'object',
							'properties' => array(
								'title'       => array( 'type' => 'string' ),
								'image_id'    => array( 'type' => 'integer' ),
								'paragraphs'  => array(
									'type'  => 'array',
									'items' => array( 'type' => 'string' ),
								),
								'description' => $describe,
							),
						),
						'contact'           => array(
							'type'       => 'object',
							'properties' => array(
								'title'       => array( 'type' => 'string' ),
								'intro'       => array( 'type' => 'string' ),
								'email'       => array( 'type' => 'string' ),
								'phone'       => array( 'type' => 'string' ),
								'address'     => array( 'type' => 'string' ),
								'hours'       => array(
									'type'        => 'string',
									'description' => 'Opening hours as words, or "store" ( "store:restaurant", "store:retail" ) to show the store schedule\'s hours, which then follow every change to them ( [ec_store_hours] ).',
								),
								'description' => $describe,
							),
						),
						'faq'               => array(
							'type'       => 'object',
							'properties' => array(
								'title'       => array( 'type' => 'string' ),
								'items'       => array(
									'type'  => 'array',
									'items' => array(
										'type'       => 'object',
										'properties' => array(
											'question' => array( 'type' => 'string' ),
											'answer'   => array( 'type' => 'string' ),
										),
									),
								),
								'description' => $describe,
							),
						),
						'store_description' => array(
							'type'        => 'string',
							'description' => 'The store page\'s description for search engines ( one sentence, 155 characters at most ).',
						),
					),
					'callback'    => array( __CLASS__, 'preview_pages' ),
				),
				'create-site-pages'  => array(
					'label'       => __( 'Create site pages', 'wp-easycart' ),
					'description' => 'Draft the pages a preview-site-pages answer listed, by its plan_id. A page WP EasyCart drafted before is rewritten while it is still a draft. They are never published: the store owner reads them and publishes them ( links in the answer ). Recent changes lists them and undo-change moves an untouched draft to the trash.',
					'category'    => 'wp-easycart-site',
					'kind'        => 'change',
					'caps'        => $caps,
					'wp_caps'     => array( 'edit_pages' ), /* 6.0.7: what WordPress itself asks for this change */
					'input'       => $plan_id,
					'required'    => array( 'plan_id' ),
					'callback'    => array( __CLASS__, 'create_pages' ),
				),
				'preview-site-menu'  => array(
					'label'       => __( 'Preview the menu and footer', 'wp-easycart' ),
					'description' => 'Preview the site\'s header menu ( links in order: pages by role such as store, about, contact, faq, a product\'s page, or a web address; and the cart icon with its count ) and its footer ( columns, each a title with lines of text and links, and a line at the bottom such as the copyright ). Links to draft pages or products stay hidden until they are published. Leave a part out to keep it as it is. Answers both and a plan_id for set-site-menu. Block themes only.',
					'category'    => 'wp-easycart-site',
					'kind'        => 'preview',
					'caps'        => $caps,
					'wp_caps'     => array( 'edit_theme_options' ), /* 6.0.7: what WordPress itself asks for this change */
					'input'       => array(
						'header' => array(
							'type'       => 'object',
							'properties' => array(
								'items'     => array(
									'type'  => 'array',
									'items' => $link,
								),
								'cart_icon' => array(
									'type'        => 'boolean',
									'description' => 'The cart icon with its count ( default true ).',
								),
								'notice'    => array(
									'type'        => 'string',
									'description' => 'A thin bar above the header on every page, such as "Free shipping on orders over $50"; empty takes it off.',
								),
							),
						),
						'footer' => array(
							'type'       => 'object',
							'properties' => array(
								'columns' => array(
									'type'  => 'array',
									'items' => array(
										'type'       => 'object',
										'properties' => array(
											'title' => array( 'type' => 'string' ),
											'lines' => array(
												'type'  => 'array',
												'items' => array( 'type' => 'string' ),
											),
											'links' => array(
												'type'  => 'array',
												'items' => $link,
											),
										),
									),
								),
								'bottom'  => array( 'type' => 'string' ),
							),
						),
					),
					'callback'    => array( __CLASS__, 'preview_menu' ),
				),
				'update-media'       => array(
					'label'       => __( 'Describe photos', 'wp-easycart' ),
					'description' => 'Write the alt text ( what a screen reader says and search engines read: what the photo shows, in a short sentence ), title and caption of photos already in the media library, up to 50 at a time ( ids from find-media ). Leave a field out to keep it. Recent changes lists each and undo-change puts it back.',
					'category'    => 'wp-easycart-catalog',
					'kind'        => 'change',
					'caps'        => array( 'wpec_products', 'upload_files' ),
					'input'       => array(
						'photos' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'      => array( 'type' => 'integer' ),
									'alt'     => array( 'type' => 'string' ),
									'title'   => array( 'type' => 'string' ),
									'caption' => array( 'type' => 'string' ),
								),
								'required'   => array( 'id' ),
							),
						),
					),
					'required'    => array( 'photos' ),
					'callback'    => array( __CLASS__, 'update_media' ),
				),
				'publish-site-page'  => array(
					'label'       => __( 'Publish a page', 'wp-easycart' ),
					'description' => 'Publish a draft page: one create-site-pages or create-policy-page drafted, or another draft the store owner names by its id. Only after the store owner says yes in the chat. A Home page becomes the front page, and a terms, privacy or returns page is linked at checkout, as when the owner publishes it. It never unpublishes or deletes a page; the owner switches a page back to draft in the editor.',
					'category'    => 'wp-easycart-site',
					'kind'        => 'change',
					'ask'         => true,
					'caps'        => $caps,
					'input'       => array(
						'page_id' => array( 'type' => 'integer' ),
					),
					'required'    => array( 'page_id' ),
					'callback'    => array( __CLASS__, 'publish_page' ),
				),
				'preview-site-page-changes' => array(
					'label'       => __( 'Preview changes to a page', 'wp-easycart' ),
					'description' => 'Check changes to one page, published or a draft: words replaced where they appear ( each find must be in the page\'s text exactly, as many times as it says, default once ), and its description for search engines ( while no SEO plugin is active ). Words inside a link, a button or a heading are replaced too; HTML and blocks are never written, so a page keeps its layout. Answers each change with the words around it, and a plan_id for update-site-page. For opening hours, a page can show [ec_store_hours] ( create-site-pages contact.hours "store" ) so they update themselves.',
					'category'    => 'wp-easycart-site',
					'kind'        => 'preview',
					'caps'        => $caps,
					'input'       => array(
						'page_id'     => array( 'type' => 'integer' ),
						'replace'     => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'find'  => array( 'type' => 'string' ),
									'with'  => array( 'type' => 'string' ),
									'times' => array(
										'type'        => 'integer',
										'description' => 'How many times the words are on the page ( default 1 ); a different count is refused.',
									),
								),
								'required'   => array( 'find', 'with' ),
							),
						),
						'description' => $describe,
					),
					'required'    => array( 'page_id' ),
					'callback'    => array( __CLASS__, 'preview_page_changes' ),
				),
				'update-site-page'   => array(
					'label'       => __( 'Change a page', 'wp-easycart' ),
					'description' => 'Make the changes a preview-site-page-changes plan_id holds; show the store owner the preview first. WordPress keeps a revision of the page as it was, Recent changes lists the change and undo-change puts the page back while nothing changed it since.',
					'category'    => 'wp-easycart-site',
					'kind'        => 'change',
					'ask'         => true,
					'caps'        => $caps,
					'input'       => $plan_id,
					'required'    => array( 'plan_id' ),
					'callback'    => array( __CLASS__, 'update_page' ),
				),
				'set-site-menu'      => array(
					'label'       => __( 'Set the menu and footer', 'wp-easycart' ),
					'description' => 'Make the header menu and footer a preview-site-menu answer listed, by its plan_id. They are the theme\'s header and footer, as the Site Editor saves them; Recent changes lists them and undo-change puts the theme\'s own back.',
					'category'    => 'wp-easycart-site',
					'kind'        => 'change',
					'caps'        => $caps,
					'wp_caps'     => array( 'edit_theme_options' ), /* 6.0.7: what WordPress itself asks for this change */
					'input'       => $plan_id,
					'required'    => array( 'plan_id' ),
					'callback'    => array( __CLASS__, 'set_menu' ),
				),
				'get-store-css'      => array(
					'label'       => __( 'Get the store’s own CSS', 'wp-easycart' ),
					'description' => 'The store\'s Custom CSS ( Settings › Design ) in its named parts ( such as "cards" or "checkout titles" ) and the rest the store owner wrote, whether Match my theme is on and what it takes from the theme, and the store\'s main classes with what each is, so CSS can be written without the plugin\'s source. Turn Match my theme on before writing CSS for colors and fonts: it may need none.',
					'category'    => 'wp-easycart-site',
					'caps'        => $caps,
					'callback'    => array( __CLASS__, 'get_store_css' ),
				),
				'update-store-css'   => array(
					'label'       => __( 'Change a part of the store’s CSS', 'wp-easycart' ),
					'description' => 'Add, replace or take out one named part of the store\'s Custom CSS ( Settings › Design ); the rest stays as it is. Checked first: braces that pair up, no style or script tags, url() only for files on this site, no @import. Show the store owner the CSS first. Recent changes lists it and undo-change puts the CSS back.',
					'category'    => 'wp-easycart-site',
					'kind'        => 'change',
					'ask'         => true,
					'caps'        => $caps,
					'input'       => array(
						'part' => array(
							'type'        => 'string',
							'description' => 'The part\'s name, such as "cards" ( letters, numbers, spaces, - and _ ).',
						),
						'css'  => array(
							'type'        => 'string',
							'description' => 'Its CSS; an empty string takes the part out.',
						),
					),
					'required'    => array( 'part', 'css' ),
					'callback'    => array( __CLASS__, 'update_store_css' ),
				),
			);
		}

		/* ---- The store's own CSS ( 6.0.7, Batch 6: the café's look took 9 KB of CSS written from the plugin's source ) ---- */

		/**
		 * Get-store-css.
		 *
		 * @return array|WP_Error
		 */
		public static function get_store_css() {
			if ( ! class_exists( 'wp_easycart_classic_theme' ) ) {
				return new WP_Error( 'wp_easycart_store_css', __( 'This WP EasyCart has no store CSS tools.', 'wp-easycart' ) );
			}
			$split   = wp_easycart_classic_theme::parts();
			$sources = array();
			foreach ( wp_easycart_classic_theme::sources() as $key => $value ) {
				$sources[ $key ] = array(
					'value' => $value[0],
					'from'  => $value[1],
				);
			}
			$size = strlen( (string) get_option( 'ec_option_custom_css', '' ) );
			return wp_easycart_abilities::answer(
				/* translators: 1: parts, 2: characters */
				sprintf( _n( '%1$d named part, %2$d characters of CSS in all.', '%1$d named parts, %2$d characters of CSS in all.', count( $split['parts'] ), 'wp-easycart' ), count( $split['parts'] ), $size ) . ' ' . ( wp_easycart_classic_theme::enabled() ? __( 'Match my theme is on.', 'wp-easycart' ) : __( 'Match my theme is off: preview-site-look, or update-settings with ec_option_match_theme 1, turns it on.', 'wp-easycart' ) ),
				array(
					'parts'       => $split['parts'],
					'rest'        => $split['rest'],
					'match_theme' => wp_easycart_classic_theme::enabled(),
					'from_theme'  => $sources,
					'classes'     => wp_easycart_classic_theme::classes(),
				),
				array( __( 'Custom CSS', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-settings&subpage=design&highlight=ec_option_custom_css' ) )
			);
		}

		/**
		 * Update-store-css.
		 *
		 * @param array $in part, css.
		 * @return array|WP_Error
		 */
		public static function update_store_css( $in ) {
			if ( ! class_exists( 'wp_easycart_classic_theme' ) || ! class_exists( 'wp_easycart_admin_setup_area' ) ) {
				return new WP_Error( 'wp_easycart_store_css', __( 'This WP EasyCart has no store CSS tools.', 'wp-easycart' ) );
			}
			$name = wp_easycart_classic_theme::part_name( isset( $in['part'] ) ? $in['part'] : '' );
			$css  = isset( $in['css'] ) ? str_replace( "
", "
", (string) $in['css'] ) : '';
			if ( '' === $name ) {
				return new WP_Error( 'wp_easycart_store_css', __( 'Give the part a name, such as cards.', 'wp-easycart' ) );
			}
			$problem = '' === trim( $css ) ? '' : wp_easycart_classic_theme::css_problem( $css );
			if ( '' !== $problem ) {
				return new WP_Error( 'wp_easycart_store_css', $problem );
			}
			$parts = wp_easycart_classic_theme::parts();
			$had   = isset( $parts['parts'][ $name ] );
			if ( ! $had && '' === trim( $css ) ) {
				/* translators: %s: part */
				return new WP_Error( 'wp_easycart_store_css', sprintf( __( 'There is no part called %s.', 'wp-easycart' ), $name ) );
			}
			if ( $had && trim( $parts['parts'][ $name ] ) === trim( $css ) ) {
				return wp_easycart_abilities::answer( __( 'Nothing to change.', 'wp-easycart' ), array( 'part' => $name ) );
			}
			$done = wp_easycart_admin_setup_area::write_setting( 'design', 'ec_option_custom_css', wp_easycart_classic_theme::with_part( $name, $css ) );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
			$batch = wp_easycart_abilities::commit();
			return wp_easycart_abilities::answer(
				'' === trim( $css )
					/* translators: %s: part */
					? sprintf( __( 'Took out the %s part of the store’s CSS. Recent changes lists it with Undo.', 'wp-easycart' ), $name )
					/* translators: %s: part */
					: sprintf( $had ? __( 'Replaced the %s part of the store’s CSS. Recent changes lists it with Undo.', 'wp-easycart' ) : __( 'Added the %s part to the store’s CSS. Recent changes lists it with Undo.', 'wp-easycart' ), $name ),
				array(
					'part'  => $name,
					'size'  => strlen( (string) get_option( 'ec_option_custom_css', '' ) ),
					'batch' => $batch,
				),
				array( __( 'The store', 'wp-easycart' ) => get_permalink( (int) get_option( 'ec_option_storepage' ) ) )
			);
		}

		/* ---- Reading ---- */

		/**
		 * How the site looks.
		 *
		 * @return array
		 */
		public static function get_look() {
			$theme  = wp_get_theme();
			$block  = wp_easycart_site_look::block_theme();
			$widths = wp_easycart_site_look::widths();
			$m      = wp_easycart_site_look::merged();
			$styles = $m['styles'];
			$color  = function ( $path ) use ( $styles ) {
				$value = $styles;
				foreach ( $path as $key ) {
					if ( ! is_array( $value ) || ! isset( $value[ $key ] ) ) {
						return '';
					}
					$value = $value[ $key ];
				}
				return wp_easycart_site_look::resolve_color( (string) $value );
			};
			$fonts  = array();
			foreach ( wp_easycart_site_look::fonts() as $slug => $font ) {
				$fonts[] = array(
					'slug' => $slug,
					'name' => $font['name'],
					'from' => $font['from'],
				);
			}
			$logo  = (int) get_option( 'site_logo' );
			$icon  = (int) get_option( 'site_icon' );
			$front = (int) get_option( 'page_on_front' );
			$made  = wp_easycart_site_look::made();
			$menu  = array();
			if ( $made['header_nav'] && get_post( (int) $made['header_nav'] ) ) {
				foreach ( parse_blocks( (string) get_post( (int) $made['header_nav'] )->post_content ) as $b ) {
					if ( ! empty( $b['attrs']['label'] ) ) {
						$menu[] = (string) $b['attrs']['label'];
					}
				}
			}
			$header = $block ? wp_easycart_site_look::theme_post( 'wp_template_part', 'header' ) : null;
			$footer = $block ? wp_easycart_site_look::theme_post( 'wp_template_part', 'footer' ) : null;
			$notes  = array();
			if ( ! $block ) {
				$notes[] = __( 'This theme is a classic theme: only the title, tagline, logo and icon can be changed by an assistant. Its colors, fonts, menus and widths are in Appearance › Customize.', 'wp-easycart' );
			}
			if ( $widths['narrow'] && ! ( $block && wp_easycart_site_look::theme_post( 'wp_template', wp_easycart_site_look::STORE_TEMPLATE ) ) ) {
				/* translators: %s: width */
				$notes[] = sprintf( __( 'The theme keeps page content %s wide, which squeezes the store, product and cart pages. preview-site-look can put the store pages at the wide width and widen the content.', 'wp-easycart' ), $widths['content'] );
			}
			if ( 'posts' === get_option( 'show_on_front' ) ) {
				$notes[] = __( 'The home page shows the latest blog posts. A Home page from create-site-pages becomes the home page once the store owner publishes it.', 'wp-easycart' );
			}
			if ( ! $logo ) {
				$notes[] = __( 'No logo yet: ask the store owner to add theirs to the media library ( find-media finds it ).', 'wp-easycart' );
			}
			$in_use = wp_easycart_site_look::fonts_in_use();
			return wp_easycart_abilities::answer(
				/* translators: 1: theme, 2: width */
				sprintf( __( '%1$s, content %2$s wide.', 'wp-easycart' ), $theme->get( 'Name' ), '' !== $widths['content'] ? $widths['content'] : __( 'unknown', 'wp-easycart' ) ),
				array(
					'theme'           => array(
						'name'        => (string) $theme->get( 'Name' ),
						'stylesheet'  => wp_easycart_site_look::stylesheet(),
						'block_theme' => $block,
					),
					'widths'          => $widths,
					'colors'          => array(
						'background' => $color( array( 'color', 'background' ) ),
						'text'       => $color( array( 'color', 'text' ) ),
						'links'      => $color( array( 'elements', 'link', 'color', 'text' ) ),
						'buttons'    => $color( array( 'elements', 'button', 'color', 'background' ) ),
						'headings'   => $color( array( 'elements', 'heading', 'color', 'text' ) ),
					),
					'fonts'           => array(
						'body'      => $in_use['body'],
						'headings'  => $in_use['headings'],
						'available' => $fonts,
					),
					'site'            => array(
						'title'   => (string) get_option( 'blogname' ),
						'tagline' => (string) get_option( 'blogdescription' ),
						'logo'    => $logo ? array(
							'id'  => $logo,
							'url' => (string) wp_get_attachment_image_url( $logo, 'medium' ),
						) : null,
						'icon'    => $icon ? array(
							'id'  => $icon,
							'url' => (string) wp_get_attachment_image_url( $icon, 'thumbnail' ),
						) : null,
					),
					'home'            => array(
						'shows' => 'page' === get_option( 'show_on_front' ) && $front ? 'page' : 'posts',
						'page'  => $front ? self::page_out( get_post( $front ), '' ) : null,
					),
					'pages'           => self::pages_out(),
					'header'          => array(
						'made_by' => $header ? ( self::header_is_ours() ? 'wp-easycart' : 'customized' ) : 'theme',
						'menu'    => $menu,
						'notice'  => $block ? self::current_notice() : '',
					),
					'footer'          => array( 'made_by' => $footer ? ( false !== strpos( (string) $footer->post_content, 'wpec-site-footer' ) ? 'wp-easycart' : 'customized' ) : 'theme' ),
					'store_templates' => array(
						'store' => (bool) ( $block && wp_easycart_site_look::theme_post( 'wp_template', wp_easycart_site_look::STORE_TEMPLATE ) ),
						'items' => (bool) ( $block && wp_easycart_site_look::theme_post( 'wp_template', wp_easycart_site_look::ITEM_TEMPLATE ) ),
					),
					'notes'           => $notes,
				),
				array(
					__( 'Site Editor', 'wp-easycart' ) => $block ? admin_url( 'site-editor.php' ) : admin_url( 'customize.php' ),
					__( 'Pages', 'wp-easycart' )       => admin_url( 'edit.php?post_type=page' ),
				)
			);
		}

		/**
		 * The pages an assistant links to, by role.
		 *
		 * @return array
		 */
		private static function pages_out() {
			$out   = array();
			$roles = array(
				'store'   => (int) get_option( 'ec_option_storepage' ),
				'cart'    => (int) get_option( 'ec_option_cartpage' ),
				'account' => (int) get_option( 'ec_option_accountpage' ),
			);
			foreach ( self::policy_ids() as $role => $id ) {
				$roles[ $role ] = $id;
			}
			foreach ( wp_easycart_site_look::site_pages() as $role => $post ) {
				$roles[ $role ] = (int) $post->ID;
			}
			foreach ( $roles as $role => $id ) {
				$post = $id ? get_post( $id ) : null;
				if ( $post && 'trash' !== $post->post_status ) {
					$out[] = self::page_out( $post, $role );
				}
			}
			return $out;
		}

		/**
		 * The terms, privacy and returns pages ( WP EasyCart's checkout policies, drafts included ).
		 *
		 * @return array role => post id
		 */
		private static function policy_ids() {
			$out    = array();
			$wp_own = array();
			if ( class_exists( 'wp_easycart_checkout_policies' ) ) {
				foreach ( (array) wp_easycart_checkout_policies::pages() as $role => $page ) {
					if ( ! empty( $page['post_id'] ) ) {
						$out[ $role ] = (int) $page['post_id'];
						if ( isset( $page['source'] ) && 'wp_privacy' === $page['source'] ) {
							$wp_own[ $role ] = true;
						}
					}
				}
			}
			foreach ( array( 'terms', 'privacy', 'returns' ) as $role ) {
				/* 6.0.7 ( case study L22, L32 ): WordPress's own privacy page counts only while WP EasyCart wrote none for the store; the
				   owner published WordPress's sample because it was the one named. */
				if ( empty( $out[ $role ] ) || ! empty( $wp_own[ $role ] ) ) {
					$found = get_posts(
						array(
							'post_type'      => 'page',
							'post_status'    => array( 'publish', 'draft' ),
							'meta_key'       => '_wp_easycart_policy', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a few pages.
							'meta_value'     => $role, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- a few pages.
							'posts_per_page' => 1,
							'fields'         => 'ids',
						)
					);
					if ( $found ) {
						$out[ $role ] = (int) $found[0];
					}
				}
			}
			return $out;
		}

		/**
		 * A page as an assistant reads it.
		 *
		 * @param WP_Post|null $post Page.
		 * @param string       $role Role.
		 * @return array|null
		 */
		private static function page_out( $post, $role ) {
			if ( ! $post ) {
				return null;
			}
			$out = array(
				'role'   => $role,
				'id'     => (int) $post->ID,
				'title'  => wp_easycart_abilities_setup::text( $post->post_title ),
				'status' => (string) $post->post_status,
				'url'    => 'publish' === $post->post_status ? (string) get_permalink( $post ) : '',
				'edit'   => admin_url( 'post.php?post=' . (int) $post->ID . '&action=edit' ),
			);
			if ( 'privacy' === $role && self::is_wordpress_sample_privacy( $post ) ) {
				$out['note'] = __( 'This is WordPress’s sample privacy policy ( "Suggested text:" ), not written for this store. Draft the store’s own with draft-policy before publishing a privacy page.', 'wp-easycart' );
			}
			return $out;
		}

		/**
		 * Whether a page is WordPress's sample privacy policy, which describes a blog ( comments, Gravatar ) rather than the store.
		 *
		 * @param WP_Post $post Page.
		 * @return bool
		 */
		private static function is_wordpress_sample_privacy( $post ) {
			return (int) get_option( 'wp_page_for_privacy_policy', 0 ) === (int) $post->ID && '' === (string) get_post_meta( $post->ID, '_wp_easycart_policy', true ) && ( false !== strpos( (string) $post->post_content, 'privacy-policy-tutorial' ) || false !== strpos( (string) $post->post_content, 'Suggested text:' ) );
		}

		/**
		 * A page id by role ( or a page_id, product_id or url ) as a link: label, url, id, type.
		 *
		 * @param array $item label, page, page_id, product_id, url.
		 * @return array|WP_Error
		 */
		private static function link( $item ) {
			$item  = (array) $item;
			$label = isset( $item['label'] ) ? trim( sanitize_text_field( (string) $item['label'] ) ) : '';
			if ( '' === $label ) {
				return new WP_Error( 'label', __( 'A link needs a label.', 'wp-easycart' ) );
			}
			$id   = 0;
			$type = 'page';
			if ( ! empty( $item['page'] ) ) {
				$role  = sanitize_key( (string) $item['page'] );
				$roles = array();
				foreach ( self::pages_out() as $page ) {
					$roles[ $page['role'] ] = $page['id'];
				}
				if ( empty( $roles[ $role ] ) ) {
					/* translators: %s: role */
					return new WP_Error( 'page', sprintf( __( 'No %s page yet: draft it with create-site-pages first.', 'wp-easycart' ), $role ) );
				}
				$id = (int) $roles[ $role ];
			} elseif ( ! empty( $item['page_id'] ) ) {
				$id = (int) $item['page_id'];
				if ( 'page' !== get_post_type( $id ) ) {
					return new WP_Error( 'page_id', __( 'That page_id is not a page.', 'wp-easycart' ) );
				}
			} elseif ( ! empty( $item['product_id'] ) ) {
				global $wpdb;
				$post_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT post_id FROM ec_product WHERE product_id = %d', (int) $item['product_id'] ) );
				if ( ! $post_id || ! get_post( $post_id ) ) {
					return new WP_Error( 'product_id', __( 'No product has that product_id, or it has no page.', 'wp-easycart' ) );
				}
				$id   = $post_id;
				$type = 'ec_store';
			} elseif ( ! empty( $item['url'] ) ) {
				$url = esc_url_raw( (string) $item['url'] );
				if ( '' === $url ) {
					return new WP_Error( 'url', __( 'That is not a web address.', 'wp-easycart' ) );
				}
				return array(
					'label'  => $label,
					'url'    => $url,
					'id'     => 0,
					'type'   => '',
					'status' => 'publish',
				);
			} else {
				return new WP_Error( 'target', __( 'A link needs a page, page_id, product_id or url.', 'wp-easycart' ) );
			}
			$post = get_post( $id );
			return array(
				'label'  => $label,
				'url'    => (string) get_permalink( $id ),
				'id'     => $id,
				'type'   => $type,
				'status' => $post ? (string) $post->post_status : '',
			);
		}

		/* ---- The look ---- */

		/**
		 * Work out a look: what changes, the checks, what is refused.
		 *
		 * @param array $in Input.
		 * @return array look, changes, checks, refused, warnings
		 */
		private static function plan_look( $in ) {
			$block        = wp_easycart_site_look::block_theme();
			$changes      = array();
			$checks       = array();
			$refused      = array();
			$warnings     = array();
			$look         = array();
			$refuse       = function ( $key, $why ) use ( &$refused ) {
				$refused[] = array(
					'key' => $key,
					'why' => $why,
				);
			};
			$styles_input = ! empty( $in['colors'] ) || ! empty( $in['fonts'] ) || isset( $in['content_width'] ) || isset( $in['wide_width'] ) || isset( $in['store_pages_wide'] );
			if ( $styles_input && ! $block ) {
				$refuse( 'theme', __( 'This is a classic theme: its colors, fonts and widths are in Appearance › Customize, not something an assistant can change.', 'wp-easycart' ) );
			}
			$m   = wp_easycart_site_look::merged();
			$now = array(
				'background' => wp_easycart_site_look::hex( wp_easycart_site_look::resolve_color( isset( $m['styles']['color']['background'] ) ? $m['styles']['color']['background'] : '' ) ),
				'text'       => wp_easycart_site_look::hex( wp_easycart_site_look::resolve_color( isset( $m['styles']['color']['text'] ) ? $m['styles']['color']['text'] : '' ) ),
				'primary'    => wp_easycart_site_look::hex( wp_easycart_site_look::resolve_color( isset( $m['styles']['elements']['button']['color']['background'] ) ? $m['styles']['elements']['button']['color']['background'] : '' ) ),
			);
			/* Colors. */
			if ( $block && ! empty( $in['colors'] ) && is_array( $in['colors'] ) ) {
				$c   = array();
				$bad = false;
				foreach ( array( 'background', 'text', 'primary', 'secondary', 'surface' ) as $key ) {
					$value = isset( $in['colors'][ $key ] ) ? wp_easycart_site_look::hex( $in['colors'][ $key ] ) : '';
					if ( isset( $in['colors'][ $key ] ) && '' === $value ) {
						/* translators: %s: color name */
						$refuse( 'colors.' . $key, sprintf( __( 'The %s color must be #RRGGBB.', 'wp-easycart' ), $key ) );
						$bad = true;
					}
					$c[ $key ] = $value;
				}
				$c['background'] = '' !== $c['background'] ? $c['background'] : ( '' !== $now['background'] ? $now['background'] : '#FFFFFF' );
				$c['text']       = '' !== $c['text'] ? $c['text'] : ( '' !== $now['text'] ? $now['text'] : '#111111' );
				$c['primary']    = '' !== $c['primary'] ? $c['primary'] : ( '' !== $now['primary'] ? $now['primary'] : $c['text'] );
				$c['secondary']  = '' !== $c['secondary'] ? $c['secondary'] : $c['primary'];
				$c['surface']    = '' !== $c['surface'] ? $c['surface'] : $c['background'];
				$ratio           = wp_easycart_site_look::contrast( $c['text'], $c['background'] );
				$checks[]        = self::check( __( 'Text on the background', 'wp-easycart' ), $c['text'], $c['background'], $ratio );
				if ( $ratio < 4.5 ) {
					$refuse( 'colors.text', __( 'The text would be hard to read on that background ( under 4.5:1 ). Pick a darker text or a lighter background.', 'wp-easycart' ) );
					$bad = true;
				}
				$c['on_primary'] = wp_easycart_site_look::readable_on( $c['primary'], array( $c['background'], '#FFFFFF', $c['text'], '#111111' ) );
				$ratio           = wp_easycart_site_look::contrast( $c['on_primary'], $c['primary'] );
				$checks[]        = self::check( __( 'Button text on the primary color', 'wp-easycart' ), $c['on_primary'], $c['primary'], $ratio );
				if ( $ratio < 4.5 ) {
					$refuse( 'colors.primary', __( 'No text color reads well on that primary color. Pick a darker or a lighter primary.', 'wp-easycart' ) );
					$bad = true;
				}
				$on_bg                       = wp_easycart_site_look::contrast( $c['primary'], $c['background'] );
				$checks[]                    = self::check( __( 'Primary color on the background ( links, headings )', 'wp-easycart' ), $c['primary'], $c['background'], $on_bg );
				$c['links_in_primary']       = isset( $in['links_in_primary'] ) ? ! empty( $in['links_in_primary'] ) : $on_bg >= 4.5;
				$look['headings_in_primary'] = isset( $in['headings_in_primary'] ) ? ! empty( $in['headings_in_primary'] ) : $on_bg >= 3;
				if ( $c['links_in_primary'] && $on_bg < 4.5 ) {
					$c['links_in_primary'] = false;
					$warnings[]            = __( 'Links stay in the text color: the primary color is too light on the background for links.', 'wp-easycart' );
				}
				if ( $look['headings_in_primary'] && $on_bg < 3 ) {
					$look['headings_in_primary'] = false;
					$warnings[]                  = __( 'Headings stay in the text color: the primary color is too light on the background for large text.', 'wp-easycart' );
				}
				$surface  = wp_easycart_site_look::contrast( $c['text'], $c['surface'] );
				$checks[] = self::check( __( 'Text on the surface color', 'wp-easycart' ), $c['text'], $c['surface'], $surface );
				if ( $surface < 4.5 ) {
					$refuse( 'colors.surface', __( 'The text would be hard to read on that surface color. Pick a lighter one.', 'wp-easycart' ) );
					$bad = true;
				}
				if ( ! $bad ) {
					$look['colors'] = $c;
					foreach ( array( 'background', 'text', 'primary', 'secondary', 'surface' ) as $key ) {
						$changes[] = array(
							'key'   => 'colors.' . $key,
							/* translators: %s: color role */
							'label' => sprintf( __( 'Color: %s', 'wp-easycart' ), $key ),
							'from'  => isset( $now[ $key ] ) ? $now[ $key ] : '',
							'to'    => $c[ $key ],
						);
					}
					$changes[] = array(
						'key'   => 'colors.buttons',
						'label' => __( 'Buttons', 'wp-easycart' ),
						'from'  => $now['primary'],
						/* translators: 1: color, 2: text color */
						'to'    => sprintf( __( '%1$s with %2$s text', 'wp-easycart' ), $c['primary'], $c['on_primary'] ),
					);
					$changes[] = array(
						'key'   => 'colors.links',
						'label' => __( 'Links and headings', 'wp-easycart' ),
						'from'  => '',
						'to'    => ( $c['links_in_primary'] ? __( 'links in the primary color', 'wp-easycart' ) : __( 'links in the text color', 'wp-easycart' ) ) . ', ' . ( $look['headings_in_primary'] ? __( 'headings in the primary color', 'wp-easycart' ) : __( 'headings in the text color', 'wp-easycart' ) ),
					);
				}
			}
			/* Fonts. */
			if ( $block && ! empty( $in['fonts'] ) && is_array( $in['fonts'] ) ) {
				$fonts  = wp_easycart_site_look::fonts();
				$in_use = wp_easycart_site_look::fonts_in_use();
				$chosen = array();
				foreach ( array( 'body', 'headings' ) as $part ) {
					if ( empty( $in['fonts'][ $part ] ) ) {
						continue;
					}
					$slug = sanitize_title( (string) $in['fonts'][ $part ] );
					if ( ! isset( $fonts[ $slug ] ) ) {
						/* translators: 1: font, 2: fonts */
						$refuse( 'fonts.' . $part, sprintf( __( '%1$s is not a font this theme has. Pick one of: %2$s.', 'wp-easycart' ), $slug, implode( ', ', array_keys( $fonts ) ) ) );
						continue;
					}
					$chosen[ $part ] = $slug;
					$changes[]       = array(
						'key'   => 'fonts.' . $part,
						'label' => 'body' === $part ? __( 'Body font', 'wp-easycart' ) : __( 'Heading font', 'wp-easycart' ),
						'from'  => isset( $fonts[ $in_use[ $part ] ] ) ? $fonts[ $in_use[ $part ] ]['name'] : $in_use[ $part ],
						'to'    => $fonts[ $slug ]['name'],
					);
				}
				if ( $chosen ) {
					$look['fonts'] = $chosen;
				}
			}
			/* Widths. */
			$widths = wp_easycart_site_look::widths();
			if ( $block ) {
				$sizes = array();
				foreach ( array(
					'content' => 'content_width',
					'wide'    => 'wide_width',
				) as $key => $field ) {
					if ( ! isset( $in[ $field ] ) || '' === (string) $in[ $field ] ) {
						continue;
					}
					$px = is_numeric( $in[ $field ] ) ? (int) $in[ $field ] : wp_easycart_site_look::px( (string) $in[ $field ] );
					if ( $px < self::MIN_WIDTH || $px > self::MAX_WIDTH ) {
						/* translators: 1: smallest, 2: largest */
						$refuse( $field, sprintf( __( 'A width between %1$dpx and %2$dpx.', 'wp-easycart' ), self::MIN_WIDTH, self::MAX_WIDTH ) );
						continue;
					}
					$sizes[ $key ] = $px . 'px';
				}
				$content = isset( $sizes['content'] ) ? (int) $sizes['content'] : wp_easycart_site_look::px( $widths['content'] );
				$wide    = isset( $sizes['wide'] ) ? (int) $sizes['wide'] : wp_easycart_site_look::px( $widths['wide'] );
				if ( $sizes && $content && $wide && $wide < $content ) {
					$refuse( 'wide_width', __( 'The wide width can’t be narrower than the content width.', 'wp-easycart' ) );
					$sizes = array();
				}
				if ( $sizes ) {
					$look['widths'] = $sizes;
					foreach ( $sizes as $key => $size ) {
						$changes[] = array(
							'key'   => $key . '_width',
							'label' => 'content' === $key ? __( 'Content width', 'wp-easycart' ) : __( 'Wide width', 'wp-easycart' ),
							'from'  => $widths[ $key ],
							'to'    => $size,
						);
					}
				}
				$wide_pages = isset( $in['store_pages_wide'] ) ? ! empty( $in['store_pages_wide'] ) : ( $widths['narrow'] && ! empty( $look ) );
				$has        = (bool) wp_easycart_site_look::theme_post( 'wp_template', wp_easycart_site_look::STORE_TEMPLATE );
				if ( $wide_pages && ! $has ) {
					$look['store_pages_wide'] = true;
					$changes[]                = array(
						'key'   => 'store_pages_wide',
						'label' => __( 'Store, cart, account and product pages', 'wp-easycart' ),
						'from'  => __( 'the content width', 'wp-easycart' ),
						'to'    => __( 'the wide width', 'wp-easycart' ),
					);
				}
			}
			/* Store colors. */
			if ( ! empty( $look['colors'] ) && ( ! isset( $in['store_colors'] ) || ! empty( $in['store_colors'] ) ) ) {
				$main   = (string) get_option( 'ec_option_details_main_color' );
				$second = (string) get_option( 'ec_option_details_second_color' );
				/* 6.0.7 ( case study L17 ): the store's second color is the background of its buttons pointed at, under white text, and
				   the color of links pointed at, so it is checked as the primary is; a shade that reads is used when it doesn't. */
				$store_second = $look['colors']['secondary'];
				$hover        = wp_easycart_site_look::contrast( '#FFFFFF', $store_second );
				$link_hover   = wp_easycart_site_look::contrast( $store_second, $look['colors']['background'] );
				$checks[]     = self::check( __( 'The store’s white button text on the secondary color ( buttons pointed at )', 'wp-easycart' ), '#FFFFFF', $store_second, $hover );
				$checks[]     = self::check( __( 'Secondary color on the background ( the store’s links pointed at )', 'wp-easycart' ), $store_second, $look['colors']['background'], $link_hover );
				if ( $hover < 4.5 || $link_hover < 4.5 ) {
					$shade = wp_easycart_site_look::readable_shade( $store_second, array( '#FFFFFF', $look['colors']['background'] ) );
					if ( '' === $shade ) {
						$shade = wp_easycart_site_look::contrast( '#FFFFFF', $look['colors']['primary'] ) >= 4.5 && wp_easycart_site_look::contrast( $look['colors']['primary'], $look['colors']['background'] ) >= 4.5 ? $look['colors']['primary'] : '';
					}
					if ( '' !== $shade ) {
						/* translators: 1: the secondary color, 2: the shade the store uses instead */
						$warnings[]   = sprintf( __( 'The secondary color %1$s is too light behind the store’s white button text or for its links ( under 4.5:1 ), so the store’s second color is %2$s, a shade that reads. The site still uses %1$s. Pick a darker secondary to change both.', 'wp-easycart' ), $look['colors']['secondary'], $shade );
						$store_second = $shade;
					} else {
						$refuse( 'colors.secondary', __( 'No shade of the secondary color reads well behind the store’s white button text and as link text on the background. Pick a darker secondary, or send store_colors false to keep the store’s own colors.', 'wp-easycart' ) );
						$store_second = '';
					}
				}
				if ( '' !== $store_second && ( strtoupper( $main ) !== $look['colors']['primary'] || strtoupper( $second ) !== $store_second ) ) {
					$look['store_colors'] = true;
					$look['store_second'] = $store_second;
					$changes[]            = array(
						'key'   => 'store_colors',
						'label' => __( 'The store’s main and second colors ( its buttons, links and highlights )', 'wp-easycart' ),
						'from'  => $main . ' / ' . $second,
						'to'    => $look['colors']['primary'] . ' / ' . $store_second,
					);
				}
			}
			/* 6.0.7 ( Batch 6, D2 ): the store follows the site's look ( Settings › Design › Match my theme ), and the preview says what
			   shoppers see on the store's cards: the price on the card, a sale price, the button. */
			$store = array();
			if ( ( ! empty( $look['colors'] ) || ! empty( $look['fonts'] ) ) && class_exists( 'wp_easycart_classic_theme' ) && ( ! isset( $in['match_theme'] ) || ! empty( $in['match_theme'] ) ) ) {
				if ( ! wp_easycart_classic_theme::enabled() ) {
					$look['match_theme'] = true;
					$changes[]           = array(
						'key'   => 'match_theme',
						'label' => __( 'The store follows the site’s look ( Match my theme: product cards, prices, titles, labels and checkout in the site’s colors and fonts )', 'wp-easycart' ),
						'from'  => __( 'off', 'wp-easycart' ),
						'to'    => __( 'on', 'wp-easycart' ),
					);
				}
				if ( ! empty( $look['colors'] ) ) {
					$c      = $look['colors'];
					$on_btn = ! empty( $c['on_primary'] ) ? $c['on_primary'] : wp_easycart_site_look::readable_on( $c['primary'], array( $c['background'], '#FFFFFF', $c['text'], '#111111' ) );
					$sale   = wp_easycart_site_look::contrast( $c['primary'], $c['background'] ) >= 4.5 ? $c['primary'] : $c['text'];
					$store  = array(
						'card'       => array(
							'background' => $c['background'],
							'border'     => __( 'a hairline in the text color', 'wp-easycart' ),
						),
						'price'      => self::check( __( 'A card’s price', 'wp-easycart' ), $c['text'], $c['background'], wp_easycart_site_look::contrast( $c['text'], $c['background'] ) ),
						'sale_price' => self::check( __( 'A sale price', 'wp-easycart' ), $sale, $c['background'], wp_easycart_site_look::contrast( $sale, $c['background'] ) ),
						'button'     => self::check( __( 'A card’s button', 'wp-easycart' ), $on_btn, $c['primary'], wp_easycart_site_look::contrast( $on_btn, $c['primary'] ) ),
					);
				}
			}
			/* Title, tagline, logo, icon ( every theme ). 6.0.7: WordPress keeps them in its own settings ( Settings › General, the
			   Site Editor's site logo and icon ), which only a user who can manage_options changes. */
			$site_settings = current_user_can( 'manage_options' );
			foreach ( array( 'title', 'tagline', 'logo_id', 'icon_id' ) as $key ) {
				if ( isset( $in[ $key ] ) && ! $site_settings ) {
					$refuse( $key, __( 'Only a WordPress user who can change the site’s settings ( a site administrator ) can change its title, tagline, logo or icon.', 'wp-easycart' ) );
					unset( $in[ $key ] );
				}
			}
			foreach ( array(
				'title'   => 'blogname',
				'tagline' => 'blogdescription',
			) as $key => $option ) {
				if ( ! isset( $in[ $key ] ) ) {
					continue;
				}
				$value = trim( sanitize_text_field( (string) $in[ $key ] ) );
				if ( 'title' === $key && '' === $value ) {
					$refuse( 'title', __( 'A site needs a title.', 'wp-easycart' ) );
					continue;
				}
				if ( (string) get_option( $option ) === $value ) {
					continue;
				}
				$look[ $key ] = $value;
				$changes[]    = array(
					'key'   => $key,
					'label' => 'title' === $key ? __( 'Site title', 'wp-easycart' ) : __( 'Tagline', 'wp-easycart' ),
					'from'  => (string) get_option( $option ),
					'to'    => $value,
				);
			}
			foreach ( array(
				'logo_id' => 'site_logo',
				'icon_id' => 'site_icon',
			) as $key => $option ) {
				if ( ! isset( $in[ $key ] ) ) {
					continue;
				}
				$id = (int) $in[ $key ];
				if ( $id && ! wp_attachment_is_image( $id ) ) {
					/* translators: %d: id */
					$refuse( $key, sprintf( __( 'Media %d is not an image in the media library.', 'wp-easycart' ), $id ) );
					continue;
				}
				if ( $id && 'icon_id' === $key ) {
					$meta = wp_get_attachment_metadata( $id );
					$w    = isset( $meta['width'] ) ? (int) $meta['width'] : 0;
					$h    = isset( $meta['height'] ) ? (int) $meta['height'] : 0;
					if ( $w < 512 || $h < 512 || abs( $w - $h ) > 2 ) {
						/* translators: 1: width, 2: height */
						$refuse( $key, sprintf( __( 'A site icon is a square of 512px or more; this image is %1$d × %2$d.', 'wp-easycart' ), $w, $h ) );
						continue;
					}
				}
				if ( (int) get_option( $option ) === $id ) {
					continue;
				}
				$look[ $key ] = $id;
				$changes[]    = array(
					'key'   => $key,
					'label' => 'logo_id' === $key ? __( 'Logo', 'wp-easycart' ) : __( 'Site icon', 'wp-easycart' ),
					'from'  => (int) get_option( $option ) ? get_the_title( (int) get_option( $option ) ) : __( 'none', 'wp-easycart' ),
					'to'    => $id ? get_the_title( $id ) : __( 'none', 'wp-easycart' ),
				);
			}
			if ( ! empty( $look['logo_id'] ) && ! self::header_is_ours() && $block ) {
				$warnings[] = __( 'The theme’s own header shows the site title, not a logo: set-site-menu builds a header that shows the logo.', 'wp-easycart' );
			}
			return array(
				'look'     => $look,
				'changes'  => $changes,
				'checks'   => $checks,
				'refused'  => $refused,
				'warnings' => $warnings,
				'store'    => $store,
			);
		}

		/**
		 * A contrast check as an assistant reads it.
		 *
		 * @param string $label What.
		 * @param string $fg    Text.
		 * @param string $bg    Background.
		 * @param float  $ratio Ratio.
		 * @return array
		 */
		private static function check( $label, $fg, $bg, $ratio ) {
			return array(
				'what'   => $label,
				'text'   => $fg,
				'on'     => $bg,
				'ratio'  => round( $ratio, 2 ) . ':1',
				'passes' => $ratio >= 4.5 ? 'yes' : ( $ratio >= 3 ? 'large text only' : 'no' ),
			);
		}

		/** Whether the header is the one WP EasyCart built ( set-site-menu ). */
		private static function header_is_ours() {
			$made   = wp_easycart_site_look::made();
			$header = wp_easycart_site_look::theme_post( 'wp_template_part', 'header' );
			return $header && $made['header_nav'] && false !== strpos( (string) $header->post_content, 'wpec-site-header' );
		}

		/**
		 * Preview a look.
		 *
		 * @param array $in Input.
		 * @return array
		 */
		public static function preview_look( $in ) {
			$plan = self::plan_look( $in );
			$data = array(
				'changes'  => $plan['changes'],
				'checks'   => $plan['checks'],
				'refused'  => $plan['refused'],
				'warnings' => $plan['warnings'],
			);
			if ( $plan['store'] ) {
				$data['store'] = $plan['store']; /* the store's cards as shoppers will see them */
			}
			if ( ! $plan['look'] ) {
				return wp_easycart_abilities::answer( __( 'Nothing would change.', 'wp-easycart' ), $data );
			}
			$data['plan_id'] = wp_easycart_abilities::plan_save( 'site-look', $in, wp_easycart_abilities::fingerprint( $plan['changes'] ) );
			return wp_easycart_abilities::answer(
				/* translators: %d: changes */
				sprintf( _n( '%d change to the site’s look. Show it to the store owner, then apply-site-look with the plan_id.', '%d changes to the site’s look. Show them to the store owner, then apply-site-look with the plan_id.', count( $plan['changes'] ), 'wp-easycart' ), count( $plan['changes'] ) ) . ( $plan['refused'] ? ' ' . __( 'Some were refused; see refused.', 'wp-easycart' ) : '' ),
				$data
			);
		}

		/**
		 * Apply a previewed look.
		 *
		 * @param array $in plan_id.
		 * @return array|WP_Error
		 */
		public static function apply_look( $in ) {
			$saved = wp_easycart_abilities::plan_get( isset( $in['plan_id'] ) ? $in['plan_id'] : '', 'site-look' );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$plan = self::plan_look( $saved['args'] );
			if ( wp_easycart_abilities::fingerprint( $plan['changes'] ) !== $saved['fingerprint'] ) {
				return new WP_Error( 'wp_easycart_plan_moved', __( 'The site changed since the preview. Run preview-site-look again.', 'wp-easycart' ) );
			}
			$look   = $plan['look'];
			$errors = array();
			if ( ! empty( $look['colors'] ) || ! empty( $look['fonts'] ) || ! empty( $look['widths'] ) ) {
				$done = wp_easycart_site_look::save_styles( wp_easycart_site_look::styles_with( $look ) );
				if ( is_wp_error( $done ) ) {
					$errors[] = $done->get_error_message();
				} else {
					wp_easycart_settings_history::note(
						array(
							'kind'     => 'site_styles',
							'key'      => 'site:styles:' . wp_easycart_site_look::stylesheet(),
							'label'    => __( 'Site colors, fonts and widths', 'wp-easycart' ),
							'old'      => $done['old'],
							'new'      => md5( $done['new'] ),
							'old_text' => __( 'As it was', 'wp-easycart' ),
							'new_text' => implode( ', ', array_filter( array( ! empty( $look['colors'] ) ? __( 'colors', 'wp-easycart' ) : '', ! empty( $look['fonts'] ) ? __( 'fonts', 'wp-easycart' ) : '', ! empty( $look['widths'] ) ? __( 'widths', 'wp-easycart' ) : '' ) ) ),
						)
					);
				}
			}
			if ( ! empty( $look['store_pages_wide'] ) ) {
				foreach ( array(
					wp_easycart_site_look::STORE_TEMPLATE => array( __( 'Store page ( wide )', 'wp-easycart' ), true ),
					wp_easycart_site_look::ITEM_TEMPLATE  => array( __( 'Store product ( wide )', 'wp-easycart' ), false ),
				) as $slug => $template ) {
					$content = self::store_template_markup( $template[1] );
					$done    = wp_easycart_site_look::save_theme_post( 'wp_template', $slug, $template[0], $content );
					if ( is_wp_error( $done ) ) {
						$errors[] = $done->get_error_message();
						continue;
					}
					self::note_post( $done, $template[0], $content );
				}
			}
			if ( ! empty( $look['store_colors'] ) && class_exists( 'wp_easycart_admin_setup_area' ) ) {
				foreach ( array(
					'ec_option_details_main_color'   => $look['colors']['primary'],
					'ec_option_details_second_color' => isset( $look['store_second'] ) ? $look['store_second'] : $look['colors']['secondary'],
				) as $key => $value ) {
					$done = wp_easycart_admin_setup_area::write_setting( 'design', $key, $value );
					if ( is_wp_error( $done ) ) {
						$errors[] = $done->get_error_message();
					}
				}
			}
			if ( ! empty( $look['match_theme'] ) && class_exists( 'wp_easycart_admin_setup_area' ) ) {
				$done = wp_easycart_admin_setup_area::write_setting( 'design', 'ec_option_match_theme', '1' );
				if ( is_wp_error( $done ) ) {
					$errors[] = $done->get_error_message();
				}
			}
			foreach ( array(
				'title'   => 'blogname',
				'tagline' => 'blogdescription',
				'logo_id' => 'site_logo',
				'icon_id' => 'site_icon',
			) as $key => $option ) {
				if ( ! array_key_exists( $key, $look ) ) {
					continue;
				}
				$old = get_option( $option, null );
				$new = $look[ $key ];
				if ( in_array( $key, array( 'logo_id', 'icon_id' ), true ) && ! $new ) {
					delete_option( $option );
					$new = null;
				} else {
					update_option( $option, $new );
				}
				wp_easycart_settings_history::note(
					array(
						'key'      => $option,
						'label'    => 'title' === $key ? __( 'Site title', 'wp-easycart' ) : ( 'tagline' === $key ? __( 'Tagline', 'wp-easycart' ) : ( 'logo_id' === $key ? __( 'Logo', 'wp-easycart' ) : __( 'Site icon', 'wp-easycart' ) ) ),
						'old'      => $old,
						'new'      => $new,
						'old_text' => in_array( $key, array( 'logo_id', 'icon_id' ), true ) ? ( $old ? get_the_title( (int) $old ) : __( 'none', 'wp-easycart' ) ) : (string) $old,
						'new_text' => in_array( $key, array( 'logo_id', 'icon_id' ), true ) ? ( $new ? get_the_title( (int) $new ) : __( 'none', 'wp-easycart' ) ) : (string) $new,
					)
				);
			}
			if ( array_key_exists( 'logo_id', $look ) && self::header_is_ours() ) {
				/* The header WP EasyCart built shows the logo once there is one, else the title. */
				$header   = wp_easycart_site_look::theme_post( 'wp_template_part', 'header' );
				$made     = wp_easycart_site_look::made();
				$has_cart = false !== strpos( (string) $header->post_content, wp_easycart_site_look::CART_ICON );
				$content  = self::header_markup( (int) $made['header_nav'], $has_cart, self::current_notice() );
				$done     = wp_easycart_site_look::save_theme_post( 'wp_template_part', 'header', __( 'Header', 'wp-easycart' ), $content, 'header' );
				if ( ! is_wp_error( $done ) ) {
					self::note_post( $done, __( 'Header', 'wp-easycart' ), $content );
				}
			}
			$batch = wp_easycart_abilities::commit();
			wp_easycart_abilities::plan_drop( $saved['id'] );
			return wp_easycart_abilities::answer(
				( $errors ? __( 'Some of the look was changed; see errors.', 'wp-easycart' ) : __( 'The site’s look is changed. Recent changes lists it; undo-change with this batch puts it back.', 'wp-easycart' ) ) . ' ' . __( 'Open the site to see it ( a browser may show the old look until it reloads ).', 'wp-easycart' ),
				array(
					'changed'  => $plan['changes'],
					'warnings' => $plan['warnings'],
					'errors'   => $errors,
					'batch'    => $batch,
				),
				array(
					__( 'The site', 'wp-easycart' )       => home_url( '/' ),
					__( 'Recent changes', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-settings&subpage=home#ecsu_history' ),
				)
			);
		}

		/* ---- Pages the assistant keeps up to date ( 6.0.7, Batch 7: the café's Monday hours were typed by hand on three pages, and no tool could
		   publish a draft or change a live page, D3 ) ---- */

		/**
		 * Publish-site-page.
		 *
		 * @param array $in page_id.
		 * @return array|WP_Error
		 */
		public static function publish_page( $in ) {
			$post = get_post( isset( $in['page_id'] ) ? (int) $in['page_id'] : 0 );
			if ( ! $post || 'page' !== $post->post_type || 'trash' === $post->post_status ) {
				return new WP_Error( 'wp_easycart_site_page', __( 'There is no page with that id.', 'wp-easycart' ) );
			}
			if ( 'publish' === $post->post_status ) {
				return wp_easycart_abilities::answer( __( 'That page is published already.', 'wp-easycart' ), array( 'page_id' => (int) $post->ID, 'url' => get_permalink( $post ) ) );
			}
			if ( ! in_array( $post->post_status, array( 'draft', 'pending', 'auto-draft' ), true ) ) {
				/* translators: %s: status */
				return new WP_Error( 'wp_easycart_site_page', sprintf( __( 'The page is %s: the store owner publishes it in the editor.', 'wp-easycart' ), $post->post_status ) );
			}
			if ( ! current_user_can( 'publish_pages' ) || ! current_user_can( 'edit_post', $post->ID ) ) {
				return new WP_Error( 'wp_easycart_site_page', __( 'This WordPress account can’t publish pages.', 'wp-easycart' ) );
			}
			$done = wp_update_post(
				array(
					'ID'          => (int) $post->ID,
					'post_status' => 'publish',
				),
				true
			);
			if ( is_wp_error( $done ) ) {
				return $done;
			}
			wp_easycart_settings_history::note(
				array(
					'kind'     => 'note',
					'key'      => 'site:publish:' . (int) $post->ID,
					/* translators: %s: page title */
					'label'    => sprintf( __( '%s: published', 'wp-easycart' ), get_the_title( $post ) ),
					'old'      => $post->post_status,
					'new'      => 'publish',
					'old_text' => __( 'Draft', 'wp-easycart' ),
					'new_text' => __( 'Published', 'wp-easycart' ),
				)
			);
			$batch = wp_easycart_abilities::commit();
			$front = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID;
			return wp_easycart_abilities::answer(
				/* translators: %s: page title */
				sprintf( __( 'Published %s.', 'wp-easycart' ), get_the_title( $post ) ) . ( $front ? ' ' . __( 'It is the front page now.', 'wp-easycart' ) : '' ),
				array(
					'page_id'    => (int) $post->ID,
					'url'        => get_permalink( (int) $post->ID ),
					'front_page' => $front,
					'batch'      => $batch,
				),
				array( __( 'The page', 'wp-easycart' ) => get_permalink( (int) $post->ID ) )
			);
		}

		/**
		 * A page's text pieces between its tags and block comments: list of array( is_tag, raw ).
		 *
		 * @param string $content Content.
		 * @return array
		 */
		private static function text_pieces( $content ) {
			$out = array();
			foreach ( (array) preg_split( '/(<!--.*?-->|<[^>]*>)/s', (string) $content, -1, PREG_SPLIT_DELIM_CAPTURE ) as $i => $piece ) {
				$out[] = array( 1 === $i % 2, (string) $piece );
			}
			return $out;
		}

		/**
		 * Work out a page change.
		 *
		 * @param array $in Input.
		 * @return array|WP_Error
		 */
		private static function plan_page_changes( $in ) {
			$post = get_post( isset( $in['page_id'] ) ? (int) $in['page_id'] : 0 );
			if ( ! $post || 'page' !== $post->post_type || 'trash' === $post->post_status ) {
				return new WP_Error( 'wp_easycart_site_page', __( 'There is no page with that id.', 'wp-easycart' ) );
			}
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				return new WP_Error( 'wp_easycart_site_page', __( 'This WordPress account can’t edit that page.', 'wp-easycart' ) );
			}
			$pieces   = self::text_pieces( $post->post_content );
			$changes  = array();
			$refused  = array();
			$replaces = array();
			foreach ( array_slice( isset( $in['replace'] ) ? (array) $in['replace'] : array(), 0, 20 ) as $one ) {
				$one   = (array) $one;
				$find  = isset( $one['find'] ) ? trim( wp_strip_all_tags( (string) $one['find'] ) ) : '';
				$with  = isset( $one['with'] ) ? trim( wp_strip_all_tags( (string) $one['with'] ) ) : '';
				$times = isset( $one['times'] ) ? max( 1, (int) $one['times'] ) : 1;
				if ( '' === $find ) {
					$refused[] = array(
						'key' => 'replace',
						'why' => __( 'Give the words to find.', 'wp-easycart' ),
					);
					continue;
				}
				$count   = 0;
				$context = array();
				foreach ( $pieces as $piece ) {
					if ( $piece[0] ) {
						continue;
					}
					$text = html_entity_decode( $piece[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					$at   = 0;
					while ( false !== ( $pos = strpos( $text, $find, $at ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- every match.
						++$count;
						$context[] = trim( ( $pos > 40 ? '…' : '' ) . substr( $text, max( 0, $pos - 40 ), min( 40, $pos ) ) . '[' . $find . ' → ' . $with . ']' . substr( $text, $pos + strlen( $find ), 40 ) );
						$at        = $pos + strlen( $find );
					}
				}
				if ( $count !== $times ) {
					$refused[] = array(
						'key' => 'replace',
						/* translators: 1: words, 2: times found, 3: times given */
						'why' => sprintf( __( '“%1$s” is on the page %2$d times, not %3$d ( words split by a link or a line break are not found ).', 'wp-easycart' ), $find, $count, $times ),
					);
					continue;
				}
				$replaces[] = array( $find, $with );
				$changes[]  = array(
					'key'   => 'replace',
					/* translators: %s: words */
					'label' => sprintf( __( 'Replace “%s”', 'wp-easycart' ), $find ),
					'from'  => $find,
					'to'    => $with,
					'where' => $context,
				);
			}
			$description = null;
			if ( array_key_exists( 'description', $in ) ) {
				$seo = class_exists( 'wp_easycart_product_schema' ) && method_exists( 'wp_easycart_product_schema', 'seo_plugin' ) ? wp_easycart_product_schema::seo_plugin() : '';
				if ( '' !== $seo ) {
					$refused[] = array(
						'key' => 'description',
						/* translators: %s: SEO plugin */
						'why' => sprintf( __( '%s writes the page’s description: change it there.', 'wp-easycart' ), method_exists( 'wp_easycart_product_schema', 'seo_plugin_name' ) ? wp_easycart_product_schema::seo_plugin_name( $seo ) : $seo ),
					);
				} else {
					$description = wp_easycart_site_look::description( (string) $in['description'] );
					$now         = (string) get_post_meta( $post->ID, wp_easycart_site_look::DESCRIPTION_META, true );
					if ( $description !== $now ) {
						$changes[] = array(
							'key'   => 'description',
							'label' => __( 'Description for search engines', 'wp-easycart' ),
							'from'  => $now,
							'to'    => $description,
						);
					} else {
						$description = null;
					}
				}
			}
			$content = $post->post_content;
			if ( $replaces ) {
				$content = '';
				foreach ( $pieces as $piece ) {
					if ( $piece[0] ) {
						$content .= $piece[1];
						continue;
					}
					$text = html_entity_decode( $piece[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					$new  = $text;
					foreach ( $replaces as $pair ) {
						$new = str_replace( $pair[0], $pair[1], $new );
					}
					$content .= $new === $text ? $piece[1] : esc_html( $new );
				}
			}
			return array(
				'post'        => $post,
				'content'     => $content,
				'description' => $description,
				'changes'     => $changes,
				'refused'     => $refused,
				'fingerprint' => md5( $post->post_modified_gmt . md5( $post->post_content ) . wp_json_encode( $changes ) ),
			);
		}

		/**
		 * Preview-site-page-changes.
		 *
		 * @param array $in Input.
		 * @return array|WP_Error
		 */
		public static function preview_page_changes( $in ) {
			$plan = self::plan_page_changes( $in );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
			$data = array(
				'page_id'   => (int) $plan['post']->ID,
				'title'     => get_the_title( $plan['post'] ),
				'published' => 'publish' === $plan['post']->post_status,
				'changes'   => $plan['changes'],
				'refused'   => $plan['refused'],
			);
			if ( ! $plan['changes'] ) {
				return wp_easycart_abilities::answer( $plan['refused'] ? __( 'Nothing can change as asked; see refused.', 'wp-easycart' ) : __( 'Nothing would change.', 'wp-easycart' ), $data );
			}
			$data['plan_id'] = wp_easycart_abilities::plan_save( 'site-page', $in, $plan['fingerprint'] );
			return wp_easycart_abilities::answer(
				/* translators: 1: changes, 2: page */
				sprintf( _n( '%1$d change to %2$s. Show it to the store owner, then update-site-page with the plan_id.', '%1$d changes to %2$s. Show them to the store owner, then update-site-page with the plan_id.', count( $plan['changes'] ), 'wp-easycart' ), count( $plan['changes'] ), $data['title'] ) . ( $plan['refused'] ? ' ' . __( 'Some were refused; see refused.', 'wp-easycart' ) : '' ),
				$data
			);
		}

		/**
		 * Update-site-page.
		 *
		 * @param array $in plan_id.
		 * @return array|WP_Error
		 */
		public static function update_page( $in ) {
			$saved = wp_easycart_abilities::plan_get( isset( $in['plan_id'] ) ? $in['plan_id'] : '', 'site-page' );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$plan = self::plan_page_changes( $saved['args'] );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
			if ( $plan['fingerprint'] !== $saved['fingerprint'] ) {
				return new WP_Error( 'wp_easycart_plan_moved', __( 'The page changed since the preview. Run preview-site-page-changes again.', 'wp-easycart' ) );
			}
			$post = $plan['post'];
			$old  = array(
				'content'     => (string) $post->post_content,
				'title'       => (string) $post->post_title,
				'description' => (string) get_post_meta( $post->ID, wp_easycart_site_look::DESCRIPTION_META, true ),
			);
			if ( $plan['content'] !== $post->post_content ) {
				if ( function_exists( 'wp_save_post_revision' ) ) {
					wp_save_post_revision( $post->ID ); /* the page as it was, in its revisions */
				}
				$done = wp_update_post(
					wp_slash(
						array(
							'ID'           => (int) $post->ID,
							'post_content' => $plan['content'],
						)
					),
					true
				);
				if ( is_wp_error( $done ) ) {
					return $done;
				}
			} else {
				$old = array(
					'description_only' => true,
					'description'      => $old['description'],
				);
			}
			if ( null !== $plan['description'] ) {
				wp_easycart_site_look::put_description( $post->ID, $plan['description'] );
			}
			self::note_post(
				array(
					'id'  => (int) $post->ID,
					'old' => $old,
				),
				/* translators: %s: page title */
				sprintf( __( '%s: page changed', 'wp-easycart' ), get_the_title( $post ) ),
				(string) get_post_field( 'post_content', $post->ID, 'raw' )
			);
			$batch = wp_easycart_abilities::commit();
			wp_easycart_abilities::plan_drop( $saved['id'] );
			return wp_easycart_abilities::answer(
				/* translators: %s: page title */
				sprintf( __( 'Changed %s. Recent changes lists it with Undo.', 'wp-easycart' ), get_the_title( $post ) ),
				array(
					'page_id' => (int) $post->ID,
					'changed' => $plan['changes'],
					'batch'   => $batch,
				),
				array( __( 'The page', 'wp-easycart' ) => get_permalink( (int) $post->ID ) )
			);
		}

		/**
		 * Note a saved template, part, menu or page for Recent changes.
		 *
		 * @param array  $done    id, old.
		 * @param string $label   What.
		 * @param string $content What was written.
		 */
		private static function note_post( $done, $label, $content ) {
			wp_easycart_settings_history::note(
				array(
					'kind'     => 'site_post',
					'key'      => 'site:post:' . (int) $done['id'],
					'label'    => $label,
					'old'      => $done['old'],
					'new'      => md5( $content ),
					'old_text' => null === $done['old'] ? __( 'Not there', 'wp-easycart' ) : __( 'As it was', 'wp-easycart' ),
					'new_text' => null === $done['old'] ? __( 'Made', 'wp-easycart' ) : __( 'Changed', 'wp-easycart' ),
				)
			);
		}

		/**
		 * The store templates: the header, the page title ( store pages ) and the content at the wide width, the footer.
		 *
		 * @param bool $title With the page title ( Store, Cart, Account ); product pages print their own.
		 * @return string
		 */
		private static function store_template_markup( $title ) {
			$s     = 'wp_easycart_site_look';
			$inner = ( $title ? $s::block(
				'post-title',
				array(
					'level' => 1,
					'align' => 'wide',
				)
			) . "\n" : '' ) . $s::block(
				'post-content',
				array(
					'align'  => 'wide',
					'layout' => array( 'type' => 'default' ),
				)
			);
			$main  = $s::block(
				'group',
				array(
					'tagName' => 'main',
					'style'   => array(
						'spacing' => array(
							'padding' => array(
								'top'    => 'var:preset|spacing|50',
								'bottom' => 'var:preset|spacing|60',
							),
						),
					),
					'layout'  => array( 'type' => 'constrained' ),
				),
				'<main class="wp-block-group" style="padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--60)">' . "\n" . $inner . "\n" . '</main>'
			);
			return $s::block(
				'template-part',
				array(
					'slug'    => 'header',
					'tagName' => 'header',
				)
			) . "\n\n" . $main . "\n\n" . $s::block(
				'template-part',
				array(
					'slug'    => 'footer',
					'tagName' => 'footer',
				)
			);
		}

		/* ---- Pages ---- */

		/**
		 * Work out the pages.
		 *
		 * @param array $in Input.
		 * @return array pages ( role => title, content, sections, post_id ), refused
		 */
		private static function plan_pages( $in ) {
			$s        = 'wp_easycart_site_look';
			$existing = $s::site_pages();
			$pages    = array();
			$refused  = array();
			$store    = (int) get_option( 'ec_option_storepage' );
			$shop_url = $store ? get_permalink( $store ) : home_url( '/' );
			$text     = function ( $value ) {
				return trim( sanitize_textarea_field( (string) $value ) );
			};
			$paras    = function ( $value ) use ( $text, $s ) {
				$out = array();
				foreach ( preg_split( '/\n\s*\n/', $text( $value ) ) as $p ) {
					if ( '' !== trim( $p ) ) {
						$out[] = $s::paragraph( nl2br( esc_html( trim( $p ) ), false ) );
					}
				}
				return implode( "\n\n", $out );
			};
			$photo    = function ( $id, $key ) use ( &$refused ) {
				$id = (int) $id;
				if ( $id && ! wp_attachment_is_image( $id ) ) {
					$refused[] = array(
						'key' => $key,
						/* translators: %d: id */
						'why' => sprintf( __( 'Media %d is not an image in the media library.', 'wp-easycart' ), $id ),
					);
					return 0;
				}
				return $id;
			};
			foreach ( array( 'home', 'about', 'contact', 'faq' ) as $role ) {
				if ( empty( $in[ $role ] ) || ! is_array( $in[ $role ] ) ) {
					continue;
				}
				if ( isset( $existing[ $role ] ) && 'draft' !== $existing[ $role ]->post_status ) {
					$refused[] = array(
						'key' => $role,
						/* translators: %s: page title */
						'why' => sprintf( __( '%s is published: the store owner changes it in the editor now.', 'wp-easycart' ), $existing[ $role ]->post_title ),
					);
					continue;
				}
				$p        = $in[ $role ];
				$sections = array();
				$blocks   = array();
				if ( 'home' === $role ) {
					$headline = $text( isset( $p['headline'] ) ? $p['headline'] : '' );
					if ( '' === $headline ) {
						$refused[] = array(
							'key' => 'home.headline',
							'why' => __( 'The home page needs a headline ( the one-line promise ).', 'wp-easycart' ),
						);
						continue;
					}
					$image      = $photo( isset( $p['image_id'] ) ? $p['image_id'] : 0, 'home.image_id' );
					$hero       = $s::heading( $headline, 1, 'center' ) . "\n" . ( '' !== $text( isset( $p['text'] ) ? $p['text'] : '' ) ? $s::paragraph( esc_html( $text( $p['text'] ) ), 'center' ) . "\n" : '' ) . $s::button( '' !== $text( isset( $p['button_label'] ) ? $p['button_label'] : '' ) ? $text( $p['button_label'] ) : __( 'Shop now', 'wp-easycart' ), $shop_url, 'center' );
					$blocks[]   = $image ? $s::cover( $image, $hero, 40 ) : $s::group(
						$hero,
						array(
							'align'      => 'full',
							'background' => 'wpec-primary',
							'text'       => 'wpec-on-primary',
							'padding'    => '80',
						)
					);
					$sections[] = $image ? __( 'Photo with the promise and a shop button', 'wp-easycart' ) : __( 'The promise and a shop button', 'wp-easycart' );
					$ids        = array();
					global $wpdb;
					foreach ( isset( $p['featured_product_ids'] ) ? (array) $p['featured_product_ids'] : array() as $id ) {
						if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', (int) $id ) ) ) {
							$ids[] = (int) $id;
						} else {
							$refused[] = array(
								'key' => 'home.featured_product_ids',
								/* translators: %d: id */
								'why' => sprintf( __( 'No product has id %d.', 'wp-easycart' ), (int) $id ),
							);
						}
					}
					if ( $ids ) {
						$cols     = min( 4, max( 2, count( $ids ) ) );
						$blocks[] = $s::group(
							$s::heading( '' !== $text( isset( $p['featured_title'] ) ? $p['featured_title'] : '' ) ? $text( $p['featured_title'] ) : __( 'Shop our favorites', 'wp-easycart' ), 2, 'center' ) . "\n" . $s::shortcode( '[ec_product productid="' . implode( ',', $ids ) . '" columns="' . $cols . '" cols_desktop="' . $cols . '" cols_tablet="2" cols_mobile="2" cols_mobile_small="1"]' ) . "\n" . $s::button( __( 'See everything', 'wp-easycart' ), $shop_url, 'center' ),
							array(
								'align'   => 'wide',
								'padding' => '60',
							)
						);
						/* translators: %d: products */
						$sections[] = sprintf( _n( '%d featured product', '%d featured products', count( $ids ), 'wp-easycart' ), count( $ids ) );
					}
					$story = $text( isset( $p['story_text'] ) ? $p['story_text'] : '' );
					if ( '' !== $story ) {
						$simage     = $photo( isset( $p['story_image_id'] ) ? $p['story_image_id'] : 0, 'home.story_image_id' );
						$words      = $s::heading( '' !== $text( isset( $p['story_title'] ) ? $p['story_title'] : '' ) ? $text( $p['story_title'] ) : __( 'Our story', 'wp-easycart' ) ) . "\n" . $paras( $story ) . ( isset( $existing['about'] ) || ! empty( $in['about'] ) ? "\n" . $s::button( __( 'More about us', 'wp-easycart' ), isset( $existing['about'] ) ? get_permalink( $existing['about'] ) : home_url( '/about/' ) ) : '' );
						$blocks[]   = $s::group(
							$simage ? $s::columns( array( $s::image( $simage, '4/3' ), $words ) ) : $words,
							array(
								'align'      => 'full',
								'background' => 'wpec-surface',
								'padding'    => '70',
							)
						);
						$sections[] = __( 'The story', 'wp-easycart' );
					}
					$ways = array();
					foreach ( isset( $p['ways'] ) ? (array) $p['ways'] : array() as $way ) {
						$way   = (array) $way;
						$title = $text( isset( $way['title'] ) ? $way['title'] : '' );
						if ( '' !== $title ) {
							$ways[] = $s::heading( $title, 3 ) . "\n" . $paras( isset( $way['text'] ) ? $way['text'] : '' );
						}
					}
					if ( $ways ) {
						$blocks[] = $s::group(
							$s::heading( '' !== $text( isset( $p['ways_title'] ) ? $p['ways_title'] : '' ) ? $text( $p['ways_title'] ) : __( 'How to get it', 'wp-easycart' ), 2, 'center' ) . "\n" . $s::columns( $ways ),
							array(
								'align'   => 'wide',
								'padding' => '60',
							)
						);
						/* translators: %d: ways */
						$sections[] = sprintf( _n( '%d way to get it', '%d ways to get it', count( $ways ), 'wp-easycart' ), count( $ways ) );
					}
					$closing = $text( isset( $p['closing_title'] ) ? $p['closing_title'] : '' );
					if ( '' !== $closing ) {
						$blocks[]   = $s::group(
							$s::heading( $closing, 2, 'center' ) . "\n" . ( '' !== $text( isset( $p['closing_text'] ) ? $p['closing_text'] : '' ) ? $s::paragraph( esc_html( $text( $p['closing_text'] ) ), 'center' ) . "\n" : '' ) . $s::button( __( 'Shop now', 'wp-easycart' ), $shop_url, 'center' ),
							array(
								'align'      => 'full',
								'background' => 'wpec-primary',
								'text'       => 'wpec-on-primary',
								'padding'    => '70',
							)
						);
						$sections[] = __( 'A closing line with a shop button', 'wp-easycart' );
					}
					$title = __( 'Home', 'wp-easycart' );
				} elseif ( 'about' === $role ) {
					$image = $photo( isset( $p['image_id'] ) ? $p['image_id'] : 0, 'about.image_id' );
					if ( $image ) {
						$blocks[]   = $s::image( $image, '3/2' );
						$sections[] = __( 'Photo', 'wp-easycart' );
					}
					$words = array();
					foreach ( isset( $p['paragraphs'] ) ? (array) $p['paragraphs'] : array() as $para ) {
						if ( '' !== $text( $para ) ) {
							$words[] = $s::paragraph( esc_html( $text( $para ) ) );
						}
					}
					if ( ! $words ) {
						$refused[] = array(
							'key' => 'about.paragraphs',
							'why' => __( 'The about page needs the story ( paragraphs ).', 'wp-easycart' ),
						);
						continue;
					}
					$blocks[] = implode( "\n\n", $words );
					/* translators: %d: paragraphs */
					$sections[] = sprintf( _n( '%d paragraph', '%d paragraphs', count( $words ), 'wp-easycart' ), count( $words ) );
					$blocks[]   = $s::button( __( 'Visit the shop', 'wp-easycart' ), $shop_url );
					$title      = '' !== $text( isset( $p['title'] ) ? $p['title'] : '' ) ? $text( $p['title'] ) : __( 'About', 'wp-easycart' );
				} elseif ( 'contact' === $role ) {
					if ( '' !== $text( isset( $p['intro'] ) ? $p['intro'] : '' ) ) {
						$blocks[] = $paras( $p['intro'] );
					}
					$lines = array();
					$email = isset( $p['email'] ) ? sanitize_email( (string) $p['email'] ) : '';
					if ( $email ) {
						$lines[] = $s::heading( __( 'Email', 'wp-easycart' ), 3 ) . "\n" . $s::paragraph( '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>' );
					}
					if ( '' !== $text( isset( $p['phone'] ) ? $p['phone'] : '' ) ) {
						$phone   = $text( $p['phone'] );
						$lines[] = $s::heading( __( 'Phone', 'wp-easycart' ), 3 ) . "\n" . $s::paragraph( '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $phone ) ) . '">' . esc_html( $phone ) . '</a>' );
					}
					if ( '' !== $text( isset( $p['address'] ) ? $p['address'] : '' ) ) {
						$lines[] = $s::heading( __( 'Where', 'wp-easycart' ), 3 ) . "\n" . $s::paragraph( nl2br( esc_html( $text( $p['address'] ) ), false ) );
					}
					$hours = $text( isset( $p['hours'] ) ? $p['hours'] : '' );
					if ( preg_match( '/^store(?::\s*(restaurant|retail|preorder))?$/i', $hours, $card ) && class_exists( 'wp_easycart_store_hours' ) ) {
						/* 6.0.7 ( Batch 7 ): the store schedule's hours, which follow every change ( [ec_store_hours] ). */
						$lines[] = $s::heading( __( 'When', 'wp-easycart' ), 3 ) . "\n" . $s::block( 'shortcode', array(), '[ec_store_hours' . ( ! empty( $card[1] ) ? ' card="' . strtolower( $card[1] ) . '"' : '' ) . ']' );
					} elseif ( '' !== $hours ) {
						$lines[] = $s::heading( __( 'When', 'wp-easycart' ), 3 ) . "\n" . $s::paragraph( nl2br( esc_html( $hours ), false ) );
					}
					if ( ! $lines ) {
						$refused[] = array(
							'key' => 'contact',
							'why' => __( 'The contact page needs at least an email, a phone, where or when.', 'wp-easycart' ),
						);
						continue;
					}
					$blocks[] = $s::columns( $lines, '' );
					/* translators: %s: the ways to reach the store */
					$sections[] = sprintf( __( 'How to reach you: %s', 'wp-easycart' ), implode( ', ', array_filter( array( $email ? __( 'email', 'wp-easycart' ) : '', ! empty( $p['phone'] ) ? __( 'phone', 'wp-easycart' ) : '', ! empty( $p['address'] ) ? __( 'where', 'wp-easycart' ) : '', ! empty( $p['hours'] ) ? __( 'when', 'wp-easycart' ) : '' ) ) ) );
					$title      = '' !== $text( isset( $p['title'] ) ? $p['title'] : '' ) ? $text( $p['title'] ) : __( 'Contact', 'wp-easycart' );
				} else {
					$items = array();
					foreach ( isset( $p['items'] ) ? (array) $p['items'] : array() as $item ) {
						$item = (array) $item;
						$q    = $text( isset( $item['question'] ) ? $item['question'] : '' );
						$a    = $text( isset( $item['answer'] ) ? $item['answer'] : '' );
						if ( '' !== $q && '' !== $a ) {
							$items[] = $s::details( $q, $a );
						}
					}
					if ( ! $items ) {
						$refused[] = array(
							'key' => 'faq.items',
							'why' => __( 'The FAQ page needs questions with answers.', 'wp-easycart' ),
						);
						continue;
					}
					$blocks[] = implode( "\n\n", $items );
					/* translators: %d: questions */
					$sections[] = sprintf( _n( '%d question', '%d questions', count( $items ), 'wp-easycart' ), count( $items ) );
					$title      = '' !== $text( isset( $p['title'] ) ? $p['title'] : '' ) ? $text( $p['title'] ) : __( 'Questions and answers', 'wp-easycart' );
				}
				$content     = implode( "\n\n", array_filter( $blocks ) );
				$description = $text( isset( $p['description'] ) ? $p['description'] : '' );
				if ( '' === $description ) {
					/* The page's first paragraph, else its title and the site's name. */
					$description = preg_match( '/<p[^>]*>(.*?)<\/p>/s', $content, $first ) ? $first[1] : $title . ' – ' . get_option( 'blogname' );
				}
				$pages[ $role ] = array(
					'title'       => $title,
					'content'     => $content,
					'sections'    => $sections,
					'description' => wp_easycart_site_look::description( $description ),
					'post_id'     => isset( $existing[ $role ] ) ? (int) $existing[ $role ]->ID : 0,
				);
			}
			$store = (int) get_option( 'ec_option_storepage' );
			if ( $store && '' !== $text( isset( $in['store_description'] ) ? $in['store_description'] : '' ) ) {
				$pages['store'] = array(
					'title'       => get_the_title( $store ),
					'content'     => '',
					'sections'    => array( __( 'Its description for search engines', 'wp-easycart' ) ),
					'description' => wp_easycart_site_look::description( $text( $in['store_description'] ) ),
					'post_id'     => $store,
				);
			}
			/* 6.0.7: a page that is there already ( the store page, a page drafted before ) is written only by a user WordPress lets
			   edit it. */
			foreach ( $pages as $role => $page ) {
				if ( $page['post_id'] && ! current_user_can( 'edit_post', (int) $page['post_id'] ) ) {
					$refused[] = array(
						'key' => $role,
						/* translators: %s: page title */
						'why' => sprintf( __( 'The WordPress user the assistant signs in as can’t edit the page “%s”.', 'wp-easycart' ), $page['title'] ),
					);
					unset( $pages[ $role ] );
				}
			}
			return array(
				'pages'   => $pages,
				'refused' => $refused,
			);
		}

		/**
		 * Preview pages.
		 *
		 * @param array $in Input.
		 * @return array
		 */
		public static function preview_pages( $in ) {
			$plan  = self::plan_pages( $in );
			$shown = array();
			foreach ( $plan['pages'] as $role => $page ) {
				if ( 'store' === $role ) {
					$action = __( 'describe the store page for search engines ( its content stays as it is )', 'wp-easycart' );
				} else {
					$action = $page['post_id'] ? __( 'rewrite the draft', 'wp-easycart' ) : __( 'draft a new page', 'wp-easycart' );
				}
				$shown[] = array(
					'role'        => $role,
					'title'       => $page['title'],
					'action'      => $action,
					'sections'    => $page['sections'],
					'description' => $page['description'],
				);
			}
			$data = array(
				'pages'   => $shown,
				'refused' => $plan['refused'],
			);
			if ( ! $plan['pages'] ) {
				return wp_easycart_abilities::answer( __( 'No page to draft.', 'wp-easycart' ), $data );
			}
			$data['plan_id'] = wp_easycart_abilities::plan_save( 'site-pages', $in, wp_easycart_abilities::fingerprint( $plan['pages'] ) );
			return wp_easycart_abilities::answer(
				/* translators: %d: pages */
				sprintf( _n( '%d page to draft. Show it to the store owner, then create-site-pages with the plan_id.', '%d pages to draft. Show them to the store owner, then create-site-pages with the plan_id.', count( $plan['pages'] ), 'wp-easycart' ), count( $plan['pages'] ) ),
				$data
			);
		}

		/**
		 * Draft the previewed pages.
		 *
		 * @param array $in plan_id.
		 * @return array|WP_Error
		 */
		public static function create_pages( $in ) {
			$saved = wp_easycart_abilities::plan_get( isset( $in['plan_id'] ) ? $in['plan_id'] : '', 'site-pages' );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$plan = self::plan_pages( $saved['args'] );
			if ( wp_easycart_abilities::fingerprint( $plan['pages'] ) !== $saved['fingerprint'] ) {
				return new WP_Error( 'wp_easycart_plan_moved', __( 'The pages changed since the preview. Run preview-site-pages again.', 'wp-easycart' ) );
			}
			$made      = array();
			$errors    = array();
			$no_title  = wp_easycart_site_look::block_theme() && function_exists( 'get_block_template' ) && get_block_template( wp_easycart_site_look::stylesheet() . '//page-no-title' );
			$described = array();
			foreach ( $plan['pages'] as $role => $page ) {
				$old = null;
				if ( 'store' === $role ) {
					// The store page keeps its content: only its description for search engines is written.
					$post = get_post( $page['post_id'] );
					if ( ! $post ) {
						continue;
					}
					self::note_post(
						array(
							'id'  => (int) $post->ID,
							'old' => array(
								'description'      => (string) get_post_meta( (int) $post->ID, wp_easycart_site_look::DESCRIPTION_META, true ),
								'description_only' => true,
							),
						),
						/* translators: %s: page title */
						sprintf( __( 'Search description: %s', 'wp-easycart' ), $page['title'] ),
						(string) $post->post_content
					);
					update_post_meta( (int) $post->ID, wp_easycart_site_look::DESCRIPTION_META, $page['description'] );
					$described[] = array(
						'role'        => $role,
						'id'          => (int) $post->ID,
						'title'       => $page['title'],
						'description' => $page['description'],
					);
					continue;
				}
				$args = array(
					'post_type'    => 'page',
					'post_name'    => $role, // home, about, contact, faq ( WordPress keeps it unique ).
					'post_title'   => $page['title'],
					'post_content' => $page['content'],
					'post_status'  => 'draft',
				);
				if ( $page['post_id'] ) {
					$post       = get_post( $page['post_id'] );
					$old        = array(
						'content'     => (string) $post->post_content,
						'title'       => (string) $post->post_title,
						'description' => (string) get_post_meta( (int) $post->ID, wp_easycart_site_look::DESCRIPTION_META, true ),
					);
					$args['ID'] = $page['post_id'];
					$id         = wp_update_post( wp_slash( $args ), true );
				} else {
					$id = wp_insert_post( wp_slash( $args ), true );
				}
				if ( is_wp_error( $id ) ) {
					$errors[] = $page['title'] . ': ' . $id->get_error_message();
					continue;
				}
				update_post_meta( (int) $id, wp_easycart_site_look::PAGE_META, $role );
				update_post_meta( (int) $id, wp_easycart_site_look::DESCRIPTION_META, $page['description'] );
				if ( 'home' === $role && $no_title ) {
					update_post_meta( (int) $id, '_wp_page_template', 'page-no-title' );
				}
				self::note_post(
					array(
						'id'  => (int) $id,
						'old' => $old,
					),
					/* translators: %s: page title */
					sprintf( __( 'Page: %s', 'wp-easycart' ), $page['title'] ),
					$page['content']
				);
				$made[] = array(
					'role'        => $role,
					'id'          => (int) $id,
					'title'       => $page['title'],
					'status'      => 'draft',
					'description' => $page['description'],
					'edit'        => admin_url( 'post.php?post=' . (int) $id . '&action=edit' ),
					'preview'     => get_preview_post_link( (int) $id ),
				);
			}
			$batch = wp_easycart_abilities::commit();
			wp_easycart_abilities::plan_drop( $saved['id'] );
			$links = array();
			foreach ( $made as $page ) {
				/* translators: %s: page title */
				$links[ sprintf( __( 'Read and publish: %s', 'wp-easycart' ), $page['title'] ) ] = $page['edit'];
			}
			$summary = $made ? sprintf(
				/* translators: %d: pages */
				_n( '%d page drafted. It isn’t published: the store owner reads it and publishes it.', '%d pages drafted. They aren’t published: the store owner reads them and publishes them.', count( $made ), 'wp-easycart' ),
				count( $made )
			) : '';
			if ( isset( $plan['pages']['home'] ) ) {
				$summary .= ' ' . __( 'Once the Home page is published it becomes the site’s home page.', 'wp-easycart' );
			}
			if ( $described ) {
				$summary .= ' ' . __( 'The store page has a description for search engines now.', 'wp-easycart' );
			}
			return wp_easycart_abilities::answer(
				trim( $summary ),
				array(
					'pages'     => $made,
					'described' => $described,
					'refused'   => $plan['refused'],
					'errors'    => $errors,
					'batch'     => $batch,
				),
				$links
			);
		}

		/* ---- Photos ---- */

		/**
		 * Write photos' alt text, title and caption.
		 *
		 * @param array $in photos.
		 * @return array|WP_Error
		 */
		public static function update_media( $in ) {
			$photos = array_values( isset( $in['photos'] ) ? (array) $in['photos'] : array() );
			if ( ! $photos || count( $photos ) > 50 ) {
				return new WP_Error( 'wp_easycart_media_count', __( 'Give 1 to 50 photos.', 'wp-easycart' ) );
			}
			$changed = array();
			$refused = array();
			foreach ( $photos as $photo ) {
				$photo = (array) $photo;
				$id    = isset( $photo['id'] ) ? (int) $photo['id'] : 0;
				if ( ! $id || ! wp_attachment_is_image( $id ) || ! current_user_can( 'edit_post', $id ) ) {
					$refused[] = array(
						'id'  => $id,
						'why' => __( 'Not an image in the media library this user can edit.', 'wp-easycart' ),
					);
					continue;
				}
				$post = get_post( $id );
				$old  = array(
					'alt'     => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
					'title'   => (string) $post->post_title,
					'caption' => (string) $post->post_excerpt,
				);
				$new  = $old;
				foreach ( array( 'alt', 'title', 'caption' ) as $key ) {
					if ( isset( $photo[ $key ] ) ) {
						$new[ $key ] = trim( sanitize_text_field( (string) $photo[ $key ] ) );
					}
				}
				if ( $new === $old ) {
					continue;
				}
				update_post_meta( $id, '_wp_attachment_image_alt', $new['alt'] );
				if ( $new['title'] !== $old['title'] || $new['caption'] !== $old['caption'] ) {
					wp_update_post(
						wp_slash(
							array(
								'ID'           => $id,
								'post_title'   => $new['title'],
								'post_excerpt' => $new['caption'],
							)
						)
					);
				}
				wp_easycart_settings_history::note(
					array(
						'kind'     => 'site_media',
						'key'      => 'media:' . $id,
						/* translators: %s: photo title */
						'label'    => sprintf( __( 'Photo: %s', 'wp-easycart' ), '' !== $new['title'] ? $new['title'] : $id ),
						'old'      => $old,
						'new'      => $new,
						'old_text' => $old['alt'],
						'new_text' => $new['alt'],
					)
				);
				$changed[] = array(
					'id'  => $id,
					'alt' => $new['alt'],
				);
			}
			$batch = wp_easycart_abilities::commit();
			return wp_easycart_abilities::answer(
				/* translators: %d: photos */
				sprintf( _n( '%d photo described. Recent changes lists it with Undo.', '%d photos described. Recent changes lists them with Undo.', count( $changed ), 'wp-easycart' ), count( $changed ) ),
				array(
					'changed' => $changed,
					'refused' => $refused,
					'batch'   => $batch,
				)
			);
		}

		/* ---- Menu and footer ---- */

		/**
		 * Work out the menu and footer.
		 *
		 * @param array $in Input.
		 * @return array header ( items, cart_icon ) or null, footer ( columns, bottom ) or null, shown, refused
		 */
		private static function plan_menu( $in ) {
			$refused = array();
			$shown   = array();
			$header  = null;
			$footer  = null;
			if ( ! wp_easycart_site_look::block_theme() ) {
				$refused[] = array(
					'key' => 'theme',
					'why' => __( 'This is a classic theme: its menus are in Appearance › Menus.', 'wp-easycart' ),
				);
				return compact( 'header', 'footer', 'shown', 'refused' );
			}
			if ( ! empty( $in['header'] ) && is_array( $in['header'] ) ) {
				$items = array();
				foreach ( isset( $in['header']['items'] ) ? (array) $in['header']['items'] : array() as $at => $item ) {
					$link = self::link( $item );
					if ( is_wp_error( $link ) ) {
						$refused[] = array(
							'key' => 'header.items.' . $at,
							'why' => $link->get_error_message(),
						);
						continue;
					}
					$items[] = $link;
				}
				$cart   = ! isset( $in['header']['cart_icon'] ) || ! empty( $in['header']['cart_icon'] );
				$notice = array_key_exists( 'notice', $in['header'] ) ? self::notice_text( $in['header']['notice'] ) : self::current_notice();
				if ( $items || $cart ) {
					$header = array(
						'items'     => $items,
						'cart_icon' => $cart,
						'notice'    => $notice,
					);
					if ( '' !== $notice ) {
						$shown[] = array(
							'part'  => 'header',
							'label' => __( 'Bar above the header', 'wp-easycart' ),
							'to'    => $notice,
							'note'  => self::has_primary() ? '' : __( 'it takes the site’s primary color once apply-site-look sets the colors', 'wp-easycart' ),
						);
					}
					foreach ( $items as $item ) {
						$shown[] = array(
							'part'  => 'header',
							'label' => $item['label'],
							'to'    => $item['url'],
							'note'  => 'publish' === $item['status'] || '' === $item['type'] ? '' : __( 'hidden until it is published', 'wp-easycart' ),
						);
					}
					if ( $cart ) {
						$shown[] = array(
							'part'  => 'header',
							'label' => __( 'Cart icon with its count', 'wp-easycart' ),
							'to'    => get_permalink( (int) get_option( 'ec_option_cartpage' ) ),
							'note'  => '',
						);
					}
				}
			}
			if ( ! empty( $in['footer'] ) && is_array( $in['footer'] ) ) {
				$columns = array();
				foreach ( isset( $in['footer']['columns'] ) ? (array) $in['footer']['columns'] : array() as $ci => $column ) {
					$column = (array) $column;
					$title  = isset( $column['title'] ) ? trim( sanitize_text_field( (string) $column['title'] ) ) : '';
					$lines  = array();
					foreach ( isset( $column['lines'] ) ? (array) $column['lines'] : array() as $line ) {
						$line = trim( sanitize_text_field( (string) $line ) );
						if ( '' !== $line ) {
							$lines[] = $line;
						}
					}
					$links = array();
					foreach ( isset( $column['links'] ) ? (array) $column['links'] : array() as $li => $item ) {
						$link = self::link( $item );
						if ( is_wp_error( $link ) ) {
							$refused[] = array(
								'key' => 'footer.columns.' . $ci . '.links.' . $li,
								'why' => $link->get_error_message(),
							);
							continue;
						}
						$links[] = $link;
					}
					if ( '' === $title && ! $lines && ! $links ) {
						continue;
					}
					$columns[] = array(
						'title' => $title,
						'lines' => $lines,
						'links' => $links,
					);
					/* 6.0.7 ( case study L21 ): links to drafts are marked here as in the header; a column of nothing but them shows
					   its heading alone until one is published. */
					$hidden = array();
					foreach ( $links as $one ) {
						if ( isset( $one['status'] ) && 'publish' !== $one['status'] && '' !== $one['type'] ) {
							$hidden[] = $one['label'];
						}
					}
					$note = '';
					if ( $hidden && ! $lines && count( $hidden ) === count( $links ) ) {
						$note = __( 'every link here is to a draft: the column shows only its heading until one is published', 'wp-easycart' );
					} elseif ( $hidden ) {
						/* translators: %s: link names */
						$note = sprintf( __( 'hidden until published: %s', 'wp-easycart' ), implode( ', ', $hidden ) );
					}
					$shown[] = array(
						'part'  => 'footer',
						'label' => '' !== $title ? $title : __( 'A column', 'wp-easycart' ),
						'to'    => implode( ' · ', array_merge( $lines, wp_list_pluck( $links, 'label' ) ) ),
						'note'  => $note,
					);
				}
				$bottom = isset( $in['footer']['bottom'] ) ? trim( sanitize_text_field( (string) $in['footer']['bottom'] ) ) : '';
				if ( $columns || '' !== $bottom ) {
					$footer = array(
						'columns' => array_slice( $columns, 0, 4 ),
						'bottom'  => $bottom,
					);
					if ( '' !== $bottom ) {
						$shown[] = array(
							'part'  => 'footer',
							'label' => __( 'Bottom line', 'wp-easycart' ),
							'to'    => $bottom,
							'note'  => '',
						);
					}
				}
			}
			return compact( 'header', 'footer', 'shown', 'refused' );
		}

		/**
		 * Preview the menu and footer.
		 *
		 * @param array $in Input.
		 * @return array
		 */
		public static function preview_menu( $in ) {
			$plan = self::plan_menu( $in );
			$data = array(
				'shown'   => $plan['shown'],
				'refused' => $plan['refused'],
			);
			if ( ! $plan['header'] && ! $plan['footer'] ) {
				return wp_easycart_abilities::answer( __( 'Nothing would change.', 'wp-easycart' ), $data );
			}
			$data['plan_id'] = wp_easycart_abilities::plan_save( 'site-menu', $in, wp_easycart_abilities::fingerprint( array( $plan['header'], $plan['footer'] ) ) );
			return wp_easycart_abilities::answer( __( 'Show the menu and footer to the store owner, then set-site-menu with the plan_id.', 'wp-easycart' ), $data );
		}

		/**
		 * Set the menu and footer.
		 *
		 * @param array $in plan_id.
		 * @return array|WP_Error
		 */
		public static function set_menu( $in ) {
			$saved = wp_easycart_abilities::plan_get( isset( $in['plan_id'] ) ? $in['plan_id'] : '', 'site-menu' );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$plan = self::plan_menu( $saved['args'] );
			if ( wp_easycart_abilities::fingerprint( array( $plan['header'], $plan['footer'] ) ) !== $saved['fingerprint'] ) {
				return new WP_Error( 'wp_easycart_plan_moved', __( 'The site changed since the preview. Run preview-site-menu again.', 'wp-easycart' ) );
			}
			$s      = 'wp_easycart_site_look';
			$errors = array();
			if ( $plan['header'] ) {
				$links = array();
				foreach ( $plan['header']['items'] as $item ) {
					$links[] = $s::nav_link( $item['label'], $item['url'], $item['id'], $item['type'] );
				}
				$nav = $s::save_header_nav( implode( "\n", $links ) );
				if ( is_wp_error( $nav ) ) {
					$errors[] = $nav->get_error_message();
				} else {
					self::note_post( $nav, __( 'Header menu', 'wp-easycart' ), implode( "\n", $links ) );
					$content = self::header_markup( (int) $nav['id'], $plan['header']['cart_icon'], $plan['header']['notice'] );
					$done    = $s::save_theme_post( 'wp_template_part', 'header', __( 'Header', 'wp-easycart' ), $content, 'header' );
					if ( is_wp_error( $done ) ) {
						$errors[] = $done->get_error_message();
					} else {
						self::note_post( $done, __( 'Header', 'wp-easycart' ), $content );
					}
				}
			}
			if ( $plan['footer'] ) {
				$content = self::footer_markup( $plan['footer'] );
				$done    = $s::save_theme_post( 'wp_template_part', 'footer', __( 'Footer', 'wp-easycart' ), $content, 'footer' );
				if ( is_wp_error( $done ) ) {
					$errors[] = $done->get_error_message();
				} else {
					self::note_post( $done, __( 'Footer', 'wp-easycart' ), $content );
				}
			}
			$batch = wp_easycart_abilities::commit();
			wp_easycart_abilities::plan_drop( $saved['id'] );
			return wp_easycart_abilities::answer(
				( $errors ? __( 'Some of it was set; see errors.', 'wp-easycart' ) : __( 'The menu and footer are set. Recent changes lists them; undo-change with this batch puts the theme’s own back.', 'wp-easycart' ) ),
				array(
					'shown'  => $plan['shown'],
					'errors' => $errors,
					'batch'  => $batch,
				),
				array(
					__( 'The site', 'wp-easycart' ) => home_url( '/' ),
				)
			);
		}

		/**
		 * The header: the logo ( else the title ), the menu and the cart icon, at the wide width as block themes lay headers out.
		 *
		 * @param int    $nav_id wp_navigation post.
		 * @param bool   $cart   The cart icon.
		 * @param string $notice A bar above the header ( '' none ).
		 * @return string
		 */
		private static function header_markup( $nav_id, $cart, $notice = '' ) {
			$s         = 'wp_easycart_site_look';
			$brand     = (int) get_option( 'site_logo' ) ? $s::block(
				'site-logo',
				array(
					'width'          => 180,
					'shouldSyncIcon' => false,
				)
			) : $s::block( 'site-title', array( 'level' => 0 ) );
			$nav       = $s::block(
				'navigation',
				array(
					'ref'                    => (int) $nav_id,
					'overlayBackgroundColor' => 'base',
					'overlayTextColor'       => 'contrast',
					'layout'                 => array(
						'type'           => 'flex',
						'justifyContent' => 'right',
						'flexWrap'       => 'wrap',
					),
				)
			);
			$cart_url  = get_permalink( (int) get_option( 'ec_option_cartpage' ) );
			$cart_html = $cart ? "\n" . $s::html( '[ec_cart_icon cart_icon="' . $s::CART_ICON . '" cart_link_url="' . esc_url( $cart_url ) . '"]' ) : '';
			$right     = $s::block(
				'group',
				array(
					'style'  => array( 'spacing' => array( 'blockGap' => 'var:preset|spacing|30' ) ),
					'layout' => array(
						'type'           => 'flex',
						'flexWrap'       => 'nowrap',
						'justifyContent' => 'right',
					),
				),
				'<div class="wp-block-group">' . "\n" . $nav . $cart_html . "\n" . '</div>'
			);
			$row       = $s::block(
				'group',
				array(
					'align'  => 'wide',
					'style'  => array(
						'spacing' => array(
							'padding' => array(
								'top'    => 'var:preset|spacing|30',
								'bottom' => 'var:preset|spacing|30',
							),
						),
					),
					'layout' => array(
						'type'           => 'flex',
						'flexWrap'       => 'nowrap',
						'justifyContent' => 'space-between',
					),
				),
				'<div class="wp-block-group alignwide" style="padding-top:var(--wp--preset--spacing--30);padding-bottom:var(--wp--preset--spacing--30)">' . "\n" . $brand . "\n" . $right . "\n" . '</div>'
			);
			$header    = $s::block(
				'group',
				array(
					'align'     => 'full',
					'className' => 'wpec-site-header',
					'layout'    => array( 'type' => 'constrained' ),
				),
				'<div class="wp-block-group alignfull wpec-site-header">' . "\n" . $row . "\n" . '</div>'
			);
			return '' === (string) $notice ? $header : self::notice_markup( $notice ) . "\n\n" . $header;
		}

		/**
		 * The bar above the header: one short line, centered, on the primary color.
		 *
		 * @param string $notice Words.
		 * @return string
		 */
		private static function notice_markup( $notice ) {
			$s    = 'wp_easycart_site_look';
			$line = $s::block(
				'paragraph',
				array(
					'align'     => 'center',
					'className' => 'wpec-site-notice-text',
					'fontSize'  => 'small',
				),
				'<p class="has-text-align-center wpec-site-notice-text has-small-font-size">' . esc_html( $notice ) . '</p>'
			);
			return $s::block(
				'group',
				array(
					'align'           => 'full',
					'className'       => 'wpec-site-notice',
					'style'           => array(
						'spacing' => array(
							'padding' => array(
								'top'    => '0.5rem',
								'bottom' => '0.5rem',
							),
						),
					),
					'backgroundColor' => 'wpec-primary',
					'textColor'       => 'wpec-on-primary',
					'layout'          => array( 'type' => 'constrained' ),
				),
				'<div class="wp-block-group alignfull wpec-site-notice has-wpec-on-primary-color has-wpec-primary-background-color has-text-color has-background" style="padding-top:0.5rem;padding-bottom:0.5rem">' . "\n" . $line . "\n" . '</div>'
			);
		}

		/**
		 * A notice as it is kept: one plain line, at most 120 characters.
		 *
		 * @param mixed $raw Given.
		 * @return string
		 */
		private static function notice_text( $raw ) {
			$text = trim( sanitize_text_field( is_scalar( $raw ) ? (string) $raw : '' ) );
			return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 120 ) : substr( $text, 0, 120 );
		}

		/**
		 * The bar above the header WP EasyCart built, as it is now ( '' when there is none ).
		 *
		 * @return string
		 */
		private static function current_notice() {
			$header = wp_easycart_site_look::theme_post( 'wp_template_part', 'header' );
			if ( $header && preg_match( '/<p class="[^"]*\bwpec-site-notice-text\b[^"]*"[^>]*>(.*?)<\/p>/s', (string) $header->post_content, $m ) ) {
				return html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES, 'UTF-8' );
			}
			return '';
		}

		/**
		 * Whether the site's palette has WP EasyCart's primary color ( apply-site-look set the colors ).
		 *
		 * @return bool
		 */
		private static function has_primary() {
			$styles = wp_easycart_site_look::user_styles();
			$custom = isset( $styles['settings']['color']['palette']['custom'] ) ? (array) $styles['settings']['color']['palette']['custom'] : array();
			foreach ( $custom as $entry ) {
				if ( is_array( $entry ) && isset( $entry['slug'] ) && 'wpec-primary' === $entry['slug'] ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * The footer: columns of words and links on the primary color, and a bottom line.
		 *
		 * @param array $footer columns, bottom.
		 * @return string
		 */
		private static function footer_markup( $footer ) {
			$s       = 'wp_easycart_site_look';
			$columns = array();
			foreach ( $footer['columns'] as $column ) {
				$inner = array();
				if ( '' !== $column['title'] ) {
					$inner[] = $s::heading( $column['title'], 3 );
				}
				foreach ( $column['lines'] as $line ) {
					$inner[] = $s::paragraph( esc_html( $line ) );
				}
				if ( $column['links'] ) {
					$links = array();
					foreach ( $column['links'] as $link ) {
						$links[] = $s::nav_link( $link['label'], $link['url'], $link['id'], $link['type'] );
					}
					$inner[] = $s::block(
						'navigation',
						array(
							/* 6.0.7 ( case study L21 ): a menu with no name was read out as " 2", " 3". */
							'ariaLabel'   => '' !== $column['title'] ? $column['title'] : __( 'Footer links', 'wp-easycart' ),
							'overlayMenu' => 'never',
							'layout'      => array(
								'type'        => 'flex',
								'orientation' => 'vertical',
							),
						),
						implode( "\n", $links )
					);
				}
				$columns[] = implode( "\n", $inner );
			}
			$body = $columns ? $s::columns( $columns ) : '';
			if ( '' !== $footer['bottom'] ) {
				$body .= "\n" . $s::group(
					$s::paragraph( esc_html( $footer['bottom'] ) ),
					array(
						'align'   => 'wide',
						'padding' => '40',
						'layout'  => 'default',
					)
				);
			}
			return $s::block(
				'group',
				array(
					'align'           => 'full',
					'className'       => 'wpec-site-footer',
					'style'           => array(
						'spacing'  => array(
							'padding' => array(
								'top'    => 'var:preset|spacing|60',
								'bottom' => 'var:preset|spacing|50',
							),
						),
						'elements' => array(
							'link'    => array( 'color' => array( 'text' => 'var:preset|color|wpec-on-primary' ) ),
							'heading' => array( 'color' => array( 'text' => 'var:preset|color|wpec-on-primary' ) ),
						),
					),
					'backgroundColor' => 'wpec-primary',
					'textColor'       => 'wpec-on-primary',
					'layout'          => array( 'type' => 'constrained' ),
				),
				'<div class="wp-block-group alignfull wpec-site-footer has-wpec-on-primary-color has-wpec-primary-background-color has-text-color has-background has-link-color" style="padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--50)">' . "\n" . $body . "\n" . '</div>'
			);
		}
	}

endif;
