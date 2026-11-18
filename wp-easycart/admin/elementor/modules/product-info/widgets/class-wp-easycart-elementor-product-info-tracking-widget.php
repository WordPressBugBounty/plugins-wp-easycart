<?php
/**
 * Product Tracking widget ( wp_easycart_product_tracking, 6.0.7 ).
 *
 * Code only: shoppers see nothing. It tells the store's analytics that a shopper viewed the product, with a switch for each
 * part ( Meta Pixel ViewContent, Google Analytics view_item, Reports' product views, structured data, the extensions hook ), and
 * adds what the other widgets never sent: a Tag Manager data layer event, the other pixels on the page ( Pinterest, TikTok,
 * Snapchat, Microsoft Advertising, Reddit, Google Ads remarketing; each only when its code is on the page and, while the store
 * asks for cookie consent, after marketing consent ) and the store's own code, called with the product.
 *
 * While a page holds one it decides the product's view events: the other product widgets and the product template send
 * nothing of their own for it ( WP_EasyCart_Product_Tracking claims the product, wp_easycart_product_views listens ). Replaces
 * the older code-only widget wp_easycart_product_details_meta. In the editor it draws a card listing what it sends.
 *
 * @package  Wp_Easycart_Elementor
 * @since    6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-wp-easycart-elementor-product-info-widget-base.php';

if ( ! class_exists( 'WP_EasyCart_Elementor_Product_Info_Tracking_Widget' ) && class_exists( 'WP_EasyCart_Elementor_Product_Info_Widget_Base' ) ) :

	/**
	 * Product Tracking.
	 */
	class WP_EasyCart_Elementor_Product_Info_Tracking_Widget extends WP_EasyCart_Elementor_Product_Info_Widget_Base {

		/**
		 * Help page.
		 *
		 * @var string
		 */
		protected static $ec_help = 'product-meta';

		/**
		 * Products whose script this request already printed.
		 *
		 * @var array
		 */
		private static $printed = array();

		/**
		 * Name.
		 *
		 * @return string
		 */
		public function get_name() {
			return 'wp_easycart_product_tracking';
		}

		/**
		 * Title.
		 *
		 * @return string
		 */
		public function get_title() {
			return __( 'Product Tracking', 'wp-easycart' );
		}

		/**
		 * Icon.
		 *
		 * @return string
		 */
		public function get_icon() {
			return 'eicon-code';
		}

		/**
		 * Keywords.
		 *
		 * @return array
		 */
		protected function ec_keywords() {
			return array( 'tracking', 'analytics', 'pixel', 'meta', 'facebook', 'google analytics', 'ga4', 'tag manager', 'gtm', 'data layer', 'pinterest', 'tiktok', 'snapchat', 'microsoft', 'bing', 'reddit', 'google ads', 'remarketing', 'schema', 'code' );
		}

		/**
		 * A switch.
		 *
		 * @param string $id          Control ID.
		 * @param string $label       Label.
		 * @param bool   $is_on       On by default.
		 * @param string $description Help.
		 * @param array  $args        Extra arguments ( condition ).
		 */
		private function toggle( $id, $label, $is_on, $description = '', $args = array() ) {
			$control = array(
				'label'   => $label,
				'type'    => \Elementor\Controls_Manager::SWITCHER,
				'default' => $is_on ? 'yes' : '',
			);
			if ( '' !== $description ) {
				$control['description'] = $description;
			}
			$this->add_control( $id, array_merge( $control, $args ) );
		}

		/**
		 * Controls.
		 */
		protected function register_controls() {
			$this->ec_register_product_controls();

			$this->start_controls_section(
				'section_tracking',
				array(
					'label' => __( 'What it sends', 'wp-easycart' ),
					'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
				)
			);
			$this->pi_note( 'tracking_note', esc_html__( 'Shoppers see nothing. While this widget is on a page it decides what the product’s view sends: the other WP EasyCart widgets and the product template stop sending their own.', 'wp-easycart' ) );
			$this->toggle( 'send_meta', __( 'Meta Pixel: ViewContent', 'wp-easycart' ), true, __( 'Uses the Pixel ID in WP EasyCart › Settings › Marketing › Analytics & ads, and the Conversions API when WP EasyCart PRO sends it.', 'wp-easycart' ) );
			$this->toggle( 'send_ga4', __( 'Google Analytics: view_item', 'wp-easycart' ), true, __( 'Uses the Measurement ID in WP EasyCart › Settings › Marketing › Analytics & ads ( through gtag or Tag Manager, as set there ).', 'wp-easycart' ) );
			$this->toggle( 'ga4_categories', __( 'Send the product’s categories', 'wp-easycart' ), true, __( 'Adds item_category … item_category5.', 'wp-easycart' ), array( 'condition' => array( 'send_ga4' => 'yes' ) ) );
			$this->toggle( 'send_reports', __( 'Count the view in Reports', 'wp-easycart' ), true );
			$this->toggle( 'send_schema', __( 'Product data for search engines', 'wp-easycart' ), true, __( 'The product’s structured data ( price, stock, reviews ) for Google and AI assistants.', 'wp-easycart' ) );
			$this->toggle( 'send_hook', __( 'Extensions and server events', 'wp-easycart' ), true, __( 'Lets WP EasyCart PRO’s server events and extensions ( such as Email Marketing’s Klaviyo Viewed Product ) know about the view.', 'wp-easycart' ) );
			$this->end_controls_section();

			$this->start_controls_section(
				'section_details',
				array(
					'label' => __( 'Event details', 'wp-easycart' ),
					'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
				)
			);
			$this->add_control(
				'value_source',
				array(
					'label'       => __( 'Value sent', 'wp-easycart' ),
					'type'        => \Elementor\Controls_Manager::SELECT,
					'default'     => 'price',
					'options'     => array(
						'price' => __( 'The product’s price', 'wp-easycart' ),
						'none'  => __( 'No value', 'wp-easycart' ),
					),
					'description' => __( 'A price the store hides ( sign in for prices, catalog or inquiry mode ) is never sent.', 'wp-easycart' ),
				)
			);
			$this->toggle( 'meta_category', __( 'Send the first category to Meta', 'wp-easycart' ), true, __( 'As content_category.', 'wp-easycart' ), array( 'condition' => array( 'send_meta' => 'yes' ) ) );
			$this->add_control(
				'pixel_item_id',
				array(
					'label'       => __( 'Product ID for other tags', 'wp-easycart' ),
					'type'        => \Elementor\Controls_Manager::SELECT,
					'default'     => 'sku',
					'options'     => array(
						'sku'        => __( 'SKU ( as in your Google product feed )', 'wp-easycart' ),
						'product_id' => __( 'Product ID ( as in your Meta catalog )', 'wp-easycart' ),
					),
					'description' => __( 'The ID the data layer, Google Ads and the other pixels send. Match the catalog each one reads.', 'wp-easycart' ),
				)
			);
			$this->end_controls_section();

			$this->start_controls_section(
				'section_datalayer',
				array(
					'label' => __( 'Tag Manager data layer', 'wp-easycart' ),
					'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
				)
			);
			$this->toggle( 'send_datalayer', __( 'Push a data layer event', 'wp-easycart' ), false, __( 'For tags you build in Google Tag Manager. Pushed whether or not Google Analytics goes through Tag Manager.', 'wp-easycart' ) );
			$this->add_control(
				'datalayer_event',
				array(
					'label'       => __( 'Event name', 'wp-easycart' ),
					'type'        => \Elementor\Controls_Manager::TEXT,
					'default'     => '',
					'placeholder' => 'wpec_product_view',
					'condition'   => array( 'send_datalayer' => 'yes' ),
					'ai'          => array( 'active' => false ),
				)
			);
			$this->pi_note( 'datalayer_note', esc_html__( 'The event carries wpec_product: id, product_id, sku, content_id, name, brand, category, categories, price, currency, url, image and in_stock.', 'wp-easycart' ), array( 'condition' => array( 'send_datalayer' => 'yes' ) ) );
			$this->end_controls_section();

			$this->start_controls_section(
				'section_pixels',
				array(
					'label' => __( 'Other tags on your site', 'wp-easycart' ),
					'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
				)
			);
			$this->pi_note( 'pixels_note', esc_html__( 'Turn on the ones whose code is already on your site ( added by another plugin, your theme or Tag Manager ). Each is sent only when its code is on the page and, while your store asks for cookie consent, once the shopper agrees to marketing cookies.', 'wp-easycart' ) );
			$this->toggle( 'send_google_ads', __( 'Google Ads: dynamic remarketing', 'wp-easycart' ), false );
			$this->add_control(
				'google_ads_id',
				array(
					'label'       => __( 'Google Ads tag ID', 'wp-easycart' ),
					'type'        => \Elementor\Controls_Manager::TEXT,
					'default'     => '',
					'placeholder' => 'AW-123456789',
					'condition'   => array( 'send_google_ads' => 'yes' ),
					'ai'          => array( 'active' => false ),
				)
			);
			foreach ( WP_EasyCart_Product_Tracking::pixels() as $key => $pixel ) {
				$this->toggle( 'send_' . $key, $pixel[0], false );
			}
			$this->end_controls_section();

			$this->start_controls_section(
				'section_custom',
				array(
					'label' => __( 'Custom code', 'wp-easycart' ),
					'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
				)
			);
			$this->add_control(
				'custom_code',
				array(
					'label'       => __( 'JavaScript', 'wp-easycart' ),
					'type'        => \Elementor\Controls_Manager::CODE,
					'language'    => 'javascript',
					'rows'        => 10,
					'default'     => '',
					'label_block' => true,
					'placeholder' => 'fbq( "trackCustom", "ProductSeen", { sku: product.sku } );',
				)
			);
			$this->pi_note( 'custom_code_note', esc_html__( 'Runs once when the page loads, with product = { id, product_id, sku, content_id, name, brand, category, categories, price, currency, url, image, in_stock }. Only on pages saved by someone who may add scripts to your site.', 'wp-easycart' ) );
			$this->toggle( 'custom_consent', __( 'Wait for marketing consent', 'wp-easycart' ), true, __( 'While your store asks for cookie consent, the code waits until the shopper agrees.', 'wp-easycart' ) );
			$this->end_controls_section();
		}

		/**
		 * Output: the scripts on the storefront, a card in the editor.
		 */
		protected function render() {
			$settings = $this->get_settings_for_display();
			$product  = $this->ec_product( $settings, true );
			if ( ! $product || empty( $product->product_id ) ) {
				$this->ec_no_product_notice();
				return;
			}
			if ( $this->ec_is_editor() ) {
				$this->editor_card( $product, $settings );
				return;
			}
			if ( self::ec_is_loop_card() || ! class_exists( 'wp_easycart_product_views' ) ) {
				return;
			}
			$id = (int) $product->product_id;
			if ( isset( self::$printed[ $id ] ) ) {
				return;
			}
			self::$printed[ $id ] = true;
			WP_EasyCart_Product_Tracking::claim( $settings );
			$value      = ! isset( $settings['value_source'] ) || 'none' !== $settings['value_source'];
			$categories = wp_easycart_product_views::categories( $product );
			wp_easycart_product_views::send(
				$product,
				WP_EasyCart_Product_Tracking::parts( $settings ),
				array(
					'owner' => true,
					'scope' => ( isset( $settings['ec_product_source'] ) && 'pick' === $settings['ec_product_source'] ) ? 'pick' : 'page',
					'ga4'   => array(
						'categories' => WP_EasyCart_Product_Tracking::on( $settings, 'ga4_categories', true ),
						'value'      => $value,
					),
					'meta'  => array(
						'value'    => $value,
						'category' => ( WP_EasyCart_Product_Tracking::on( $settings, 'meta_category', true ) && isset( $categories[0] ) ) ? $categories[0] : '',
					),
				)
			);
			echo WP_EasyCart_Product_Tracking::script( $product, $settings ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed script around JSON encoded with JSON_HEX_TAG / JSON_HEX_AMP.
		}

		/**
		 * The editor card: what the widget sends for this product, and what still needs setting up.
		 *
		 * @param object $product  ec_product.
		 * @param array  $settings Settings.
		 */
		private function editor_card( $product, $settings ) {
			$states = array(
				'ready' => __( 'Ready', 'wp-easycart' ),
				'setup' => __( 'Set up', 'wp-easycart' ),
				'off'   => __( 'Off', 'wp-easycart' ),
			);
			echo '<div class="wpec-el wpec-pi-tracking" role="note">';
			echo '<div class="wpec-pi-tracking__head"><span class="wpec-pi-tracking__icon" aria-hidden="true"></span><div><strong>' . esc_html__( 'Product Tracking', 'wp-easycart' ) . '</strong>';
			/* translators: %s: product name. */
			echo '<span>' . esc_html( sprintf( __( 'Shoppers see nothing here. It tells your analytics when someone views %s.', 'wp-easycart' ), $this->pi_name( $product ) ) ) . '</span></div></div>';
			echo '<ul class="wpec-pi-tracking__list">';
			foreach ( WP_EasyCart_Product_Tracking::statuses( $settings ) as $line ) {
				echo '<li class="is-' . esc_attr( $line['state'] ) . '"><span class="wpec-pi-tracking__state">' . esc_html( $states[ $line['state'] ] ) . '</span><span class="wpec-pi-tracking__label">' . esc_html( $line['label'] );
				if ( '' !== $line['note'] ) {
					echo '<small>' . esc_html( $line['note'] ) . '</small>';
				}
				echo '</span></li>';
			}
			echo '</ul></div>';
		}
	}

endif;
