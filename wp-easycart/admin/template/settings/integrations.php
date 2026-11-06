<?php
/**
 * Settings › Integrations ( V2 declaration ).
 *
 * Merges the classic "Third Party" page ( legacy slug `third-party`: Google
 * Analytics, GA4, Google Ads, Google Merchant, Meta Pixel, MailerLite,
 * ConvertKit, ActiveCampaign, ShareASale, Amazon S3, DecoNetwork ) and the
 * "Cart Importer" page ( legacy slug `cart-importer`: Square, WooCommerce,
 * osCommerce and the retired Shopify importer ) into one page, one section
 * per service. The DecoNetwork "allow blank item purchase" switch moved here
 * from the Additional Settings page ( `miscellaneous` ).
 *
 * 6.0.2: MailerLite, ConvertKit ( Kit ) and ActiveCampaign moved to their own
 * page, Settings › Email marketing ( email-marketing.php ); a short section
 * here points there.
 *
 * Only the Universal Analytics ID was editable in the free plugin; every
 * other service is declared with 'pro' => true and unlocks through the gate.
 * PRO attaches the pieces a declaration cannot express ( the DecoNetwork setup
 * notes, the ConvertKit form and ActiveCampaign list pickers that are filled
 * from each service's API ) from wp-easycart-pro/admin/template/settings/integrations.php.
 * 6.0.2: the Google Merchant attribute spreadsheet moved to Settings › Search &
 * AI ( section google-attributes ); the Google Merchant section here is a
 * signpost, unless a PRO older than 6.0.2 still draws the spreadsheet here.
 *
 * 6.0.2: the Meta Pixel section adds sitewide loading, advanced matching and
 * Limited Data Use ( browser side in the free plugin, wp_easycart_meta ) and the
 * Conversions API rows ( PRO 6.0.2 attaches their runtime, a recent events
 * table as the section 'render' and a Send test event section action ). The
 * Cookie consent section ( free ) makes the Meta and Google tags wait for the
 * shopper's answer in the store's cookie banner ( wp_easycart_consent,
 * wp_easycart_has_marketing_consent() ); 6.0.2 says which banner it found and how
 * to check it.
 *
 * 6.0.3: importing moved to Products › Import ( wp_easycart_admin_import ); the
 * cart importer section points there.
 *
 * 6.0.7: Google Analytics, Google Ads, the Meta Pixel, ShareASale, Cookie consent, Order sources and Store activity moved to
 * Settings › Analytics & ads ( analytics.php ), their helpers with them; a section here points there.
 *
 * @since 6.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wp_easycart_settings_integrations_sanitize_host' ) ) {
	/**
	 * DecoNetwork store address. The storefront builds links as
	 * 'https://' . option . path, so strip any scheme and trailing slash the
	 * merchant pastes in.
	 */
	function wp_easycart_settings_integrations_sanitize_host( $value, $field ) {
		$value = trim( sanitize_text_field( (string) $value ) );
		$value = preg_replace( '#^[a-z]+://#i', '', $value );
		return rtrim( $value, '/' );
	}
}

if ( ! function_exists( 'wp_easycart_settings_integrations_remote_options' ) ) {
	/**
	 * Starting option list for the ConvertKit form / ActiveCampaign list
	 * pickers: the "choose one" entry plus the stored value, so the row renders
	 * and validates even before PRO fills it from the service's API.
	 */
	function wp_easycart_settings_integrations_remote_options( $key, $placeholder, $stored_label ) {
		$options = array( '0' => $placeholder );
		$stored  = (string) get_option( $key, '' );
		if ( '' !== $stored && '0' !== $stored ) {
			$options[ $stored ] = sprintf( $stored_label, $stored );
		}
		return $options;
	}
}

