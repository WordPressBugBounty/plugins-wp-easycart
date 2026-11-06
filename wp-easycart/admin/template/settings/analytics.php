<?php
/**
 * Settings › Analytics & ads ( V2 declaration ).
 *
 * 6.0.7 ( D6 of the remaining settings plan, as recommended: https://claude.ai/artifact/TZiracjvGp8mNgXcPKTQxe ): what Google, Meta and
 * the store's affiliate network learn from the store, whether shoppers agreed, and what the store's own Reports count, moved from
 * Settings › Integrations to a page of their own in the Marketing group. Every key, legacy entry and section id stays as it was on
 * Integrations, so saved settings, the admin search and older links ( Integrations sends #ecst-sec- and &highlight= links of these
 * sections here ) keep working; no row is behind Show advanced settings any more ( D7 ). The page is drawn by the setup area
 * wp_easycart_admin_setup_analytics: consent first, then each tag in three steps, with these sections whole in a box per tag.
 *
 * Sections, in that order: Cookie consent ( Free ), Google Analytics, Google Ads, Meta Pixel ( the Pixel and its server events ), ShareASale
 * ( Pro ), Order sources and Store activity ( Free ). The section helpers moved with them and keep their names
 * ( wp_easycart_settings_integrations_* ): other code calls some of them.
 *
 * WP EasyCart PRO 6.0.2 to 6.0.6 attach the Conversions API's recent events and Send test event to the Meta Pixel section through
 * wp_easycart_settings_page_integrations; wp_easycart_admin_setup_analytics::page_filter() hands this page's section to the same
 * function ( wp_easycart_pro_settings_integrations_meta_section() ).
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wp_easycart_settings_integrations_sanitize_ga_id' ) ) {
	/**
	 * The option set ships 'UA-XXXXXXX-X' as the Universal Analytics default and
	 * every reader treats that placeholder as "not set", so store it as empty.
	 */
	function wp_easycart_settings_integrations_sanitize_ga_id( $value, $field ) {
		$value = trim( sanitize_text_field( (string) $value ) );
		return ( 'UA-XXXXXXX-X' === strtoupper( $value ) ) ? '' : $value;
	}
}

if ( ! function_exists( 'wp_easycart_settings_integrations_sanitize_hex' ) ) {
	/** Google Ads conversion color: six hex digits without a leading '#'. */
	function wp_easycart_settings_integrations_sanitize_hex( $value, $field ) {
		$value = preg_replace( '/[^0-9a-f]/i', '', (string) $value );
		return substr( $value, 0, 6 );
	}
}

if ( ! function_exists( 'wp_easycart_settings_integrations_clear_activity' ) ) {
	/**
	 * Settings › Integrations › Store activity › Clear.
	 *
	 * @since 6.0.2
	 * @return string|WP_Error
	 */
	function wp_easycart_settings_integrations_clear_activity() {
		if ( ! class_exists( 'wp_easycart_store_activity' ) ) {
			return new WP_Error( 'unavailable', __( 'This action is not available.', 'wp-easycart' ) );
		}
		wp_easycart_store_activity::clear();
		return __( 'Store activity cleared.', 'wp-easycart' );
	}
}

if ( ! function_exists( 'wp_easycart_settings_integrations_activity_consent_rows' ) ) {
	/**
	 * Store activity: one note per Cookie consent choice that nothing on this site can answer
	 * ( wp_easycart_store_activity::consent_block() ), shown while that choice is picked ( so it follows the select ).
	 *
	 * @since 6.0.2
	 * @return array Field key => html row.
	 */
	function wp_easycart_settings_integrations_activity_consent_rows() {
		$rows = array();
		if ( ! class_exists( 'wp_easycart_store_activity' ) || ! method_exists( 'wp_easycart_store_activity', 'consent_block_choices' ) ) {
			return $rows;
		}
		foreach ( wp_easycart_store_activity::consent_block_choices() as $choice ) {
			$rows[ 'ecst_store_activity_consent_' . $choice ] = array(
				'type'      => 'html',
				'label'     => __( 'Cookie consent', 'wp-easycart' ),
				'parent'    => 'ec_option_marketing_consent',
				'show_when' => $choice,
				'consent'   => $choice,
				'render'    => 'wp_easycart_settings_integrations_render_activity_consent',
			);
		}
		return $rows;
	}
}

if ( ! function_exists( 'wp_easycart_settings_integrations_render_activity_consent' ) ) {
	/**
	 * Store activity: while Cookie consent is set to a choice nothing on this site can answer, product views, searches and
	 * visits are never counted. Says so, with a one-click switch ( data-ecst-set ) to the choice that fixes it.
	 *
	 * @since 6.0.2
	 * @param array $field Field declaration ( 'consent' => the choice ).
	 * @param array $page  Page declaration.
	 * @return void
	 */
	function wp_easycart_settings_integrations_render_activity_consent( $field, $page = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- settings render callable signature.
		if ( ! class_exists( 'wp_easycart_store_activity' ) || ! method_exists( 'wp_easycart_store_activity', 'consent_block' ) ) {
			return;
		}
		$block = wp_easycart_store_activity::consent_block( isset( $field['consent'] ) ? (string) $field['consent'] : null );
		if ( ! $block ) {
			return;
		}
		echo '<div class="ecck-note is-error">';
		echo '<span class="ecck-ic dashicons dashicons-dismiss" aria-hidden="true"></span>';
		echo '<div class="ecck-body">';
		echo '<p class="ecck-msg">' . esc_html( $block['message'] ) . '</p>';
		echo '<p class="ecck-actions">';
		echo '<button type="button" class="ecv2-btn ecv2-btn-primary ecck-switch" data-ecst-set="ec_option_marketing_consent" data-ecst-value="' . esc_attr( $block['suggest'] ) . '">' . esc_html( $block['suggest_label'] ) . '</button>';
		echo '<a class="ecst-link" href="#ecst-sec-cookie-consent">' . esc_html__( 'Open Cookie consent', 'wp-easycart' ) . '</a>';
		echo '</p></div></div>';
	}
}

