<?php
/**
 * WP EasyCart Admin — Settings › Search & AI as a setup page ( 6.0.7, D12 of the remaining settings plan, as recommended:
 * https://claude.ai/artifact/TZiracjvGp8mNgXcPKTQxe ).
 *
 * Lightly: the declared page keeps every section and setting ( wp_easycart_admin_search_ai draws its parts, WP EasyCart PRO the Google
 * product feed ); this page draws each as a card saying what is shared now, with a Change button that opens its box under the page
 * ( the section whole, every row shown ), and beside them how a product reads: a Google result and an assistant's answer, made from the
 * store's own product markup ( wp_easycart_product_schema::build() ) for one product.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_setup_search' ) && class_exists( 'wp_easycart_admin_setup_area' ) ) :

	class wp_easycart_admin_setup_search extends wp_easycart_admin_setup_area {

		/** The declared page this page is drawn in place of. */
		const PAGE = 'search-ai';

		/** The boxes under the page: id => the declared sections it holds. */
		const BOXES = array(
			'product'  => array( 'product' ),
			'returns'  => array( 'returns' ),
			'shipping' => array( 'shipping' ),
			'feed'     => array( 'google-feed', 'google-feed-options', 'google-attributes' ),
			'crawlers' => array( 'crawlers' ),
			'seo'      => array( 'seo' ),
		);

		/** What this request already read ( forget() after a change ). */
		private static $cache = array();

		/** Reads the store again on the next ask. */
		public static function forget() {
			self::$cache = array();
		}

		public function slug() {
			return 'search';
		}

		public function title() {
			return __( 'Search & AI', 'wp-easycart' );
		}

		/** Not a setup step ( Settings › Marketing's part ). */
		public function stage() {
			return 'grow';
		}

		public function parent() {
			return 'marketing';
		}

		public function order() {
			return 40;
		}

		public function icon() {
			return 'search';
		}

		/** No sidebar entry of its own: the settings list has Search & AI. */
		public function group() {
			return '';
		}

		public function has_page() {
			return class_exists( 'wp_easycart_admin_settings_registry' ) && wp_easycart_admin_settings_registry::has( self::PAGE ) && class_exists( 'wp_easycart_admin_search_ai' ) && class_exists( 'wp_easycart_product_schema' );
		}

		public function page_slug() {
			return self::PAGE;
		}

		public function nav_title() {
			return __( 'Search & AI', 'wp-easycart' );
		}

		public function description() {
			return __( 'What Google, Bing and AI assistants such as ChatGPT read about your products, returns and shipping, and the Google product feed.', 'wp-easycart' );
		}

		public function url() {
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE );
		}

		public function crumb() {
			return array(
				'label' => __( 'Marketing', 'wp-easycart' ),
				'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=marketing' ),
			);
		}

		/** Every setting is in a box on this page. */
		public function draws_key( $key ) {
			return true;
		}

		public function print_header_actions() {
			$sample = self::sample();
			if ( $sample && '' !== $sample['url'] ) {
				echo '<a class="ecv2-btn" target="_blank" rel="noopener noreferrer" href="' . esc_url( 'https://search.google.com/test/rich-results?url=' . rawurlencode( $sample['url'] ) ) . '">' . esc_html__( 'Test a product in Google', 'wp-easycart' ) . ' ↗</a>';
			}
		}

		public function history_pages() {
			return array( self::PAGE );
		}

		/** A box per part, its declared sections whole. */
		public function fine_tune() {
			$titles = array(
				'product'  => array( __( 'Product data', 'wp-easycart' ), __( 'Sharing, the condition of your products and the reviews shared.', 'wp-easycart' ) ),
				'returns'  => array( __( 'Returns', 'wp-easycart' ), __( 'Your return window, who pays and the countries it covers.', 'wp-easycart' ) ),
				'shipping' => array( __( 'Shipping', 'wp-easycart' ), __( 'Handling and delivery days, and what Google is told about each zone.', 'wp-easycart' ) ),
				'feed'     => array( __( 'Google product feed', 'wp-easycart' ), __( 'The feed, its options and Google attributes in bulk.', 'wp-easycart' ) ),
				'crawlers' => array( __( 'Who can read your store', 'wp-easycart' ), __( 'Google, Bing and AI assistants, from your robots.txt.', 'wp-easycart' ) ),
				'seo'      => array( __( 'SEO plugin', 'wp-easycart' ), __( 'Who prints the page title, description and store details.', 'wp-easycart' ) ),
			);
			$groups = array();
			foreach ( self::BOXES as $id => $sections ) {
				if ( 'seo' === $id && '' === wp_easycart_product_schema::seo_plugin() ) {
					continue;
				}
				$groups[] = array(
					'id'       => 'search_' . $id,
					'title'    => $titles[ $id ][0],
					'text'     => $titles[ $id ][1],
					'state'    => ( 'feed' === $id && ! self::pro() ) ? $this->plan_words( 'pro' ) : '',
					'tone'     => ( 'feed' === $id && ! self::pro() ) ? 'plan' : 'off',
					'open'     => false,
					'sections' => $sections,
				);
			}
			return array(
				'page'         => self::PAGE,
				'keys'         => array(),
				'empty'        => '',
				'groups'       => $groups,
				'groups_title' => __( 'Every setting', 'wp-easycart' ),
				'groups_text'  => __( 'Each part’s settings, all of them shown. A Change button above opens its box.', 'wp-easycart' ),
			);
		}

		public function all_settings() {
			return array(
				array(
					'label' => __( 'Marketing', 'wp-easycart' ),
					'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=marketing' ),
					'desc'  => __( 'Every marketing job, with its last 30 days.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Products', 'wp-easycart' ),
					'url'   => admin_url( 'admin.php?page=wp-easycart-products&subpage=products' ),
					'desc'  => __( 'Each product’s barcode, brand and condition are on its Search & AI card.', 'wp-easycart' ),
				),
			);
		}

		public function enqueue() {
			$base = plugins_url( '/admin/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			wp_enqueue_style( 'wp_easycart_admin_setup_store_v2_css', $base . 'css/setup-store-v2.css', array( 'wp_easycart_admin_setup_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_products_v2_css', $base . 'css/setup-products-v2.css', array( 'wp_easycart_admin_setup_store_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_accounts_v2_css', $base . 'css/setup-accounts-v2.css', array( 'wp_easycart_admin_setup_products_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_marketing_v2_css', $base . 'css/setup-marketing-v2.css', array( 'wp_easycart_admin_setup_accounts_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_admin_setup_search_v2_js', $base . 'js/setup-search-v2.js', array( 'jquery', 'wp_easycart_admin_setup_v2_js' ), EC_CURRENT_VERSION, true );
		}

		/* ---- What the store shares ---- */

		/** Whether WP EasyCart PRO's features are on for this store. */
		private static function pro() {
			if ( ! isset( self::$cache['pro'] ) ) {
				self::$cache['pro'] = class_exists( 'wp_easycart_admin_pro_gate' ) && wp_easycart_admin_pro_gate::is_enabled( array() );
			}
			return self::$cache['pro'];
		}

		/** The product counts ( wp_easycart_admin_search_ai::counts() ), once a request. */
		private static function counts() {
			if ( ! isset( self::$cache['counts'] ) ) {
				self::$cache['counts'] = wp_easycart_admin_search_ai::counts();
			}
			return self::$cache['counts'];
		}

		/** The last crawler check ( never a new one while the page draws: reading robots.txt waits on the site ), or null. */
		public static function crawlers() {
			$cached = get_transient( wp_easycart_admin_search_ai::CRAWL_TRANSIENT );
			return ( is_array( $cached ) && isset( $cached['bots'] ) ) ? $cached : null;
		}

		/** The assistants and search engines the last check found blocked. */
		private static function blocked() {
			$out      = array();
			$crawlers = self::crawlers();
			if ( $crawlers ) {
				foreach ( $crawlers['bots'] as $bot ) {
					if ( empty( $bot['allowed'] ) ) {
						$out[] = (string) $bot['name'];
					}
				}
			}
			return $out;
		}

		/** Zones whose shipping is shared, and zones that can't be described. */
		private static function shipping_zones() {
			if ( ! isset( self::$cache['shipping'] ) ) {
				$shipping = class_exists( 'wp_easycart_store_schema' ) ? wp_easycart_store_schema::shipping() : array(
					'method' => 'none',
					'zones'  => array(),
				);
				$listed   = 0;
				$other    = 0;
				foreach ( (array) $shipping['zones'] as $zone ) {
					if ( ! empty( $zone['listed'] ) ) {
						++$listed;
					} else {
						++$other;
					}
				}
				self::$cache['shipping'] = array(
					'method' => (string) $shipping['method'],
					'listed' => $listed,
					'other'  => $other,
				);
			}
			return self::$cache['shipping'];
		}

		/**
		 * One product for the preview: its markup, page, name and the store's name.
		 *
		 * @return array|null data, url, name, store.
		 */
		public static function sample() {
			if ( array_key_exists( 'sample', self::$cache ) ) {
				return self::$cache['sample'];
			}
			self::$cache['sample'] = null;
			global $wpdb;
			$id = (int) $wpdb->get_var( 'SELECT product_id FROM ec_product WHERE activate_in_store = 1 AND post_id > 0 AND price > 0 AND is_donation = 0 ORDER BY ( SELECT COUNT(*) FROM ec_review r WHERE r.product_id = ec_product.product_id AND r.approved = 1 ) DESC, product_id DESC LIMIT 1' );
			if ( ! $id || ! class_exists( 'ec_db' ) || ! class_exists( 'ec_product' ) ) {
				return null;
			}
			$db   = new ec_db();
			$rows = $db->get_product_list( $wpdb->prepare( ' WHERE product.product_id = %d', $id ), '', '', '', 'wpeasycart-setup-search-' . $id, '', '' );
			if ( ! is_array( $rows ) || ! isset( $rows[0] ) ) {
				return null;
			}
			$product = new ec_product( $rows[0], 0, 1, 0 );
			$data    = wp_easycart_product_schema::build( $product );
			if ( ! is_array( $data ) ) {
				return null;
			}
			/*
			In wp-admin the product loads no reviews, so the rating the page shares is worked out the same way here ( approved reviews of a
				product that shows them; wp_easycart_product_schema::reviews() ). */
			if ( ! isset( $data['aggregateRating'] ) && ! empty( $product->use_customer_reviews ) ) {
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS n, AVG( rating ) AS avg_rating FROM ec_review WHERE product_id = %d AND approved = 1 AND rating BETWEEN 1 AND 5', $id ) );
				if ( $row && (int) $row->n > 0 ) {
					$data['aggregateRating'] = array(
						'ratingValue' => round( (float) $row->avg_rating, 1 ),
						'reviewCount' => (int) $row->n,
					);
				}
			}
			self::$cache['sample'] = array(
				'data'  => $data,
				'url'   => isset( $data['url'] ) ? (string) $data['url'] : '',
				'name'  => isset( $data['name'] ) ? (string) $data['name'] : '',
				'store' => get_bloginfo( 'name' ),
			);
			return self::$cache['sample'];
		}

		/** A price from the markup, in the store's money. */
		private function price_text( $offer ) {
			if ( ! is_array( $offer ) ) {
				return '';
			}
			if ( isset( $offer['price'] ) ) {
				return $this->money( (float) $offer['price'] );
			}
			if ( isset( $offer['lowPrice'] ) ) {
				/* translators: %s: lowest price */
				return sprintf( __( 'from %s', 'wp-easycart' ), $this->money( (float) $offer['lowPrice'] ) );
			}
			return '';
		}

		/** "In stock", "Out of stock", "Preorder" from the markup. */
		private static function stock_text( $offer ) {
			$availability = ( is_array( $offer ) && isset( $offer['availability'] ) ) ? (string) $offer['availability'] : '';
			$words        = array(
				'InStock'    => __( 'In stock', 'wp-easycart' ),
				'OutOfStock' => __( 'Out of stock', 'wp-easycart' ),
				'BackOrder'  => __( 'Back order', 'wp-easycart' ),
				'PreOrder'   => __( 'Preorder', 'wp-easycart' ),
			);
			$key          = (string) substr( strrchr( '/' . $availability, '/' ), 1 );
			return isset( $words[ $key ] ) ? $words[ $key ] : '';
		}

		/* ---- Summary, Worth a look ---- */

		public function summary() {
			if ( ! $this->has_page() ) {
				return array(
					'status'   => 'own',
					'sentence' => '',
					'lines'    => array(),
					'action'   => null,
				);
			}
			$counts  = self::counts();
			$shared  = max( 0, (int) $counts['active'] - (int) $counts['hidden'] );
			$enabled = wp_easycart_product_schema::enabled();
			$blocked = self::blocked();
			$lines   = array();
			if ( $blocked ) {
				/* translators: %s: blocked search engines or assistants */
				$lines[] = sprintf( __( 'Blocked by your robots.txt: %s.', 'wp-easycart' ), implode( ', ', $blocked ) );
			}
			$bad = false;
			foreach ( $this->worth() as $item ) {
				$bad = $bad || 'bad' === $item['tone'];
			}
			return array(
				'status'   => $bad ? 'attention' : ( $enabled ? 'ready' : 'todo' ),
				'sentence' => $enabled
					/* translators: %s: number of products */
					? sprintf( _n( '%s product shares its price and stock with search engines and AI assistants.', '%s products share their price and stock with search engines and AI assistants.', $shared, 'wp-easycart' ), number_format_i18n( $shared ) )
					: __( 'Product details aren’t shared: search engines and assistants see only the page text.', 'wp-easycart' ),
				'lines'    => $lines,
				'action'   => array(
					'label' => __( 'Open', 'wp-easycart' ),
					'url'   => $this->url(),
				),
			);
		}

		public function worth() {
			if ( ! $this->has_page() ) {
				return array();
			}
			$items = array();
			if ( '0' === (string) get_option( 'blog_public', '1' ) ) {
				$items[] = array(
					'id'        => 'search_discouraged',
					'signature' => '1',
					'tone'      => 'bad',
					'title'     => __( 'Search engines are asked to stay away', 'wp-easycart' ),
					'text'      => __( 'Settings › Reading has "Discourage search engines" ticked, so no search engine or AI assistant shows your products.', 'wp-easycart' ),
					'fix_label' => __( 'Open Reading settings', 'wp-easycart' ),
					'fix_url'   => admin_url( 'options-reading.php' ),
				);
			}
			if ( ! wp_easycart_product_schema::enabled() ) {
				$items[] = array(
					'id'        => 'search_schema_off',
					'signature' => '1',
					'tone'      => 'warn',
					'title'     => __( 'Product details aren’t shared', 'wp-easycart' ),
					'text'      => __( 'Turn it on unless another plugin already adds price, stock and reviews to your product pages.', 'wp-easycart' ),
					'fix_label' => __( 'Turn it on', 'wp-easycart' ),
					'fix_url'   => add_query_arg( 'highlight', 'ec_option_product_schema', $this->url() ),
				);
			}
			$blocked = self::blocked();
			if ( $blocked && '0' !== (string) get_option( 'blog_public', '1' ) ) {
				$items[] = array(
					'id'        => 'search_blocked',
					'signature' => implode( ',', $blocked ),
					'tone'      => 'warn',
					/* translators: %s: blocked search engines or assistants */
					'title'     => sprintf( __( 'Blocked: %s', 'wp-easycart' ), implode( ', ', $blocked ) ),
					'text'      => __( 'A rule in your robots.txt stops them reading your store, so they can’t show your products.', 'wp-easycart' ),
					'fix_label' => __( 'See how to fix it', 'wp-easycart' ),
					'fix_url'   => $this->url() . '#ecst_group_search_crawlers',
				);
			}
			if ( ! ( class_exists( 'wp_easycart_store_schema' ) && wp_easycart_store_schema::return_policy() ) && in_array( (string) get_option( 'ec_option_returns_policy', '' ), array( 'finite', 'unlimited', 'none' ), true ) ) {
				$items[] = array(
					'id'        => 'search_returns_countries',
					'signature' => '1',
					'tone'      => 'warn',
					'title'     => __( 'Your return policy isn’t shared yet', 'wp-easycart' ),
					'text'      => __( 'Google needs the countries it applies to.', 'wp-easycart' ),
					'fix_label' => __( 'Choose countries', 'wp-easycart' ),
					'fix_url'   => $this->url() . '#ecst_group_search_returns',
				);
			}
			$override = wp_easycart_admin_search_ai::template_override();
			if ( '' !== $override ) {
				$items[] = array(
					'id'        => 'search_template',
					'signature' => $override,
					'tone'      => 'warn',
					'title'     => __( 'Your theme’s copy of the product page still prints the old product data', 'wp-easycart' ),
					/* translators: %s: template file */
					'text'      => sprintf( __( 'Remove the inline product data from %s in wp-easycart-data, or delete the copy.', 'wp-easycart' ), $override ),
					'fix_label' => '',
					'fix_url'   => '',
				);
			}
			return $items;
		}

		/* ---- Building blocks ---- */

		/** A small state chip ( on | off | warn | bad ). */
		private static function pill( $tone, $words ) {
			return '<span class="ecac-pill is-' . esc_attr( $tone ) . '">' . esc_html( $words ) . '</span>';
		}

		/** A card's heading: icon, title, one line, its state. */
		private function card_head( $id, $icon, $title, $line, $state = '', $plan = '' ) {
			$svg  = class_exists( 'wp_easycart_admin_settings_icons' ) ? wp_easycart_admin_settings_icons::svg( $icon ) : '';
			$chip = ( '' !== $plan && ! ( 'pro' === $plan && self::pro() ) ) ? ' <span class="ecpr-plan">' . esc_html( $this->plan_words( $plan ) ) . '</span>' : '';
			echo '<div class="ecsd2-head ecsd2-head-flat"><span class="ecsd2-ic" aria-hidden="true">' . $svg . '</span><div class="ecsd2-head-text"><h2 id="' . esc_attr( $id ) . '_title">' . esc_html( $title ) . $chip . '</h2><p>' . esc_html( $line ) . '</p></div>' . $state . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG and escaped parts.
		}

		/** A button that opens a box under the page ( at a setting ). */
		private static function open_button( $box, $key, $words ) {
			return '<button type="button" class="ecv2-btn ecv2-btn-sm" data-se-open="search_' . esc_attr( $box ) . '" data-se-key="' . esc_attr( $key ) . '">' . esc_html( $words ) . '</button>';
		}

		/** A card: heading, lines ( tone, words ), its Change button. */
		private function card( $id, $icon, $title, $line, $state, $lines, $button, $plan = '' ) {
			echo '<section class="ecsd2-card" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id ) . '_title">';
			$this->card_head( $id, $icon, $title, $line, $state, $plan );
			if ( $lines ) {
				echo '<div class="ecan-step-text ecse-lines">';
				foreach ( $lines as $l ) {
					echo '<span class="ecan-check is-' . esc_attr( $l[0] ) . '">' . esc_html( $l[1] ) . '</span>';
				}
				echo '</div>';
			}
			if ( '' !== $button ) {
				echo '<div class="ecmk-links">' . $button . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
			}
			echo '</section>';
		}

		/* ---- The page ---- */

		public function render_page() {
			echo '<div class="ecsd2 ecpr ecac ecmk ecan ecse">';
			$this->print_product();
			$this->print_returns();
			$this->print_shipping();
			$this->print_feed();
			$this->print_crawlers();
			$this->print_seo();
			echo '</div>';
		}

		/** What every product page shares. */
		private function print_product() {
			$counts  = self::counts();
			$enabled = wp_easycart_product_schema::enabled();
			$shared  = max( 0, (int) $counts['active'] - (int) $counts['hidden'] );
			$id      = 'se_product_sw';
			?>
			<section class="ecsd2-card" id="se_product" aria-labelledby="se_product_title">
				<?php $this->card_head( 'se_product', 'package', __( 'What every product page shares', 'wp-easycart' ), __( 'Price, stock, variations, barcode and reviews, in the format Google, Bing and AI assistants read.', 'wp-easycart' ) ); ?>
				<div class="ecpr-sw">
					<label class="ecst-toggle<?php echo $enabled ? ' is-on' : ''; ?>"><input type="checkbox" role="switch" id="<?php echo esc_attr( $id ); ?>" data-se-switch="ec_option_product_schema" aria-describedby="<?php echo esc_attr( $id . '_tip' ); ?>"<?php checked( $enabled ); ?>><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>
					<span class="ecpr-sw-text"><label for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Share product details with search engines and AI assistants', 'wp-easycart' ); ?></label><span class="ecpr-tip" id="<?php echo esc_attr( $id . '_tip' ); ?>"><?php esc_html_e( 'Turn it off only if another plugin already does this.', 'wp-easycart' ); ?></span></span>
				</div>
				<?php if ( $enabled ) : ?>
					<ul class="ecmk-figs">
						<li><b><?php echo esc_html( number_format_i18n( $shared ) ); ?></b><span><?php esc_html_e( 'shared with price and stock', 'wp-easycart' ); ?></span></li>
						<li><b><?php echo esc_html( number_format_i18n( (int) $counts['no_id'] ) ); ?></b><span><?php esc_html_e( 'missing a barcode or part number', 'wp-easycart' ); ?></span></li>
						<li><b><?php echo esc_html( $counts['reviews'] ? number_format_i18n( (float) $counts['rating'], 1 ) . ' ★' : '—' ); ?></b><span>
							<?php
							/* translators: %s: number of reviews */
							echo esc_html( sprintf( _n( 'from %s review', 'from %s reviews', (int) $counts['reviews'], 'wp-easycart' ), number_format_i18n( (int) $counts['reviews'] ) ) );
							?>
						</span></li>
					</ul>
					<?php if ( (int) $counts['hidden'] > 0 ) : ?>
						<?php /* translators: %s: number of products */ ?>
						<p class="ecpr-note"><?php echo esc_html( sprintf( _n( '%s product is shared without a price: catalog, inquiry, log in for price or a donation.', '%s products are shared without a price: catalog, inquiry, log in for price or donations.', (int) $counts['hidden'], 'wp-easycart' ), number_format_i18n( (int) $counts['hidden'] ) ) ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
				<div class="ecmk-links">
					<?php echo self::open_button( 'product', 'ec_option_product_schema_condition', __( 'Condition and reviews', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?>
					<?php if ( (int) $counts['no_id'] > 0 ) : ?>
						<a class="ecv2-btn ecv2-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-products&subpage=products' ) ); ?>"><?php esc_html_e( 'Add barcodes in Products', 'wp-easycart' ); ?></a>
					<?php endif; ?>
				</div>
			</section>
			<?php
		}

		/** Returns. */
		private function print_returns() {
			$shared = class_exists( 'wp_easycart_store_schema' ) && wp_easycart_store_schema::return_policy();
			$policy = (string) get_option( 'ec_option_returns_policy', '' );
			$set    = in_array( $policy, array( 'finite', 'unlimited', 'none' ), true );
			$lines  = array();
			if ( $shared ) {
				/* translators: %s: such as "30-day returns, free." */
				$lines[] = array( 'on', sprintf( __( 'Shared: %s', 'wp-easycart' ), preg_replace( '/^set: /', '', wp_easycart_admin_search_ai::returns_summary() ) ) );
			} elseif ( $set ) {
				$lines[] = array( 'warn', __( 'Set, but not shared yet: Google needs the countries it applies to.', 'wp-easycart' ) );
			} else {
				$lines[] = array( 'off', __( 'No return policy yet. Google can show your return window next to your products.', 'wp-easycart' ) );
			}
			$this->card( 'se_returns', 'refresh', __( 'Returns', 'wp-easycart' ), __( 'Your return window and who pays, shown beside your products.', 'wp-easycart' ), self::pill( $shared ? 'on' : ( $set ? 'warn' : 'off' ), $shared ? __( 'Shared', 'wp-easycart' ) : __( 'Not shared', 'wp-easycart' ) ), $lines, self::open_button( 'returns', 'ec_option_returns_policy', $set ? __( 'Change', 'wp-easycart' ) : __( 'Add it', 'wp-easycart' ) ) );
		}

		/** Shipping. */
		private function print_shipping() {
			$zones = self::shipping_zones();
			$lines = array();
			if ( 'none' === $zones['method'] ) {
				$lines[] = array( 'off', __( 'Shipping is off for this store, so nothing is shared about it.', 'wp-easycart' ) );
				$tone    = 'off';
			} elseif ( $zones['listed'] ) {
				/* translators: %d: shipping zones */
				$lines[] = array( 'on', sprintf( _n( 'Shared for %d zone.', 'Shared for %d zones.', $zones['listed'], 'wp-easycart' ), $zones['listed'] ) );
				if ( $zones['other'] ) {
					$lines[] = array( 'warn', __( 'Some zones can’t be described as fixed prices. Set them in Google Merchant Center.', 'wp-easycart' ) );
				}
				$tone = $zones['other'] ? 'warn' : 'on';
			} else {
				$lines[] = array( 'warn', __( 'Not shared: your rates can’t be described as fixed prices. Set your shipping in Google Merchant Center instead.', 'wp-easycart' ) );
				$tone    = 'warn';
			}
			$this->card( 'se_shipping', 'truck', __( 'Shipping', 'wp-easycart' ), __( 'Prices and delivery days by zone, from your shipping rates.', 'wp-easycart' ), self::pill( $tone, 'on' === $tone ? __( 'Shared', 'wp-easycart' ) : __( 'Not all shared', 'wp-easycart' ) ), $lines, self::open_button( 'shipping', 'ec_option_shipping_handling_days', __( 'Delivery days', 'wp-easycart' ) ) );
		}

		/** The Google product feed ( Pro ). */
		private function print_feed() {
			$pro   = self::pro();
			$state = get_option( 'wp_easycart_google_feed_state' );
			$built = is_array( $state ) && ! empty( $state['built'] );
			$lines = array();
			if ( ! $pro ) {
				$lines[] = array( 'off', __( 'One private feed address, kept up to date for Google Merchant Center, Microsoft and Pinterest.', 'wp-easycart' ) );
			} elseif ( $built ) {
				/* translators: %s: how long ago */
				$lines[] = array( 'on', sprintf( __( 'Built %s ago, updated every night and when products change.', 'wp-easycart' ), human_time_diff( (int) $state['built'], time() ) ) );
				if ( class_exists( 'wp_easycart_google_merchant_pro' ) && method_exists( 'wp_easycart_google_merchant_pro', 'connected' ) ) {
					$lines[] = wp_easycart_google_merchant_pro::connected() ? array( 'on', __( 'Google Merchant Center is connected and fetches it daily.', 'wp-easycart' ) ) : array( 'off', __( 'Connect Google to have Merchant Center fetch it daily.', 'wp-easycart' ) );
				}
			} else {
				$lines[] = array( 'off', __( 'Not built yet.', 'wp-easycart' ) );
			}
			$button = '';
			if ( $pro ) {
				$button = self::open_button( 'feed', '', $built ? __( 'Feed and options', 'wp-easycart' ) : __( 'Set it up', 'wp-easycart' ) );
			} else {
				$onclick = class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::onclick( 'google_feed', 'feed' ) : '';
				$button  = '<button type="button" class="ecv2-btn ecv2-btn-primary" onclick="' . esc_attr( $onclick ) . '">' . esc_html( $this->pro_button_words() ) . '</button>';
			}
			$this->card( 'se_feed', 'share', __( 'Google product feed', 'wp-easycart' ), __( 'Your products in Google Shopping and free listings.', 'wp-easycart' ), $pro ? self::pill( $built ? 'on' : 'off', $built ? __( 'On', 'wp-easycart' ) : __( 'Off', 'wp-easycart' ) ) : '', $lines, $button, 'pro' );
		}

		/** Who can read the store ( the last robots.txt check ). */
		private function print_crawlers() {
			$crawlers = self::crawlers();
			$lines    = array();
			if ( '0' === (string) get_option( 'blog_public', '1' ) ) {
				$lines[] = array( 'bad', __( 'Settings › Reading asks search engines to stay away from this whole site.', 'wp-easycart' ) );
				$tone    = 'bad';
			} elseif ( ! $crawlers ) {
				$lines[] = array( 'off', __( 'Not checked yet.', 'wp-easycart' ) );
				$tone    = 'off';
			} else {
				$blocked = self::blocked();
				$allowed = array();
				foreach ( $crawlers['bots'] as $bot ) {
					if ( ! empty( $bot['allowed'] ) ) {
						$allowed[] = (string) $bot['name'];
					}
				}
				if ( $allowed ) {
					/* translators: %s: search engines and assistants */
					$lines[] = array( 'on', sprintf( __( 'Can read your store: %s.', 'wp-easycart' ), implode( ', ', $allowed ) ) );
				}
				if ( $blocked ) {
					/* translators: %s: search engines and assistants */
					$lines[] = array( 'bad', sprintf( __( 'Blocked by your robots.txt: %s.', 'wp-easycart' ), implode( ', ', $blocked ) ) );
				}
				/* translators: %s: how long ago */
				$lines[] = array( 'off', sprintf( __( 'Checked %s ago.', 'wp-easycart' ), human_time_diff( (int) $crawlers['checked'], time() ) ) );
				$tone    = $blocked ? 'warn' : 'on';
			}
			$button = '<button type="button" class="ecv2-btn ecv2-btn-sm" data-se-check>' . esc_html( $crawlers ? __( 'Check again', 'wp-easycart' ) : __( 'Check now', 'wp-easycart' ) ) . '</button>' . self::open_button( 'crawlers', '', __( 'Details', 'wp-easycart' ) );
			$this->card( 'se_crawlers', 'eye', __( 'Who can read your store', 'wp-easycart' ), __( 'Google, Bing and the AI assistants that answer shoppers, from your robots.txt.', 'wp-easycart' ), self::pill( $tone, 'on' === $tone ? __( 'All can', 'wp-easycart' ) : ( 'off' === $tone ? __( 'Not checked', 'wp-easycart' ) : __( 'Some can’t', 'wp-easycart' ) ) ), $lines, $button );
		}

		/** The SEO plugin, when one is active. */
		private function print_seo() {
			$plugin = wp_easycart_product_schema::seo_plugin();
			if ( '' === $plugin ) {
				return;
			}
			$name    = wp_easycart_product_schema::seo_plugin_name( $plugin );
			$handoff = wp_easycart_product_schema::seo_handoff();
			$lines   = array(
				$handoff
					/* translators: %s: SEO plugin */
					? array( 'on', sprintf( __( '%s prints the page title and description; WP EasyCart fills in what it leaves empty.', 'wp-easycart' ), $name ) )
					/* translators: %s: SEO plugin */
					: array( 'warn', sprintf( __( 'WP EasyCart and %s both print the page title and description.', 'wp-easycart' ), $name ) ),
			);
			$this->card( 'se_seo', 'search', $name, __( 'Who prints what on your product pages.', 'wp-easycart' ), '', $lines, self::open_button( 'seo', '', __( 'Change', 'wp-easycart' ) ) );
		}

		/** How a product reads: a Google result and an assistant's answer, from the store's own markup. */
		public function render_preview() {
			$sample = self::sample();
			?>
			<div class="ecac-show ecmk-show ecse-show">
				<span class="ecac-show-title"><?php esc_html_e( 'How a product reads', 'wp-easycart' ); ?></span>
				<?php if ( ! $sample || ! wp_easycart_product_schema::enabled() ) : ?>
					<span class="ecpr-note"><?php echo esc_html( $sample ? __( 'Only the page text: product details aren’t shared.', 'wp-easycart' ) : __( 'Add an active product with a price to see it here.', 'wp-easycart' ) ); ?></span>
				<?php else : ?>
					<?php
					$data    = $sample['data'];
					$offer   = isset( $data['offers'] ) && is_array( $data['offers'] ) ? $data['offers'] : array();
					$price   = $this->price_text( $offer );
					$stock   = self::stock_text( $offer );
					$rating  = isset( $data['aggregateRating']['ratingValue'] ) ? (float) $data['aggregateRating']['ratingValue'] : 0;
					$count   = isset( $data['aggregateRating']['reviewCount'] ) ? (int) $data['aggregateRating']['reviewCount'] : 0;
					$returns = class_exists( 'wp_easycart_store_schema' ) && wp_easycart_store_schema::return_policy() ? preg_replace( '/^set: /', '', wp_easycart_admin_search_ai::returns_summary() ) : '';
					$host    = wp_parse_url( $sample['url'], PHP_URL_HOST );
					$facts   = array_filter( array( $price, $stock ) );
					?>
					<span class="ecse-result">
						<span class="ecse-result-url"><?php echo esc_html( $host . ' › ' . $sample['name'] ); ?></span>
						<span class="ecse-result-title"><?php echo esc_html( $sample['name'] . ' – ' . $sample['store'] ); ?></span>
						<?php if ( $rating ) : ?>
							<?php /* translators: 1: rating, 2: number of reviews */ ?>
							<span class="ecse-result-rating"><span class="ecmk-stars" aria-hidden="true"><?php echo esc_html( str_repeat( '★', (int) round( $rating ) ) . str_repeat( '☆', max( 0, 5 - (int) round( $rating ) ) ) ); ?></span> <?php echo esc_html( sprintf( _n( 'Rating: %1$s · %2$s review', 'Rating: %1$s · %2$s reviews', $count, 'wp-easycart' ), number_format_i18n( $rating, 1 ), number_format_i18n( $count ) ) ); ?></span>
						<?php endif; ?>
						<?php if ( $facts ) : ?>
							<span class="ecse-result-facts"><?php echo esc_html( implode( ' · ', $facts ) . ( '' !== $returns ? ' · ' . $returns : '' ) ); ?></span>
						<?php endif; ?>
					</span>
					<span class="ecse-answer">
						<b><?php esc_html_e( 'An assistant’s answer', 'wp-easycart' ); ?></b>
						<span>
							<?php
							$answer = $price
								/* translators: 1: store, 2: product, 3: price */
								? sprintf( __( '%1$s sells the %2$s for %3$s.', 'wp-easycart' ), $sample['store'], $sample['name'], $price )
								/* translators: 1: store, 2: product */
								: sprintf( __( '%1$s sells the %2$s.', 'wp-easycart' ), $sample['store'], $sample['name'] );
							if ( '' !== $stock ) {
								$answer .= ' ' . $stock . '.';
							}
							if ( $rating ) {
								/* translators: 1: rating, 2: number of reviews */
								$answer .= ' ' . sprintf( _n( 'It’s rated %1$s out of 5 from %2$s review.', 'It’s rated %1$s out of 5 from %2$s reviews.', $count, 'wp-easycart' ), number_format_i18n( $rating, 1 ), number_format_i18n( $count ) );
							}
							if ( '' !== $returns ) {
								/* translators: %s: such as "30-day returns, free." */
								$answer .= ' ' . sprintf( __( 'Returns: %s', 'wp-easycart' ), $returns );
							}
							echo esc_html( $answer );
							?>
						</span>
					</span>
					<span class="ecpr-note"><?php esc_html_e( 'Made from what this product’s page shares. Search engines and assistants word it their own way.', 'wp-easycart' ); ?></span>
				<?php endif; ?>
			</div>
			<?php
		}

		/* ---- Saving ---- */

		public static function init() {
			add_action( 'wp_ajax_ecv2_setup_search', array( __CLASS__, 'ajax' ) );
		}

		/** AJAX ecv2_setup_search: do=set ( product data sharing ) | check ( who can read the store ). */
		public static function ajax() {
			ecv2_setup_guard();
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_setup_guard() checks the nonce and capability above.
			$do    = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			$key   = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
			$value = isset( $_POST['value'] ) && '1' === sanitize_key( wp_unslash( $_POST['value'] ) ) ? '1' : '0';
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			if ( 'check' === $do ) {
				wp_easycart_admin_search_ai::crawlers( true );
				self::forget();
				wp_send_json_success( array( 'message' => __( 'Checked.', 'wp-easycart' ) ) );
			}
			if ( 'set' !== $do || 'ec_option_product_schema' !== $key ) {
				wp_send_json_error( array( 'message' => __( 'That setting can’t be changed here.', 'wp-easycart' ) ) );
			}
			if ( class_exists( 'wp_easycart_admin_settings_registry' ) ) {
				wp_easycart_admin_settings_registry::page( self::PAGE );
			}
			$done = self::save_field( self::PAGE, $key, $value );
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::commit( 'setup-search' );
			}
			self::forget();
			if ( is_wp_error( $done ) ) {
				wp_send_json_error( array( 'message' => $done->get_error_message() ) );
			}
			wp_send_json_success( array( 'message' => __( 'Saved.', 'wp-easycart' ) ) );
		}
	}

	wp_easycart_admin_setup_search::init();

endif;