if ( ! function_exists( 'wp_easycart_settings_integrations_render_email_marketing' ) ) {
	/**
	 * Where MailerLite, Kit and ActiveCampaign went ( 6.0.2: Settings › Email marketing ).
	 *
	 * @since 6.0.2
	 * @param array $page    Page declaration.
	 * @param array $section Section declaration.
	 */
	function wp_easycart_settings_integrations_render_email_marketing( $page, $section ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- the engine's section 'render' signature.
		$url = class_exists( 'wp_easycart_admin_settings_registry' ) ? wp_easycart_admin_settings_registry::page_url( 'newsletter-services' ) : admin_url( 'admin.php?page=wp-easycart-settings&subpage=newsletter-services' );
		echo '<p class="ecst-row-desc" style="margin:0;">' . esc_html__( 'Newsletter subscribers, customers, orders and abandoned carts for these services are set up on their own page.', 'wp-easycart' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Open Email marketing', 'wp-easycart' ) . '</a></p>';
	}
}

if ( ! function_exists( 'wp_easycart_settings_integrations_render_google_merchant' ) ) {
	/**
	 * Section body for Google Merchant.
	 *
	 * 6.0.2: everything for Google Shopping is on Settings › Search & AI ( the product feed, Connect Google, feed options and
	 * the attribute spreadsheet, moved from here ), so this section points there and says whether Merchant Center is
	 * connected. With WP EasyCart PRO older than 6.0.2 the section keeps its old form ( 'moved_to' is not set ): that PRO
	 * swaps in the spreadsheet tool here, and without it this short summary shows under the lock.
	 *
	 * @param array $page    Page declaration.
	 * @param array $section Section declaration.
	 */
	function wp_easycart_settings_integrations_render_google_merchant( $page, $section ) {
		$search_ai = admin_url( 'admin.php?page=wp-easycart-settings&subpage=search-ai' );
		if ( empty( $section['moved_to'] ) ) {
			echo '<p class="ecst-row-desc" style="margin:0;">' . esc_html__( 'Download a CSV of your catalogue, fill in the Google Shopping attributes ( product category, gender, age group, sizes ) and upload it back. The product feed Google fetches every day is on Settings › Search & AI.', 'wp-easycart' ) . ' <a href="' . esc_url( $search_ai . '#ecst-sec-google-feed' ) . '">' . esc_html__( 'Google product feed', 'wp-easycart' ) . '</a></p>';
			return;
		}
		echo '<p class="ecst-row-desc" style="margin:0 0 10px;">' . esc_html__( 'Your Google product feed, the Connect Google option for Merchant Center and the Google attributes spreadsheet are all on Settings › Search & AI.', 'wp-easycart' ) . '</p>';
		if ( class_exists( 'wp_easycart_google_merchant_pro' ) && method_exists( 'wp_easycart_google_merchant_pro', 'connected' ) ) {
			$connected = wp_easycart_google_merchant_pro::connected();
			echo '<p class="ecst-row-desc" style="margin:0 0 10px;"><span class="dashicons dashicons-' . esc_attr( $connected ? 'yes-alt' : 'minus' ) . '" aria-hidden="true" style="font-size:16px;width:16px;height:16px;vertical-align:-3px;margin-right:4px;"></span>' . esc_html( $connected ? __( 'Google Merchant Center is connected.', 'wp-easycart' ) : __( 'Google Merchant Center is not connected.', 'wp-easycart' ) ) . '</p>';
		}
		echo '<div style="display:flex;flex-wrap:wrap;gap:8px;">';
		echo '<a class="ecv2-btn ecv2-btn-primary" href="' . esc_url( $search_ai . '#ecst-sec-google-feed' ) . '"><span class="dashicons dashicons-rss" aria-hidden="true"></span> ' . esc_html__( 'Google product feed', 'wp-easycart' ) . '</a>';
		echo '<a class="ecv2-btn" href="' . esc_url( $search_ai . '#ecst-sec-google-attributes' ) . '"><span class="dashicons dashicons-media-spreadsheet" aria-hidden="true"></span> ' . esc_html__( 'Google attributes in bulk', 'wp-easycart' ) . '</a>';
		echo '</div>';
	}
}

if ( ! function_exists( 'wp_easycart_settings_integrations_render_moved' ) ) {
	/**
	 * 6.0.7: a section that moved to a page of its own ( 'moved_to' ): what it holds, a link there, and an older link to one of its old
	 * sections ( 'moved_ids', e.g. #ecst-sec-meta-pixel ) sent on to it.
	 *
	 * @param array $page    Page.
	 * @param array $section Section.
	 */
	function wp_easycart_settings_integrations_render_moved( $page, $section ) {
		$to  = isset( $section['moved_to'] ) ? sanitize_key( $section['moved_to'] ) : '';
		$url = admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . $to );
		$ids = isset( $section['moved_ids'] ) ? array_values( array_map( 'sanitize_key', (array) $section['moved_ids'] ) ) : array();
		if ( $ids ) {
			echo '<script>( function() { var h = String( window.location.hash || "" ).replace( /^#/, "" ); if ( -1 !== ' . wp_json_encode( $ids ) . '.indexOf( h ) ) { window.location.replace( ' . wp_json_encode( $url ) . ' + "#" + h ); } } )();</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON of fixed values.
		}
		$title = isset( $section['title'] ) ? (string) $section['title'] : '';
		/* translators: %s: settings page, such as Analytics & ads */
		$has = sprintf( __( '%s has a page of its own now.', 'wp-easycart' ), $title );
		/* translators: %s: settings page, such as Analytics & ads */
		echo '<p class="ecst-desc">' . esc_html( $has ) . ' <a href="' . esc_url( $url ) . '">' . esc_html( sprintf( __( 'Open %s', 'wp-easycart' ), $title ) ) . '</a></p>';
	}
}