if ( ! function_exists( 'wp_easycart_settings_integrations_render_activity_check' ) ) {
	/**
	 * Store activity: how to check that the store counts ( the storefront check, ?wpec_activity_check=1 ).
	 *
	 * @since 6.0.2
	 * @param array $field Field declaration.
	 * @param array $page  Page declaration.
	 * @return void
	 */
	function wp_easycart_settings_integrations_render_activity_check( $field, $page = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- settings render callable signature.
		$url = ( class_exists( 'wp_easycart_store_activity' ) && method_exists( 'wp_easycart_store_activity', 'check_url' ) ) ? wp_easycart_store_activity::check_url() : home_url( '/?wpec_activity_check=1' );
		echo '<p class="ecst-row-desc" style="margin:0;">' . esc_html__( 'Open your store in a private window with the store activity check, then search or open a product. A small panel shows whether that browser is counted, what it sent and what Reports counted. Store admins signed in to WordPress are never counted.', 'wp-easycart' ) . ' <a class="ecst-link" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open the store activity check', 'wp-easycart' ) . ' ↗</a></p>';
	}
}

if ( ! function_exists( 'wp_easycart_settings_integrations_sanitize_hosts' ) ) {
	/**
	 * Order sources ignore list ( 6.0.2 ): one site per line, stored as bare host names ( no scheme, path or www. ).
	 */
	function wp_easycart_settings_integrations_sanitize_hosts( $value, $field ) {
		$hosts = array();
		foreach ( preg_split( '/[\s,]+/', strtolower( (string) $value ) ) as $host ) {
			$host = preg_replace( '#^[a-z][a-z0-9+.\-]*://#', '', trim( $host ) );
			$host = preg_replace( '/^www\./', '', preg_replace( '#[/?\#:].*$#', '', $host ) );
			if ( preg_match( '/^[a-z0-9.\-]{1,253}$/', $host ) && false !== strpos( $host, '.' ) && ! in_array( $host, $hosts, true ) ) {
				$hosts[] = trim( $host, '.' );
			}
		}
		return implode( "\n", array_slice( $hosts, 0, 50 ) );
	}
}

if ( ! function_exists( 'wp_easycart_settings_integrations_render_consent_status' ) ) {
	/**
	 * Cookie consent: how one choice of "Ask before tracking" works on this site ( an html child row per choice, 'consent',
	 * so the engine shows the one that matches as the select changes ). Says what was found ( wp_easycart_consent::found() ),
	 * what WP EasyCart reads, and offers a one-click switch ( data-ecst-set ) to the choice that matches the banner found.
	 *
	 * @since 6.0.2
	 * @param array $field Field declaration ( 'consent' => the choice ).
	 * @param array $page  Page declaration.
	 * @return void
	 */
	function wp_easycart_settings_integrations_render_consent_status( $field, $page = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- settings render callable signature.
		if ( ! class_exists( 'wp_easycart_consent' ) ) {
			return;
		}
		$choice = isset( $field['consent'] ) ? (string) $field['consent'] : 'off';
		$status = wp_easycart_consent::status( $choice );
		$icons  = array(
			'ok'     => 'yes-alt',
			'notice' => 'info-outline',
			'warn'   => 'warning',
			'error'  => 'dismiss',
			'off'    => 'minus',
		);
		$icon   = isset( $icons[ $status['level'] ] ) ? $icons[ $status['level'] ] : 'info-outline';
		echo '<div class="ecck-note is-' . esc_attr( $status['level'] ) . '">';
		echo '<span class="ecck-ic dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span>';
		echo '<div class="ecck-body">';
		echo '<p class="ecck-msg">' . esc_html( $status['message'] ) . '</p>';
		echo '<dl class="ecck-facts">';
		echo '<dt>' . esc_html__( 'Found on this site', 'wp-easycart' ) . '</dt><dd>' . esc_html( wp_easycart_consent::found_text() ) . '</dd>';
		if ( '' !== $status['reads'] ) {
			echo '<dt>' . esc_html__( 'WP EasyCart reads', 'wp-easycart' ) . '</dt><dd>' . esc_html( $status['reads'] ) . '</dd>';
		}
		echo '</dl>';
		// Bug round 7: nothing on the site can answer this choice ( no banner plugin, no WP Consent API ): offer to stop asking,
		// for stores that need no cookie banner.
		$stop = ( class_exists( 'wp_easycart_store_activity' ) && method_exists( 'wp_easycart_store_activity', 'consent_block' ) ) ? wp_easycart_store_activity::consent_block( $choice ) : array();
		$stop = ( $stop && 'off' === $stop['suggest'] ) ? $stop : array();
		if ( '' !== $status['suggest'] || $status['find_api'] || $stop ) {
			echo '<p class="ecck-actions">';
			if ( '' !== $status['suggest'] ) {
				echo '<button type="button" class="ecv2-btn ecv2-btn-primary ecck-switch" data-ecst-set="ec_option_marketing_consent" data-ecst-value="' . esc_attr( $status['suggest'] ) . '">' . esc_html( $status['suggest_label'] ) . '</button>';
			}
			if ( $stop ) {
				echo '<button type="button" class="ecv2-btn ecck-switch" data-ecst-set="ec_option_marketing_consent" data-ecst-value="off">' . esc_html( $stop['suggest_label'] ) . '</button>';
			}
			if ( $status['find_api'] ) {
				echo '<a class="ecst-link" href="' . esc_url( admin_url( 'plugin-install.php?s=' . rawurlencode( 'WP Consent API' ) . '&tab=search&type=term' ) ) . '">' . esc_html__( 'Find the WP Consent API plugin', 'wp-easycart' ) . '</a>';
			}
			echo '</p>';
		}
		echo '</div></div>';
	}
}

