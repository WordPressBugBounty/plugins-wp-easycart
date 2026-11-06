<?php
/**
 * WP EasyCart Admin — Grow: recommendations on the Settings home ( 6.0.7, Part 3 ).
 *
 * Things that help a store grow are optional and never finished, so they are not setup steps: they are a list under the Store
 * setup overview, each saying why it matters, done for the store where WP EasyCart can tell ( worked out from the settings each
 * time ), and put aside with Not now ( kept, and brought back ) without nagging. Marketing: email marketing, cart reminders,
 * review requests, offers. Search & AI: listing health, the Google feed, crawler access. Status only: checkout protection and
 * order sources.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_setup_grow' ) ) :

	class wp_easycart_admin_setup_grow {

		/** Ideas put aside ( id => true ). */
		const ASIDE_OPTION = 'wp_easycart_setup_grow_aside';

		/** How many open ideas the Settings home lists ( 6.0.7: the rest are on Settings › Marketing ). */
		const SHOWN = 3;

		/** Register the AJAX handler. */
		public static function init() {
			add_action( 'wp_ajax_ecv2_setup_grow', array( __CLASS__, 'ajax' ) );
		}

		/**
		 * Whether WP EasyCart PRO's features are on.
		 *
		 * @return bool
		 */
		private static function pro() {
			return class_exists( 'wp_easycart_admin_pro_gate' ) && wp_easycart_admin_pro_gate::is_enabled( array() );
		}

		/**
		 * Settings pages' addresses.
		 *
		 * @param string $slug Settings page.
		 * @param string $key  Field.
		 * @return string
		 */
		private static function settings_url( $slug, $key = '' ) {
			if ( class_exists( 'wp_easycart_admin_settings_registry' ) && wp_easycart_admin_settings_registry::has( $slug ) ) {
				return wp_easycart_admin_settings_registry::page_url( $slug, $key );
			}
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . rawurlencode( $slug ) );
		}

		/**
		 * Active products with no brand.
		 *
		 * @return int
		 */
		private static function products_without_brand() {
			global $wpdb;
			return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_product WHERE activate_in_store = 1 AND ( manufacturer_id IS NULL OR manufacturer_id = 0 OR manufacturer_id NOT IN ( SELECT manufacturer_id FROM ec_manufacturer ) )' );
		}

		/**
		 * Whether an email marketing service is connected.
		 *
		 * @return bool
		 */
		private static function marketing_connected() {
			/* 6.0.7: a key the service refuses is not connected ( Settings › Email marketing's status() ). */
			if ( class_exists( 'wp_easycart_admin_setup_newsletter' ) && method_exists( 'wp_easycart_admin_setup_newsletter', 'status' ) ) {
				foreach ( array( 'mailerlite', 'kit', 'activecampaign' ) as $id ) {
					$status = wp_easycart_admin_setup_newsletter::status( $id );
					if ( in_array( $status['state'], array( 'ok', 'unchecked' ), true ) ) {
						return true;
					}
				}
				return class_exists( 'wp_easycart_admin_extensions' ) && wp_easycart_admin_extensions::is_active( 'email-marketing' );
			}
			foreach ( array( 'ec_option_mailerlite_api_key', 'ec_option_kit_api_key', 'ec_option_activecampaign_api_key' ) as $key ) {
				if ( '' !== trim( (string) get_option( $key, '' ) ) ) {
					return true;
				}
			}
			return class_exists( 'wp_easycart_admin_extensions' ) && wp_easycart_admin_extensions::is_active( 'email-marketing' );
		}

		/**
		 * The recommendations.
		 *
		 * @return array id => array( group marketing | search | status, title, text, done, plan ( '' | pro ), label, url, upsell
		 *               ( context, feature ) for a plan the store does not have ).
		 */
		public static function items() {
			global $wpdb;
			$pro   = self::pro();
			$items = array();

			$items['email_marketing'] = array(
				'group'  => 'marketing',
				'title'  => __( 'Connect your email marketing', 'wp-easycart' ),
				'text'   => __( 'New subscribers and buyers go to MailerLite, Kit or ActiveCampaign; Mailchimp and Klaviyo with the Email Marketing extension.', 'wp-easycart' ),
				'done'   => self::marketing_connected(),
				'plan'   => 'pro',
				'label'  => __( 'Choose a service', 'wp-easycart' ),
				'url'    => self::settings_url( 'newsletter-services' ),
				'upsell' => array( 'default', 'marketing' ),
			);
			$items['cart_reminders']  = array(
				'group'  => 'marketing',
				'title'  => __( 'Remind shoppers about carts they left', 'wp-easycart' ),
				'text'   => __( 'An email when a shopper leaves items in the cart, with a link straight back to it.', 'wp-easycart' ),
				/* 6.0.7: the V2 sequence's switch too ( the older daily reminder's option was the only one read ), as Settings › Marketing reads it */
				'done'   => class_exists( 'wp_easycart_admin_setup_marketing' ) ? wp_easycart_admin_setup_marketing::reminders_on() : (bool) get_option( 'ec_option_abandoned_cart_automation' ),
				'plan'   => 'pro',
				'label'  => __( 'Turn on reminders', 'wp-easycart' ),
				'url'    => admin_url( 'admin.php?page=wp-easycart-rates&subpage=abandon-cart' ),
				'upsell' => array( 'abandoned_cart', '' ),
			);
			$reviews                  = class_exists( 'ec_reviews' ) && method_exists( 'ec_reviews', 'settings' ) ? (array) ec_reviews::settings() : array();
			$items['review_requests'] = array(
				'group'  => 'marketing',
				'title'  => __( 'Ask for a review after delivery', 'wp-easycart' ),
				'text'   => __( 'An email a few days after an order ships, asking the customer to review what they bought.', 'wp-easycart' ),
				'done'   => ! empty( $reviews['request_enabled'] ),
				'plan'   => 'pro',
				'label'  => __( 'Turn on review requests', 'wp-easycart' ),
				'url'    => admin_url( 'admin.php?page=wp-easycart-products&subpage=reviews&tab=requests' ),
				'upsell' => array( 'default', 'marketing' ),
			);
			$offers                   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ec_offer WHERE offer_status = 'active'" );
			$items['offers']          = array(
				'group'  => 'marketing',
				'title'  => __( 'Run an offer', 'wp-easycart' ),
				'text'   => __( 'A sale, a code, free shipping over an amount or a gift with an order, with the rules you choose.', 'wp-easycart' ),
				'done'   => $offers > 0,
				'plan'   => 'pro',
				'label'  => __( 'Create an offer', 'wp-easycart' ),
				'url'    => admin_url( 'admin.php?page=wp-easycart-rates&subpage=offers' ),
				'upsell' => array( 'offers', '' ),
			);

			$no_brand        = self::products_without_brand();
			$items['brands'] = array(
				'group' => 'search',
				/* translators: %s: number of products */
				'title' => $no_brand > 0 ? sprintf( _n( 'Give %s product a brand', 'Give %s products a brand', $no_brand, 'wp-easycart' ), number_format_i18n( $no_brand ) ) : __( 'Every product has a brand', 'wp-easycart' ),
				'text'  => __( 'Google and AI shopping assistants show products with a brand and an identifier more often.', 'wp-easycart' ),
				'done'  => 0 === $no_brand,
				'plan'  => '',
				'label' => __( 'Open the products', 'wp-easycart' ),
				'url'   => admin_url( 'admin.php?page=wp-easycart-products&subpage=products' ),
			);
			$feed            = get_option( 'wp_easycart_google_feed_state' );
			$items['feed']   = array(
				'group'  => 'search',
				'title'  => __( 'Send your catalog to Google Shopping', 'wp-easycart' ),
				'text'   => __( 'A product feed Google Merchant Center, Microsoft and Pinterest read every day.', 'wp-easycart' ),
				'done'   => is_array( $feed ) && ! empty( $feed['built'] ),
				'plan'   => 'pro',
				'label'  => __( 'Set up the feed', 'wp-easycart' ),
				'url'    => self::settings_url( 'search-ai' ),
				'upsell' => array( 'google_feed', '' ),
			);
			$crawl           = get_transient( 'wpec_search_ai_crawlers' );
			$blocked         = array();
			if ( is_array( $crawl ) && isset( $crawl['bots'] ) ) {
				foreach ( (array) $crawl['bots'] as $bot ) {
					if ( empty( $bot['allowed'] ) && ! empty( $bot['name'] ) ) {
						$blocked[] = (string) $bot['name'];
					}
				}
			}
			$items['crawlers'] = array(
				'group' => 'search',
				'title' => $blocked ? __( 'Let AI assistants read your store', 'wp-easycart' ) : __( 'Check that AI assistants can read your store', 'wp-easycart' ),
				/* translators: %s: crawler names, e.g. "OAI-SearchBot, PerplexityBot" */
				'text'  => $blocked ? sprintf( __( 'Your robots.txt keeps out %s, so ChatGPT and other assistants can’t recommend your products.', 'wp-easycart' ), implode( ', ', array_slice( $blocked, 0, 3 ) ) ) : __( 'ChatGPT, Perplexity and Copilot recommend products from stores their crawlers can read.', 'wp-easycart' ),
				'done'  => is_array( $crawl ) && isset( $crawl['bots'] ) && ! $blocked && ! empty( $crawl['public'] ),
				'plan'  => '',
				'label' => __( 'Open Search & AI', 'wp-easycart' ),
				'url'   => self::settings_url( 'search-ai' ),
			);

			$level               = (string) get_option( 'ec_option_checkout_protection_level', 'standard' );
			$items['protection'] = array(
				'group' => 'status',
				'title' => 'off' === $level ? __( 'Turn checkout protection back on', 'wp-easycart' ) : __( 'Checkout protection is on', 'wp-easycart' ),
				'text'  => __( 'Card testing is blocked before it costs you payment fees.', 'wp-easycart' ),
				'done'  => 'off' !== $level,
				'plan'  => '',
				'label' => __( 'Open Checkout protection', 'wp-easycart' ),
				'url'   => self::settings_url( 'checkout-protection' ),
			);
			$items['sources']    = array(
				'group' => 'status',
				'title' => get_option( 'ec_option_order_sources', 1 ) ? __( 'Order sources are recorded', 'wp-easycart' ) : __( 'Record where orders come from', 'wp-easycart' ),
				'text'  => __( 'Each order notes where the shopper came from, ChatGPT included.', 'wp-easycart' ),
				'done'  => (bool) get_option( 'ec_option_order_sources', 1 ),
				'plan'  => '',
				'label' => __( 'Open Analytics & ads', 'wp-easycart' ),
				'url'   => self::settings_url( 'analytics', 'ec_option_order_sources' ),
			);

			foreach ( $items as $id => $item ) {
				$items[ $id ]['locked'] = ( 'pro' === $item['plan'] && ! $pro );
			}

			/**
			 * The Grow recommendations on the Settings home.
			 *
			 * @since 6.0.7
			 * @param array $items id => array( group, title, text, done, plan, label, url, upsell, locked ).
			 */
			return (array) apply_filters( 'wp_easycart_setup_grow_items', $items );
		}

		/**
		 * The ideas put aside.
		 *
		 * @return array id => true.
		 */
		private static function aside() {
			$aside = get_option( self::ASIDE_OPTION, array() );
			return is_array( $aside ) ? $aside : array();
		}

		/**
		 * The plan chip's words.
		 *
		 * @return string
		 */
		private static function plan_words() {
			return class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::badge( 'pro' ) : __( 'Pro', 'wp-easycart' );
		}

		/**
		 * One idea of the Grow list.
		 *
		 * @param string $id    Idea.
		 * @param array  $item  The idea ( items() ).
		 * @param bool   $trial Whether the trial can start here.
		 */
		private static function print_item( $id, $item, $trial ) {
			?>
			<li class="ecsu-worth-item is-info" data-grow="<?php echo esc_attr( $id ); ?>">
				<span class="ecsu-dot" aria-hidden="true"></span>
				<span class="ecsu-worth-text">
					<b><?php echo esc_html( $item['title'] ); ?>
					<?php
					if ( ! empty( $item['locked'] ) ) :
						?>
						<span class="ecsu-plan"><?php echo esc_html( self::plan_words() ); ?></span><?php endif; ?></b>
					<span><?php echo esc_html( $item['text'] ); ?></span>
				</span>
				<span class="ecsu-worth-actions">
					<?php
					if ( ! empty( $item['locked'] ) && class_exists( 'wp_easycart_admin_upsell' ) ) :
						$upsell = isset( $item['upsell'] ) ? (array) $item['upsell'] : array( 'default', '' );
						?>
						<button type="button" class="ecv2-btn" onclick="<?php echo esc_attr( wp_easycart_admin_upsell::onclick( (string) $upsell[0], isset( $upsell[1] ) ? (string) $upsell[1] : '' ) ); ?>"><?php echo esc_html( $trial ? __( 'Try Pro free', 'wp-easycart' ) : __( 'See plans', 'wp-easycart' ) ); ?></button>
					<?php else : ?>
						<a class="ecv2-btn" href="<?php echo esc_url( $item['url'] ); ?>"><?php echo esc_html( $item['label'] ); ?></a>
					<?php endif; ?>
					<button type="button" class="ecv2-btn ecsu-btn-quiet" data-ecsu-grow="hide" data-id="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Not now', 'wp-easycart' ); ?></button>
				</span>
			</li>
			<?php
		}

		/** The Grow section, under Worth a look on the Settings home. */
		public static function print_section() {
			$items = self::items();
			$aside = self::aside();
			$open  = array();
			$later = array();
			$done  = array();
			foreach ( $items as $id => $item ) {
				if ( ! empty( $item['done'] ) ) {
					$done[ $id ] = $item;
				} elseif ( isset( $aside[ $id ] ) ) {
					$later[ $id ] = $item;
				} else {
					$open[ $id ] = $item;
				}
			}
			$trial = class_exists( 'wp_easycart_admin_edition' ) && method_exists( 'wp_easycart_admin_edition', 'offers_trial' ) && wp_easycart_admin_edition::offers_trial();
			/* 6.0.7 ( D16 of the remaining settings plan ): the top three ideas show and the others fold under "N more ideas"; every
			   marketing job, with its numbers, is on Settings › Marketing. */
			$rest = array_slice( $open, self::SHOWN, null, true );
			$open = array_slice( $open, 0, self::SHOWN, true );
			$page = ( class_exists( 'wp_easycart_admin_settings_registry' ) && wp_easycart_admin_settings_registry::has( 'marketing' ) ) ? self::settings_url( 'marketing' ) : '';
			?>
		<section class="ecsu-grow" id="ecsu_grow" aria-labelledby="ecsu_grow_title">
			<div class="ecsu-section-head">
				<h2 id="ecsu_grow_title"><?php esc_html_e( 'Grow', 'wp-easycart' ); ?></h2>
				<span><?php esc_html_e( 'Ideas for marketing and search. None of them stop you selling, so they wait here instead of in setup.', 'wp-easycart' ); ?></span>
				<?php if ( '' !== $page ) : ?>
					<a class="ecsu-link ecsu-section-link" href="<?php echo esc_url( $page ); ?>"><?php esc_html_e( 'Every marketing job, with its numbers', 'wp-easycart' ); ?></a>
				<?php endif; ?>
			</div>
			<?php if ( $open ) : ?>
				<ul class="ecsu-worth-list ecsu-grow-list">
					<?php
					foreach ( $open as $id => $item ) {
						self::print_item( $id, $item, $trial );
					}
					?>
				</ul>
				<?php if ( $rest ) : ?>
					<details class="ecsu-aside-list ecsu-grow-more">
						<?php /* translators: %s: number of ideas */ ?>
						<summary><?php echo esc_html( sprintf( _n( '%s more idea', '%s more ideas', count( $rest ), 'wp-easycart' ), number_format_i18n( count( $rest ) ) ) ); ?></summary>
						<ul class="ecsu-worth-list ecsu-grow-list">
							<?php
							foreach ( $rest as $id => $item ) {
								self::print_item( $id, $item, $trial );
							}
							?>
						</ul>
					</details>
				<?php endif; ?>
			<?php else : ?>
				<p class="ecsu-empty"><?php esc_html_e( 'Nothing new right now.', 'wp-easycart' ); ?></p>
			<?php endif; ?>
			<?php if ( $later ) : ?>
				<details class="ecsu-aside-list">
					<?php /* translators: %s: number of ideas */ ?>
					<summary><?php echo esc_html( sprintf( _n( '%s put aside', '%s put aside', count( $later ), 'wp-easycart' ), number_format_i18n( count( $later ) ) ) ); ?></summary>
					<ul>
						<?php foreach ( $later as $id => $item ) : ?>
							<li><span><?php echo esc_html( $item['title'] ); ?></span> <button type="button" class="ecsu-link" data-ecsu-grow="restore" data-id="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Bring back', 'wp-easycart' ); ?></button></li>
						<?php endforeach; ?>
					</ul>
				</details>
			<?php endif; ?>
			<?php if ( $done ) : ?>
				<details class="ecsu-aside-list ecsu-grow-done">
					<?php /* translators: %s: number of things done */ ?>
					<summary><?php echo esc_html( sprintf( _n( '%s done', '%s done', count( $done ), 'wp-easycart' ), number_format_i18n( count( $done ) ) ) ); ?></summary>
					<ul>
						<?php foreach ( $done as $id => $item ) : ?>
							<li data-grow-done="<?php echo esc_attr( $id ); ?>"><span class="ecsu-grow-tick" aria-hidden="true">✓</span> <span><?php echo esc_html( $item['title'] ); ?></span> <a class="ecsu-link" href="<?php echo esc_url( $item['url'] ); ?>"><?php esc_html_e( 'Open', 'wp-easycart' ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				</details>
			<?php endif; ?>
		</section>
			<?php
		}

		/** AJAX ecv2_setup_grow: put an idea aside, or bring it back; answers the section again. */
		public static function ajax() {
			ecv2_setup_guard();
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_setup_guard() checks the nonce and capability above.
			$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
			$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : 'hide';
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$items = self::items();
			if ( ! isset( $items[ $id ] ) ) {
				wp_send_json_error( array( 'message' => __( 'Nothing to put aside.', 'wp-easycart' ) ) );
			}
			$aside = self::aside();
			if ( 'restore' === $do ) {
				unset( $aside[ $id ] );
			} else {
				$aside[ $id ] = true;
			}
			update_option( self::ASIDE_OPTION, $aside, false );
			ob_start();
			self::print_section();
			wp_send_json_success( array( 'html' => (string) ob_get_clean() ) );
		}
	}

	wp_easycart_admin_setup_grow::init();

endif;