if ( ! function_exists( 'wp_easycart_settings_integrations_render_cart_importer' ) ) {
	/**
	 * Section body: 6.0.3 moved importing to Products › Import ( wp_easycart_admin_import: WooCommerce, Square and CSV files,
	 * with a trial, progress, a report and an undo ). The osCommerce importer and the Shopify notice are gone; this section
	 * points there.
	 */
	function wp_easycart_settings_integrations_render_cart_importer( $page, $section ) {
		$url = class_exists( 'wp_easycart_admin_import' ) ? wp_easycart_admin_import::url() : admin_url( 'admin.php?page=wp-easycart-products&subpage=import' );
		?>
		<div class="ecst-row" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
			<div class="ecst-row-text">
				<span class="ecst-label"><?php esc_html_e( 'Importing moved to Products › Import', 'wp-easycart' ); ?></span>
				<span class="ecst-row-desc"><?php esc_html_e( 'Bring products in from WooCommerce on this site, from Square or from a CSV file, try ten first, and see a report of everything that came across.', 'wp-easycart' ); ?></span>
			</div>
			<div class="ecst-row-control"><a class="ecv2-btn ecv2-btn-primary" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Open the importer', 'wp-easycart' ); ?></a></div>
		</div>
		<?php
	}
}

return array(
	'slug'        => 'integrations',
	'title'       => __( 'Integrations', 'wp-easycart' ),
	'description' => __( 'Amazon S3 downloads, DecoNetwork and Premium extensions. AI assistants and the analytics and ads tags have pages of their own.', 'wp-easycart' ),
	'group'       => 'advanced',
	'order'       => 20,
	'icon'        => 'admin-plugins',
	'docs'        => array( 'settings', 'third-party', 'google-analytics' ),
	'legacy'      => array( 'third-party', 'cart-importer' ),
	'upsell'      => 'default',
	'sections'    => array(

		'amazon-s3' => array(
			'title'  => __( 'Amazon S3', 'wp-easycart' ),
			'hint'   => __( 'Serve download product files from an S3 bucket instead of the WordPress uploads folder', 'wp-easycart' ),
			'fields' => array(
				'ec_option_amazon_key' => array(
					'type'     => 'text',
					'label'    => __( 'Access key ID', 'wp-easycart' ),
					'desc'     => __( 'From an IAM user with read access to the bucket.', 'wp-easycart' ),
					'default'  => '',
					'pro'      => true,
					'keywords' => array( 'aws', 's3', 'access key', 'downloads' ),
					'legacy'   => array( 'page' => 'third-party', 'section' => 'Amazon S3 Setup', 'label' => 'Amazon Key' ),
				),
				'ec_option_amazon_secret' => array(
					'type'     => 'password',
					'label'    => __( 'Secret access key', 'wp-easycart' ),
					'desc'     => __( 'Keep this private. Only used from your server to sign download requests.', 'wp-easycart' ),
					'default'  => '',
					'pro'      => true,
					'keywords' => array( 'aws', 's3', 'secret key' ),
					'legacy'   => array( 'page' => 'third-party', 'section' => 'Amazon S3 Setup', 'label' => 'Amazon Secret' ),
				),
				'ec_option_amazon_bucket' => array(
					'type'     => 'text',
					'label'    => __( 'Download bucket', 'wp-easycart' ),
					'desc'     => __( 'Bucket name that holds the files named on your download products.', 'wp-easycart' ),
					'default'  => '',
					'pro'      => true,
					'keywords' => array( 'aws', 's3', 'bucket', 'downloads' ),
					'legacy'   => array( 'page' => 'third-party', 'section' => 'Amazon S3 Setup', 'label' => 'Amazon Download Bucket' ),
				),
				'ec_option_amazon_bucket_region' => array(
					'type'     => 'select',
					'label'    => __( 'Bucket region', 'wp-easycart' ),
					'desc'     => __( 'The AWS region the bucket was created in.', 'wp-easycart' ),
					'default'  => '',
					'options'  => array(
						''               => __( 'None selected', 'wp-easycart' ),
						'us-east-2'      => __( 'US East (Ohio)', 'wp-easycart' ),
						'us-east-1'      => __( 'US East (N. Virginia)', 'wp-easycart' ),
						'us-west-1'      => __( 'US West (N. California)', 'wp-easycart' ),
						'us-west-2'      => __( 'US West (Oregon)', 'wp-easycart' ),
						'ca-central-1'   => __( 'Canada (Central)', 'wp-easycart' ),
						'ap-south-1'     => __( 'Asia Pacific (Mumbai)', 'wp-easycart' ),
						'ap-northeast-2' => __( 'Asia Pacific (Seoul)', 'wp-easycart' ),
						'ap-southeast-1' => __( 'Asia Pacific (Singapore)', 'wp-easycart' ),
						'ap-southeast-2' => __( 'Asia Pacific (Sydney)', 'wp-easycart' ),
						'ap-northeast-1' => __( 'Asia Pacific (Tokyo)', 'wp-easycart' ),
						'eu-central-1'   => __( 'EU (Frankfurt)', 'wp-easycart' ),
						'eu-west-1'      => __( 'EU (Ireland)', 'wp-easycart' ),
						'eu-west-2'      => __( 'EU (London)', 'wp-easycart' ),
						'sa-east-1'      => __( 'South America (Sao Paulo)', 'wp-easycart' ),
					),
					'pro'      => true,
					'keywords' => array( 'aws', 's3', 'region' ),
					'legacy'   => array( 'page' => 'third-party', 'section' => 'Amazon S3 Setup', 'label' => 'Amazon Download Bucket Region' ),
				),
			),
		),

		'deconetwork' => array(
			'title'  => __( 'DecoNetwork', 'wp-easycart' ),
			'hint'   => __( 'Products shoppers personalise in your DecoNetwork designer before adding to cart', 'wp-easycart' ),
			'fields' => array(
				'ec_option_deconetwork_url' => array(
					'type'        => 'text',
					'label'       => __( 'DecoNetwork store domain', 'wp-easycart' ),
					'desc'        => __( 'The host name of your DecoNetwork store, without https://. Design links and artwork previews are built from it.', 'wp-easycart' ),
					'default'     => '',
					'placeholder' => 'mystore.deconetwork.com',
					'pro'         => true,
					'sanitize'    => 'wp_easycart_settings_integrations_sanitize_host',
					'keywords'    => array( 'deconetwork', 'domain', 'url', 'designer' ),
					'legacy'      => array( 'page' => 'third-party', 'section' => 'DecoNetwork Setup', 'label' => 'DecoNetwork URL' ),
				),
				'ec_option_deconetwork_password' => array(
					'type'     => 'password',
					'label'    => __( 'Order commit password', 'wp-easycart' ),
					'desc'     => __( 'The custom order commit value you set under DecoNetwork API settings, not your account password. Sent with each paid order so DecoNetwork marks the designs as ordered.', 'wp-easycart' ),
					'default'  => '',
					'pro'      => true,
					'keywords' => array( 'deconetwork', 'password', 'order commit', 'auth' ),
					'legacy'   => array( 'page' => 'third-party', 'section' => 'DecoNetwork Setup', 'label' => 'DecoNetwork Order Password' ),
				),
				'ec_option_deconetwork_allow_blank_products' => array(
					'type'     => 'toggle',
					'label'    => __( 'Sell undecorated items too', 'wp-easycart' ),
					'desc'     => __( 'Shows a quantity box and Add to cart button next to the Design now button on DecoNetwork products, so shoppers can buy the blank item without designing it.', 'wp-easycart' ),
					'default'  => 0,
					'keywords' => array( 'deconetwork', 'blank', 'design now', 'decoration' ),
					'legacy'   => array( 'page' => 'miscellaneous', 'section' => 'Additional Options', 'label' => 'DecoNetwork - Allow Blank Item Purchase' ),
				),
			),
		),

		/* 6.0.2: the accounting and sales-channel extensions ( Premium ), with a way to the rest. Each row says whether the
		   extension is on, or what Premium adds ( wp_easycart_admin_extensions::print_integrations_section() ). */
		'premium-extensions' => array(
			'title'  => __( 'Premium extensions', 'wp-easycart' ),
			'hint'   => __( 'QuickBooks Online, QuickBooks Desktop, Xero, Facebook & Instagram and the rest of the extensions', 'wp-easycart' ),
			'icon'   => 'puzzle',
			'fields' => array(),
			'render' => array( 'wp_easycart_admin_extensions', 'print_integrations_section' ),
		),

		/* 6.0.7: AI assistants have a page of their own, first in Advanced ( ai-assistants.php ). */
		'ai-assistants-moved' => array(
			'title'     => __( 'AI assistants', 'wp-easycart' ),
			'hint'      => __( 'Let your own AI assistant, such as Claude, set up and run your store', 'wp-easycart' ),
			'moved_to'  => 'ai-assistants',
			'moved_ids' => array( 'ecst-sec-ai-assistants' ),
			'keywords'  => array( 'ai', 'claude', 'mcp', 'assistant' ),
			'fields'    => array(),
			'render'    => 'wp_easycart_settings_integrations_render_moved',
		),

		/* 6.0.7: Google Analytics, Google Ads, the Meta Pixel, ShareASale, cookie consent, order sources and store activity moved to
		   Settings › Analytics & ads ( analytics.php ). Their old links land there ( the signpost below, wp_easycart_admin_setup::old_address() ). */
		'analytics'        => array(
			'title'    => __( 'Analytics & ads', 'wp-easycart' ),
			'hint'     => __( 'Google Analytics, Google Ads, the Meta Pixel, ShareASale, cookie consent, order sources and store activity', 'wp-easycart' ),
			'moved_to' => 'analytics',
			'keywords' => array( 'google analytics', 'ga4', 'google ads', 'meta pixel', 'facebook pixel', 'shareasale', 'cookie consent', 'order sources', 'store activity' ),
			'fields'   => array(),
			'moved_ids' => array( 'ecst-sec-google-analytics', 'ecst-sec-google-ads', 'ecst-sec-meta-pixel', 'ecst-sec-shareasale', 'ecst-sec-cookie-consent', 'ecst-sec-order-sources', 'ecst-sec-store-activity' ),
			'render'   => 'wp_easycart_settings_integrations_render_moved',
		),

		/* 6.0.2: a signpost to Settings › Search & AI ( the feed, Connect Google and the attribute spreadsheet ), except with a
		 * WP EasyCart PRO older than 6.0.2, which still draws the spreadsheet here ( 'moved_to' tells PRO 6.0.2 to leave it be ). */
		'google-merchant' => ( defined( 'WP_EASYCART_ADMIN_PRO_VERSION' ) && version_compare( WP_EASYCART_ADMIN_PRO_VERSION, '6.0.2', '<' ) ) ? array(
			'title'  => __( 'Google Merchant', 'wp-easycart' ),
			'hint'   => __( 'Edit the Google attributes of many products at once in a spreadsheet', 'wp-easycart' ),
			'pro'    => true,
			'fields' => array(),
			'render' => 'wp_easycart_settings_integrations_render_google_merchant',
		) : array(
			'title'    => __( 'Google Merchant Center', 'wp-easycart' ),
			'hint'     => __( 'Your product feed, Connect Google and bulk attributes are on Search & AI', 'wp-easycart' ),
			'moved_to' => 'search-ai',
			'keywords' => array( 'google merchant', 'merchant center', 'google shopping', 'product feed', 'connect google', 'google attributes', 'csv' ),
			'fields'   => array(),
			'render'   => 'wp_easycart_settings_integrations_render_google_merchant',
		),

		'email-marketing' => array(
			'title'  => __( 'MailerLite, Kit and ActiveCampaign', 'wp-easycart' ),
			'hint'   => __( 'Moved to Settings › Email marketing in 6.0.2', 'wp-easycart' ),
			'fields' => array(),
			'render' => 'wp_easycart_settings_integrations_render_email_marketing',
		),

		'cart-importer' => array(
			'title'  => __( 'Cart importer', 'wp-easycart' ),
			'hint'   => __( 'Now under Products › Import: WooCommerce, Square and CSV files', 'wp-easycart' ),
			'fields' => array(),
			'render' => 'wp_easycart_settings_integrations_render_cart_importer',
		),
	),
);