if ( ! function_exists( 'wp_easycart_settings_integrations_render_consent_help' ) ) {
	/**
	 * Cookie consent section body: what consent changes ( tracking, never buying ) and how to check it on the storefront
	 * ( wp_easycart_consent::check_url(): the consent check panel ).
	 *
	 * @since 6.0.2
	 * @param array $page    Page declaration.
	 * @param array $section Section declaration.
	 * @return void
	 */
	function wp_easycart_settings_integrations_render_consent_help( $page, $section ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- the engine's section 'render' signature.
		$check      = class_exists( 'wp_easycart_consent' ) ? wp_easycart_consent::check_url() : home_url( '/?wpec_consent_check=1' );
		$status_url = admin_url( 'admin.php?page=wp-easycart-status&subpage=store-status' );
		?>
		<div class="ecck-help">
			<div class="ecck-col">
				<h4><?php esc_html_e( 'What consent changes', 'wp-easycart' ); ?></h4>
				<p><?php esc_html_e( 'Until the shopper accepts, the Meta Pixel and Google tags don\'t load, order sources aren\'t recorded, Reports doesn\'t count their product views, searches or visits, and WP EasyCart sends no tracking events from your server. Marketing consent covers ads and the Meta Pixel; statistics consent covers Google Analytics and the product views and searches Reports counts.', 'wp-easycart' ); ?></p>
				<p><?php esc_html_e( 'Consent never blocks buying: shoppers who refuse cookies can still check out and create an account. The newsletter box is its own consent to email, separate from cookies, so it works either way.', 'wp-easycart' ); ?></p>
			</div>
			<div class="ecck-col">
				<h4><?php esc_html_e( 'Check it works', 'wp-easycart' ); ?></h4>
				<ol>
					<li><?php esc_html_e( 'Choose how to ask above, then open your store in a private window with the consent check. A small panel shows what WP EasyCart reads.', 'wp-easycart' ); ?> <a class="ecst-link" href="<?php echo esc_url( $check ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open the consent check', 'wp-easycart' ); ?> ↗</a></li>
					<li><?php esc_html_e( 'Refuse cookies in your banner. Marketing and statistics should read refused, and the Meta Pixel and Google Analytics held back.', 'wp-easycart' ); ?></li>
					<li><?php esc_html_e( 'Accept cookies ( or clear the site\'s cookies and accept ). They switch to running.', 'wp-easycart' ); ?></li>
					<li><?php esc_html_e( 'Still no change? Your banner may not be the one selected above, or a caching plugin may serve an old page: clear its cache.', 'wp-easycart' ); ?> <a class="ecst-link" href="<?php echo esc_url( $status_url ); ?>"><?php esc_html_e( 'Store Status', 'wp-easycart' ); ?></a></li>
				</ol>
			</div>
		</div>
		<?php
	}
}

if ( ! function_exists( 'wp_easycart_settings_integrations_enqueue_consent' ) ) {
	/**
	 * Cookie consent section 'enqueue': the status notes' and help panel's styles ( scoped to .ecck-* ).
	 *
	 * @since 6.0.2
	 * @param array $page    Page declaration.
	 * @param array $section Section declaration.
	 * @return void
	 */
	function wp_easycart_settings_integrations_enqueue_consent( $page, $section ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- the engine's section 'enqueue' signature.
		wp_add_inline_style( 'wp_easycart_admin_settings_page_v2_css', wp_easycart_settings_integrations_consent_css() );
	}
}

if ( ! function_exists( 'wp_easycart_settings_integrations_consent_css' ) ) {
	/**
	 * The Cookie consent styles.
	 *
	 * @since 6.0.2
	 * @return string
	 */
	function wp_easycart_settings_integrations_consent_css() {
		return '.ecck-note{display:flex;gap:10px;align-items:flex-start;padding:12px 14px;border:1px solid var(--ecv2-g200,#e5e7eb);border-left-width:3px;border-radius:var(--ecv2-rs,6px);background:#fff;font-size:12.5px;line-height:1.5;color:var(--ecv2-g700,#374151)}
.ecck-note.is-ok{border-left-color:#10b981}.ecck-note.is-ok .ecck-ic{color:#059669}
.ecck-note.is-notice{border-left-color:#3b82f6}.ecck-note.is-notice .ecck-ic{color:#2563eb}
.ecck-note.is-warn{border-left-color:#f59e0b;background:#fffbeb}.ecck-note.is-warn .ecck-ic{color:#b45309}
.ecck-note.is-error{border-left-color:#ef4444;background:#fef2f2}.ecck-note.is-error .ecck-ic{color:#dc2626}
.ecck-note.is-off{border-left-color:var(--ecv2-g300,#d1d5db)}.ecck-note.is-off .ecck-ic{color:var(--ecv2-g500,#6b7280)}
.ecck-ic{flex:0 0 auto;font-size:18px;width:18px;height:18px;margin-top:1px}
.ecck-body{min-width:0;flex:1 1 auto}
.ecck-msg{margin:0 0 6px;font-weight:600;color:var(--ecv2-g900,#111827)}
.ecck-facts{display:grid;grid-template-columns:max-content minmax(0,1fr);gap:2px 12px;margin:0}
.ecck-facts dt{color:var(--ecv2-g500,#6b7280);font-weight:500}
.ecck-facts dd{margin:0;overflow-wrap:anywhere}
.ecck-actions{display:flex;flex-wrap:wrap;align-items:center;gap:8px 14px;margin:10px 0 0}
.ecck-help{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px 24px;padding:4px 0;font-size:12.5px;line-height:1.55;color:var(--ecv2-g700,#374151)}
.ecck-help h4{margin:0 0 6px;font-size:13px;color:var(--ecv2-g900,#111827)}
.ecck-help p{margin:0 0 8px}
.ecck-help ol{margin:0;padding-left:18px}
.ecck-help li{margin:0 0 6px}
@media (max-width:600px){.ecck-facts{grid-template-columns:minmax(0,1fr)}.ecck-facts dd{margin-bottom:4px}}';
	}
}

return array(
	'slug'        => 'analytics',
	'title'       => __( 'Analytics & ads', 'wp-easycart' ),
	'description' => __( 'Cookie consent, Google Analytics, Google Ads, the Meta Pixel, ShareASale, order sources and store activity.', 'wp-easycart' ),
	'group'       => 'marketing',
	'order'       => 30,
	'icon'        => 'chart',
	'docs'        => array( 'settings', 'third-party', 'google-analytics' ),
	'upsell'      => 'default',
	'keywords'    => array( 'analytics', 'ads', 'tracking', 'pixel', 'tags', 'conversion', 'consent', 'cookies', 'gdpr', 'affiliate' ),
	'sections'    => array(

		'cookie-consent' => array(
			'title'    => __( 'Cookie consent', 'wp-easycart' ),
			'hint'     => __( 'Wait for the shopper to agree before ads and analytics tags run', 'wp-easycart' ),
			'keywords' => array( 'consent', 'cookies', 'gdpr', 'wp consent api', 'privacy', 'cookie banner', 'complianz', 'cookieyes', 'cookiebot' ),
			/* 6.0.2: what consent changes and how to check it on the storefront ( wp_easycart_consent::check_url() ). */
			'render'   => 'wp_easycart_settings_integrations_render_consent_help',
			'enqueue'  => 'wp_easycart_settings_integrations_enqueue_consent',
			'fields'   => array(
				'ec_option_marketing_consent' => array(
					'type'     => 'select',
					'label'    => __( 'Ask before tracking', 'wp-easycart' ),
					'desc'     => __( 'Where your cookie banner records the shopper\'s answer. Until the shopper accepts, the Meta Pixel and Google tags don\'t load, order sources aren\'t recorded and no server events are sent. Checkout and newsletter sign-up work either way.', 'wp-easycart' ),
					'default'  => 'off',
					/* 6.0.2: Google Consent Mode v2, Cookiebot, CookieYes and Complianz too ( wp_easycart_consent reads each ), and auto:
					   the banner found on the site ( wp_easycart_consent::source() ). */
					'options'  => class_exists( 'wp_easycart_consent' ) ? wp_easycart_consent::modes() : array(
						'off'                 => __( 'Load tags without asking', 'wp-easycart' ),
						'auto'                => __( 'Follow my cookie banner ( find it automatically )', 'wp-easycart' ),
						'wp_consent_api'      => __( 'WP Consent API ( banners that support it )', 'wp-easycart' ),
						'google_consent_mode' => __( 'Google Consent Mode v2 ( set by my cookie banner )', 'wp-easycart' ),
						'cookiebot'           => __( 'Cookiebot', 'wp-easycart' ),
						'cookieyes'           => __( 'CookieYes', 'wp-easycart' ),
						'complianz'           => __( 'Complianz', 'wp-easycart' ),
					),
					'keywords' => array( 'consent', 'cookies', 'gdpr', 'wp consent api', 'cookie banner', 'consent mode', 'google consent mode', 'cookiebot', 'cookieyes', 'complianz', 'detect' ),
					'legacy'   => array( 'page' => 'integrations', 'section' => 'Cookie consent', 'label' => 'New in 6.0.2' ),
				),
				/* 6.0.2: what the choice means on this site ( wp_easycart_consent::status() ), one note per choice, shown as the select
				   changes; a note can switch the select to the choice that matches the banner found. */
				'ecst_consent_note_auto' => array(
					'type'      => 'html',
					'label'     => __( 'Cookie banner status', 'wp-easycart' ),
					'parent'    => 'ec_option_marketing_consent',
					'show_when' => 'auto',
					'consent'   => 'auto',
					'render'    => 'wp_easycart_settings_integrations_render_consent_status',
				),
				'ecst_consent_note_on'  => array(
					'type'      => 'html',
					'label'     => __( 'Cookie banner status', 'wp-easycart' ),
					'parent'    => 'ec_option_marketing_consent',
					'show_when' => 'wp_consent_api',
					'consent'   => 'wp_consent_api',
					'render'    => 'wp_easycart_settings_integrations_render_consent_status',
				),
				'ecst_consent_note_gcm' => array(
					'type'      => 'html',
					'label'     => __( 'Cookie banner status', 'wp-easycart' ),
					'parent'    => 'ec_option_marketing_consent',
					'show_when' => 'google_consent_mode',
					'consent'   => 'google_consent_mode',
					'render'    => 'wp_easycart_settings_integrations_render_consent_status',
				),
				'ecst_consent_note_cookiebot' => array(
					'type'      => 'html',
					'label'     => __( 'Cookie banner status', 'wp-easycart' ),
					'parent'    => 'ec_option_marketing_consent',
					'show_when' => 'cookiebot',
					'consent'   => 'cookiebot',
					'render'    => 'wp_easycart_settings_integrations_render_consent_status',
				),
				'ecst_consent_note_cookieyes' => array(
					'type'      => 'html',
					'label'     => __( 'Cookie banner status', 'wp-easycart' ),
					'parent'    => 'ec_option_marketing_consent',
					'show_when' => 'cookieyes',
					'consent'   => 'cookieyes',
					'render'    => 'wp_easycart_settings_integrations_render_consent_status',
				),
				'ecst_consent_note_complianz' => array(
					'type'      => 'html',
					'label'     => __( 'Cookie banner status', 'wp-easycart' ),
					'parent'    => 'ec_option_marketing_consent',
					'show_when' => 'complianz',
					'consent'   => 'complianz',
					'render'    => 'wp_easycart_settings_integrations_render_consent_status',
				),
				'ecst_consent_note_off' => array(
					'type'      => 'html',
					'label'     => __( 'Cookie banner status', 'wp-easycart' ),
					'parent'    => 'ec_option_marketing_consent',
					'show_when' => 'off',
					'consent'   => 'off',
					'render'    => 'wp_easycart_settings_integrations_render_consent_status',
				),
			),
		),

		'google-analytics' => array(
			'title'  => __( 'Google Analytics', 'wp-easycart' ),
			'hint'   => __( 'GA4 ecommerce events on the storefront, plus the retired Universal Analytics tag', 'wp-easycart' ),
			'fields' => array(
				'ec_option_google_ga4_property_id' => array(
					'type'        => 'text',
					'label'       => __( 'GA4 measurement ID', 'wp-easycart' ),
					'desc'        => __( 'The G-XXXXXXXXXX ID from your GA4 web data stream. Loads the Google tag on store pages and sends view item, add to cart, checkout and purchase events.', 'wp-easycart' ),
					'default'     => '',
					'placeholder' => 'G-XXXXXXXXXX',
					'pro'         => true,
					'keywords'    => array( 'ga4', 'analytics', 'tracking', 'gtag' ),
					'legacy'      => array( 'page' => 'third-party', 'section' => 'Google Analytics GA4 Setup', 'label' => 'Google GA4 Property ID' ),
				),
				'ec_option_google_ga4_tag_manager' => array(
					'type'     => 'toggle',
					'label'    => __( 'Send events through Google Tag Manager', 'wp-easycart' ),
					'desc'     => __( 'Pushes the ecommerce events to the dataLayer for your Tag Manager container instead of calling gtag() directly. Your container must load GA4 itself.', 'wp-easycart' ),
					'default'  => 0,
					'pro'      => true,
					'keywords' => array( 'gtm', 'tag manager', 'datalayer' ),
					'legacy'   => array( 'page' => 'third-party', 'section' => 'Google Analytics GA4 Setup', 'label' => 'Enable Tag Manager Type' ),
				),
				'ec_option_google_ga4_tag_manager_direct' => array(
					'type'     => 'toggle',
					'label'    => __( 'Also send events from the server', 'wp-easycart' ),
					'desc'     => __( 'Posts view, add to cart, checkout and purchase events from your server to your server-side Google Tag Manager container ( Measurement Protocol ), so they are recorded even when the browser blocks tracking. Needs all three values below, the container URL included.', 'wp-easycart' ),
					'default'  => 0,
					'pro'      => true,
					'keywords' => array( 'server side', 'measurement protocol', 'direct' ),
					'legacy'   => array( 'page' => 'third-party', 'section' => 'Google Analytics GA4 Setup', 'label' => 'Enable Tag Manager Direct Integration' ),
				),
				'ec_option_google_ga4_tag_manager_measurement_id' => array(
					'type'        => 'text',
					'label'       => __( 'Measurement ID for server events', 'wp-easycart' ),
					'desc'        => __( 'From the GA4 data stream the server container sends the events to. Required.', 'wp-easycart' ),
					'default'     => '',
					'placeholder' => 'G-XXXXXXXXXX',
					'pro'         => true,
					'parent'      => 'ec_option_google_ga4_tag_manager_direct',
					'keywords'    => array( 'measurement id', 'server side', 'ga4' ),
					'legacy'      => array( 'page' => 'third-party', 'section' => 'Google Analytics GA4 Setup', 'label' => 'Tags Mesurement ID' ),
				),
				'ec_option_google_ga4_tag_manager_api_secret' => array(
					'type'     => 'password',
					'label'    => __( 'Measurement Protocol API secret', 'wp-easycart' ),
					'desc'     => __( 'Create one under the data stream’s Measurement Protocol API secrets. Only ever sent from your server.', 'wp-easycart' ),
					'default'  => '',
					'pro'      => true,
					'parent'   => 'ec_option_google_ga4_tag_manager_direct',
					'keywords' => array( 'api secret', 'server side', 'ga4' ),
					'legacy'   => array( 'page' => 'third-party', 'section' => 'Google Analytics GA4 Setup', 'label' => 'Tags API Secret' ),
				),
				'ec_option_google_ga4_tag_manager_server_url' => array(
					'type'        => 'url',
					'label'       => __( 'Server container URL', 'wp-easycart' ),
					'desc'        => __( 'Your server-side Tag Manager container ( for example https://gtm.example.com ). Required: server events go only there, and your container passes them on to Google.', 'wp-easycart' ),
					'default'     => '',
					'placeholder' => 'https://gtm.example.com',
					'pro'         => true,
					'parent'      => 'ec_option_google_ga4_tag_manager_direct',
					'keywords'    => array( 'server container', 'tag manager', 'endpoint' ),
					'legacy'      => array( 'page' => 'third-party', 'section' => 'Google Analytics GA4 Setup', 'label' => 'Tags Server Container URL' ),
				),
				'ec_option_googleanalyticsid' => array(
					'type'        => 'text',
					'label'       => __( 'Universal Analytics tracking ID (retired)', 'wp-easycart' ),
					'desc'        => __( 'Legacy UA-XXXXXXX-X property. Google stopped processing Universal Analytics data in 2024; use a GA4 measurement ID instead. Leave empty to stop loading the old analytics.js tag.', 'wp-easycart' ),
					'default'     => '', // ec_wpoptionset ships the 'UA-XXXXXXX-X' placeholder, which every reader treats as empty.
					'placeholder' => 'UA-XXXXXXX-X',
					'sanitize'    => 'wp_easycart_settings_integrations_sanitize_ga_id',
					'keywords'    => array( 'universal analytics', 'ua', 'legacy', 'tracking' ),
					'legacy'      => array( 'page' => 'third-party', 'section' => 'Google Analytics Setup', 'label' => 'Google Analytics ID' ),
				),
			),
		),

		'google-ads' => array(
			'title'  => __( 'Google Ads', 'wp-easycart' ),
			'hint'   => __( 'Conversion tracking and remarketing on the order success page', 'wp-easycart' ),
			'fields' => array(
				'ec_option_google_adwords_tag_id' => array(
					'type'        => 'text',
					'label'       => __( 'Google Ads tag ID', 'wp-easycart' ),
					'desc'        => __( 'AW-XXXXXXXXX from your Google Ads account. Loads the Google tag on store pages alongside GA4 so Ads conversions and remarketing audiences can be measured.', 'wp-easycart' ),
					'default'     => '',
					'placeholder' => 'AW-XXXXXXXXX',
					'pro'         => true,
					'keywords'    => array( 'adwords', 'google ads', 'gtag', 'remarketing' ),
					'legacy'      => array( 'page' => 'third-party', 'section' => 'Google Adwords Setup', 'label' => 'Google Tag ID (AW-XXXXXXXXX)' ),
				),
				'ec_option_google_adwords_conversion_id' => array(
					'type'     => 'text',
					'label'    => __( 'Conversion ID', 'wp-easycart' ),
					'desc'     => __( 'The numeric ID from a Google Ads conversion action. When set, the order success page fires the conversion with the order total.', 'wp-easycart' ),
					'default'  => '',
					'pro'      => true,
					'keywords' => array( 'adwords', 'conversion', 'purchase' ),
					'legacy'   => array( 'page' => 'third-party', 'section' => 'Google Adwords Setup', 'label' => 'Google Conversion ID (Conversion Tracking)' ),
				),
				'ec_option_google_adwords_label' => array(
					'type'     => 'text',
					'label'    => __( 'Conversion label', 'wp-easycart' ),
					'desc'     => __( 'The label string from the same conversion action.', 'wp-easycart' ),
					'default'  => '',
					'pro'      => true,
					'keywords' => array( 'adwords', 'conversion', 'label' ),
					'legacy'   => array( 'page' => 'third-party', 'section' => 'Google Adwords Setup', 'label' => 'Google Conversion Label' ),
				),
				'ec_option_google_adwords_currency' => array(
					'type'        => 'text',
					'label'       => __( 'Conversion currency', 'wp-easycart' ),
					'desc'        => __( 'Three-letter code reported with the conversion value.', 'wp-easycart' ),
					'default'     => 'USD',
					'placeholder' => 'USD',
					'pro'         => true,
					'keywords'    => array( 'adwords', 'currency', 'conversion value' ),
					'legacy'      => array( 'page' => 'third-party', 'section' => 'Google Adwords Setup', 'label' => 'Google Conversion Currency' ),
				),
				'ec_option_google_adwords_remarketing_only' => array(
					'type'     => 'pills',
					'label'    => __( 'Conversion tag purpose', 'wp-easycart' ),
					'desc'     => __( 'Remarketing only records the visit for audience building without counting a conversion.', 'wp-easycart' ),
					'default'  => 'false',
					'options'  => array(
						'false' => __( 'Count conversions', 'wp-easycart' ),
						'true'  => __( 'Remarketing only', 'wp-easycart' ),
					),
					'pro'      => true,
					'keywords' => array( 'adwords', 'remarketing', 'audience' ),
					'legacy'   => array( 'page' => 'third-party', 'section' => 'Google Adwords Setup', 'label' => 'Google Remarketing Only' ),
				),
				'ec_option_google_adwords_language' => array(
					'type'        => 'text',
					'label'       => __( 'Conversion language', 'wp-easycart' ),
					'desc'        => __( 'Parameter of the classic conversion.js snippet. Leave as en unless Google gave you another code.', 'wp-easycart' ),
					'default'     => 'en',
					'placeholder' => 'en',
					'pro'         => true,
					'keywords'    => array( 'adwords', 'language', 'conversion.js' ),
					'legacy'      => array( 'page' => 'third-party', 'section' => 'Google Adwords Setup', 'label' => 'Google Conversion Language' ),
				),
				'ec_option_google_adwords_format' => array(
					'type'        => 'text',
					'label'       => __( 'Conversion format', 'wp-easycart' ),
					'desc'        => __( 'Parameter of the classic conversion.js snippet. 3 shows no notification to the shopper.', 'wp-easycart' ),
					'default'     => '3',
					'placeholder' => '3',
					'pro'         => true,
					'keywords'    => array( 'adwords', 'format', 'conversion.js' ),
					'legacy'      => array( 'page' => 'third-party', 'section' => 'Google Adwords Setup', 'label' => 'Google Conversion Format' ),
				),
				'ec_option_google_adwords_color' => array(
					'type'        => 'text',
					'label'       => __( 'Conversion pixel color', 'wp-easycart' ),
					'desc'        => __( 'Six hex digits without the #, used by the classic notification formats.', 'wp-easycart' ),
					'default'     => 'ffffff',
					'placeholder' => 'ffffff',
					'pro'         => true,
					'sanitize'    => 'wp_easycart_settings_integrations_sanitize_hex',
					'keywords'    => array( 'adwords', 'color', 'color', 'conversion.js' ),
					'legacy'      => array( 'page' => 'third-party', 'section' => 'Google Adwords Setup', 'label' => 'Google Conversion Color' ),
				),
			),
		),

		// 6.0.2: the browser Pixel runs in FREE ( wp_easycart_meta ); the Conversions API rows need WP EasyCart PRO 6.0.2, which
		// attaches its runtime, the recent events table ( section 'render' ) and the Send test event button ( section
		// 'actions' ) through wp_easycart_settings_page_integrations ( 6.0.7: handed this page's section, see the file comment ).
		'meta-pixel' => array(
			'title'  => __( 'Meta Pixel', 'wp-easycart' ),
			'hint'   => __( 'Facebook and Instagram ads tracking, from the browser and from your server', 'wp-easycart' ),
			'fields' => array(
				'ec_option_fb_pixel' => array(
					'type'     => 'text',
					'label'    => __( 'Pixel ID', 'wp-easycart' ),
					'desc'     => __( 'Adds the Meta Pixel to store pages and sends product views, searches, add to cart, checkout, payment, sign-up and purchase events with the product IDs your catalog uses.', 'wp-easycart' ),
					'default'  => '',
					'pro'      => true,
					'keywords' => array( 'facebook', 'instagram', 'pixel', 'meta' ),
					'legacy'   => array( 'page' => 'third-party', 'section' => 'Facebook Pixel Setup', 'label' => 'Facebook Pixel ID' ),
				),
				'ec_option_fb_pixel_sitewide' => array(
					'type'     => 'toggle',
					'label'    => __( 'Load the Pixel on every page', 'wp-easycart' ),
					'desc'     => __( 'Meta also sees visits to your blog and other pages, not only store, cart and account pages, so audiences and page view counts are complete.', 'wp-easycart' ),
					'default'  => 0,
					'pro'      => true,
					'keywords' => array( 'facebook', 'pixel', 'sitewide', 'all pages', 'page view', 'base code' ),
					'legacy'   => array( 'page' => 'integrations', 'section' => 'Meta Pixel', 'label' => 'New in 6.0.2' ),
				),
				'ec_option_fb_advanced_matching' => array(
					'type'     => 'toggle',
					'label'    => __( 'Match events to shoppers', 'wp-easycart' ),
					'desc'     => __( 'Sends a hashed email and customer ID with the Pixel once a shopper is signed in or has entered their email, so Meta can credit more sales to your ads. Server events send the customer details, also hashed.', 'wp-easycart' ),
					'default'  => 1,
					'pro'      => true,
					'keywords' => array( 'facebook', 'advanced matching', 'hashed', 'email', 'match quality' ),
					'legacy'   => array( 'page' => 'integrations', 'section' => 'Meta Pixel', 'label' => 'New in 6.0.2' ),
				),
				'ec_option_fb_capi' => array(
					'type'            => 'toggle',
					'label'           => __( 'Also send events from your server', 'wp-easycart' ),
					'desc'            => __( 'Sends every event through the Conversions API as well, with the same event IDs as the Pixel, so Meta still counts sales when a browser blocks the Pixel and counts each one only once.', 'wp-easycart' ),
					'default'         => 0,
					'pro'             => true,
					'pro_min_version' => '6.0.2',
					'keywords'        => array( 'facebook', 'conversions api', 'capi', 'server side', 'server events' ),
					'legacy'          => array( 'page' => 'integrations', 'section' => 'Meta Pixel', 'label' => 'New in 6.0.2' ),
				),
				'ec_option_fb_capi_token' => array(
					'type'            => 'password',
					'label'           => __( 'Conversions API access token', 'wp-easycart' ),
					'desc'            => __( 'Generate it in Meta Events Manager › your Pixel › Settings › Conversions API. Only ever sent from your server.', 'wp-easycart' ),
					'default'         => '',
					'pro'             => true,
					'pro_min_version' => '6.0.2',
					'parent'          => 'ec_option_fb_capi',
					'keywords'        => array( 'facebook', 'conversions api', 'capi', 'access token', 'token' ),
					'legacy'          => array( 'page' => 'integrations', 'section' => 'Meta Pixel', 'label' => 'New in 6.0.2' ),
				),
				'ec_option_fb_test_event_code' => array(
					'type'            => 'text',
					'label'           => __( 'Test event code', 'wp-easycart' ),
					'desc'            => __( 'From Meta Events Manager › Test events. Server events show there while a code is set; clear it once you have checked them.', 'wp-easycart' ),
					'default'         => '',
					'placeholder'     => 'TEST12345',
					'pro'             => true,
					'pro_min_version' => '6.0.2',
					'parent'          => 'ec_option_fb_capi',
					'keywords'        => array( 'facebook', 'test events', 'test event code', 'debug' ),
					'legacy'          => array( 'page' => 'integrations', 'section' => 'Meta Pixel', 'label' => 'New in 6.0.2' ),
				),
				'ec_option_fb_ldu' => array(
					'type'     => 'toggle',
					'label'    => __( 'Limited Data Use', 'wp-easycart' ),
					'desc'     => __( 'Asks Meta to process events from US states with consumer privacy laws under Limited Data Use. Turn on if your privacy policy promises it.', 'wp-easycart' ),
					'default'  => 0,
					'pro'      => true,
					'keywords' => array( 'facebook', 'ldu', 'limited data use', 'ccpa', 'privacy' ),
					'legacy'   => array( 'page' => 'integrations', 'section' => 'Meta Pixel', 'label' => 'New in 6.0.2' ),
				),
			),
		),

		'shareasale' => array(
			'title'  => __( 'ShareASale', 'wp-easycart' ),
			'hint'   => __( 'Affiliate sale tracking on the order success page', 'wp-easycart' ),
			'fields' => array(
				'ec_option_enable_shareasale' => array(
					'type'     => 'toggle',
					'label'    => __( 'Report sales to ShareASale', 'wp-easycart' ),
					'desc'     => __( 'Loads the ShareASale tracking pixel on store pages and records each paid order against the referring affiliate.', 'wp-easycart' ),
					'default'  => 0,
					'pro'      => true,
					'keywords' => array( 'affiliate', 'shareasale', 'referral' ),
					'legacy'   => array( 'page' => 'third-party', 'section' => 'ShareASale Setup', 'label' => 'Enable ShareASale' ),
				),
				'ec_option_shareasale_merchant_id' => array(
					'type'     => 'text',
					'label'    => __( 'Merchant ID', 'wp-easycart' ),
					'desc'     => __( 'Your numeric ShareASale merchant ID. Nothing is tracked until it is set.', 'wp-easycart' ),
					'default'  => '',
					'pro'      => true,
					'parent'   => 'ec_option_enable_shareasale',
					'keywords' => array( 'merchant id', 'shareasale', 'affiliate' ),
					'legacy'   => array( 'page' => 'third-party', 'section' => 'ShareASale Setup', 'label' => 'ShareASale Merchant ID' ),
				),
				'ec_option_shareasale_send_details' => array(
					'type'     => 'toggle',
					'label'    => __( 'Include line items in the sale report', 'wp-easycart' ),
					'desc'     => __( 'Sends each item’s SKU, price and quantity with the order total so per-product commissions can be set up.', 'wp-easycart' ),
					'default'  => 0,
					'pro'      => true,
					'parent'   => 'ec_option_enable_shareasale',
					'keywords' => array( 'sku', 'line items', 'commission' ),
					'legacy'   => array( 'page' => 'third-party', 'section' => 'ShareASale Setup', 'label' => 'Send Cart Details to ShareASale' ),
				),
				'ec_option_shareasale_currency_conversion' => array(
					'type'     => 'toggle',
					'label'    => __( 'Convert amounts to the checkout currency', 'wp-easycart' ),
					'desc'     => __( 'Reports totals and line items in the currency the shopper checked out with instead of your base currency. Only for stores using currency conversion.', 'wp-easycart' ),
					'default'  => 0,
					'pro'      => true,
					'parent'   => 'ec_option_enable_shareasale',
					'keywords' => array( 'currency', 'conversion', 'shareasale' ),
					'legacy'   => array( 'page' => 'third-party', 'section' => 'ShareASale Setup', 'label' => 'Use Currency Conversion' ),
				),
			),
		),

		/* 6.0.2: where each order came from, recorded in the browser on every storefront page. */
		'order-sources' => array(
			'title'  => __( 'Order sources', 'wp-easycart' ),
			'hint'   => __( 'Where each order came from: a search, an ad, a newsletter, or an AI assistant such as ChatGPT', 'wp-easycart' ),
			'icon'   => 'target',
			'fields' => array(
				'ec_option_order_sources'         => array(
					'type'     => 'toggle',
					'label'    => __( 'Record where orders come from', 'wp-easycart' ),
					'desc'     => __( 'Notes the referring site and campaign tags when a shopper arrives, and saves them on the order. The orders list shows each order\'s source.', 'wp-easycart' ),
					'default'  => 1,
					'keywords' => array( 'order source', 'attribution', 'utm', 'referrer', 'chatgpt', 'ai', 'campaign', 'tracking' ),
					'legacy'   => array( 'page' => 'integrations', 'section' => 'Order sources', 'label' => 'New in 6.0.2' ),
				),
				'ec_option_order_sources_consent' => array(
					'type'      => 'select',
					'label'     => __( 'With a cookie banner, wait for', 'wp-easycart' ),
					'desc'      => __( 'When Cookie consent above follows your cookie banner, or a consent plugin that supports the WP Consent API is active, nothing is recorded until the shopper gives this consent. In the EU and the UK this record usually needs consent.', 'wp-easycart' ),
					'options'   => array(
						'marketing'  => __( 'Marketing consent', 'wp-easycart' ),
						'statistics' => __( 'Statistics consent', 'wp-easycart' ),
					),
					'default'   => 'marketing',
					'parent'    => 'ec_option_order_sources',
					'show_when' => '1',
					'keywords'  => array( 'consent', 'cookie banner', 'gdpr', 'wp consent api' ),
					'legacy'    => array( 'page' => 'integrations', 'section' => 'Order sources', 'label' => 'New in 6.0.2' ),
				),
				'ec_option_order_sources_ignore'  => array(
					'type'        => 'textarea',
					'label'       => __( 'Ignore visits from these sites', 'wp-easycart' ),
					'desc'        => __( 'One site per line. A shopper coming back from one of these is never counted as a new source. Your own site and payment pages ( PayPal, Stripe, Square, Klarna, Afterpay, Affirm, Amazon Pay and card checks ) are already ignored.', 'wp-easycart' ),
					'default'     => '',
					'placeholder' => 'pay.mybank.example',
					'parent'      => 'ec_option_order_sources',
					'show_when'   => '1',
					'sanitize'    => 'wp_easycart_settings_integrations_sanitize_hosts',
					'keywords'    => array( 'ignore', 'referral exclusion', 'payment' ),
					'legacy'      => array( 'page' => 'integrations', 'section' => 'Order sources', 'label' => 'New in 6.0.2' ),
				),
			),
		),

		/* 6.0.2: the daily counts Reports reads ( wp_easycart_store_activity ). */
		'store-activity' => array(
			'title'   => __( 'Store activity', 'wp-easycart' ),
			'hint'    => __( 'Daily counts of product views, add to cart, visits, checkout steps and searches for Reports', 'wp-easycart' ),
			'icon'    => 'chart',
			// Bug round 7: a note while Cookie consent is set to a choice nothing on this site can answer ( views, searches and
			// visits are then never counted ), and how to check the store counts ( ?wpec_activity_check=1 ).
			'fields'  => array_merge(
				array(
					'ec_option_store_activity' => array(
						'type'     => 'toggle',
						'label'    => __( 'Count store activity for Reports', 'wp-easycart' ),
						'desc'     => __( 'Keeps only daily totals: nothing about who viewed or searched is stored. While Cookie consent is on, product views and searches count only after the shopper allows statistics in your cookie banner, and visits only where order sources are recorded; add to cart and checkout steps always count.', 'wp-easycart' ),
						'default'  => 1,
						'keywords' => array( 'reports', 'analytics', 'views', 'conversion', 'funnel', 'search terms', 'privacy', 'statistics' ),
						'legacy'   => array( 'page' => 'integrations', 'section' => 'Store activity', 'label' => 'New in 6.0.2' ),
					),
				),
				wp_easycart_settings_integrations_activity_consent_rows(),
				array(
					'ec_option_store_activity_days' => array(
						'type'      => 'select',
						'label'     => __( 'Keep daily counts for', 'wp-easycart' ),
						'desc'      => __( 'Older days are deleted each night. Orders, payments and refunds are never deleted.', 'wp-easycart' ),
						'options'   => array(
							'90'   => __( '90 days', 'wp-easycart' ),
							'365'  => __( '1 year', 'wp-easycart' ),
							'730'  => __( '2 years', 'wp-easycart' ),
							'1825' => __( '5 years', 'wp-easycart' ),
						),
						'default'   => '730',
						'parent'    => 'ec_option_store_activity',
						'show_when' => '1',
						'keywords'  => array( 'retention', 'data', 'privacy' ),
						'legacy'    => array( 'page' => 'integrations', 'section' => 'Store activity', 'label' => 'New in 6.0.2' ),
					),
					'ecst_store_activity_check'     => array(
						'type'      => 'html',
						'label'     => __( 'Check it counts', 'wp-easycart' ),
						'parent'    => 'ec_option_store_activity',
						'show_when' => '1',
						'keywords'  => array( 'test', 'check', 'not counting', 'searches', 'views' ),
						'render'    => 'wp_easycart_settings_integrations_render_activity_check',
					),
				)
			),
			'actions' => array(
				'clear-activity' => array(
					'id'             => 'clear-activity',
					'label'          => __( 'Clear store activity', 'wp-easycart' ),
					'desc'           => __( 'Deletes every daily count. Reports start counting again from today.', 'wp-easycart' ),
					'button'         => __( 'Clear', 'wp-easycart' ),
					'confirm'        => __( 'Clear all store activity?', 'wp-easycart' ),
					'confirm_title'  => __( 'Product views, add to cart, visits, checkout steps and searches are deleted. Orders are not touched.', 'wp-easycart' ),
					'confirm_button' => __( 'Clear activity', 'wp-easycart' ),
					'danger'         => true,
					'callback'       => 'wp_easycart_settings_integrations_clear_activity',
				),
			),
		),
	),
);
