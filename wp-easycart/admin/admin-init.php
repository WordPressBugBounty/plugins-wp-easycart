<?php
do_action( 'wpeasycart_admin_load_init' );
/* 6.0.1: EasyCart admin assets carry their file time in the version, so an update is picked up without a forced reload. */
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_asset_version.php' );
// Load Helper Classes
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_frame_theme.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_upsell.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_verification.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_edition.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_pro_gate.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_compat_lock.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_settings_icons.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_settings_registry.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_settings_page_v2.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_settings_home.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_settings_history.php' ); /* 6.0.7: settings history with Undo */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_setup.php' ); /* 6.0.7: Store setup ( the overview and the setup pages ) */
// The Language settings page saves phrases through its own AJAX handlers ( ecv2_language_* ), so it must also load on admin-ajax requests.
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_language_v2.php' );
// 6.0.1: Settings › Documents saves and previews profiles through its own AJAX handlers ( ecv2_documents_* ), so it must also load on admin-ajax requests.
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_documents.php' );
// 6.0.2: Settings › Checkout fields without WP EasyCart PRO ( the locked example ).
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_checkout_fields.php' );
// The Payment settings page loads gateway forms and switches gateways through its own AJAX handlers ( ecv2_payment_* ), so it must also load on admin-ajax requests.
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_payment_v2.php' );
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_deferred_checks.php' ); /* 6.0.5: checks that run after the page shows */
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_js_text.php' ); /* 6.0.5: words for the admin scripts ( T() / TN() ) */
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_dashboard_widget.php' ); /* 6.0.5: the store on the WordPress Dashboard */
// The Shipping settings page edits zones through its own AJAX handlers ( ecv2_shipping_zone_* ), so it must also load on admin-ajax requests.
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_shipping_settings_v2.php' );
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_shipping_places.php' ); /* 6.0.7: Rates' places, zone rule and who pays what */
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_shipping_carriers.php' ); /* 6.0.7: Carriers & labels ( a view of Shipping settings ) */
// The Taxes settings page edits its rate tables, VAT country rates and the Canada grid through its own AJAX handlers ( ecv2_tax_* ), so it must also load on admin-ajax requests.
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_tax_v2.php' );
// The Shipping rates settings page edits ec_shippingrate rows through its own AJAX handlers ( ecv2_shipping_rate_* ), so it must also load on admin-ajax requests.
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_shipping_rates_v2.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_email_health.php' );
// 6.0.2: Settings › Checkout protection draws its status and activity and answers its own AJAX ( ecv2_protection_* ); its attack banner shows on every EasyCart screen.
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_checkout_protection.php' );
// 6.0.2: Settings › Search & AI ( status, crawler check ) and the product editor's Search & AI card ( save, preview ).
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_search_ai.php' );
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_product_safety.php' ); /* 6.0.6: EU product safety details ( manufacturer and product editors ) */
// 6.0.3: Settings › Accounts › reCAPTCHA key test ( AJAX ecv2_recaptcha_* ).
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_recaptcha.php' );
// 6.0.2: the store page is also the front page ( notice, Store Status row, the Create Store page action on admin-post ).
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_store_front_page.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_abandoned_cart_status.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_actions.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_category.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_order_statuses.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_details.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_downloads.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_logging.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_initial_setup.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_setup_wizard.php' );

include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_inventory.php' );
	
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_manufacturers.php' );

include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_pricepoint.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_perpage.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_country.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_states.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_giftcards.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_cart_links.php' );

// Menus and reviews register their own AJAX handlers ( ecv2_menu_*, ecv2_review_* ), so they must also load on admin-ajax requests.
$wp_easycart_is_ajax = defined( 'DOING_AJAX' ) && DOING_AJAX;
if( $wp_easycart_is_ajax || ( isset( $_GET['page'] ) && isset( $_GET['subpage'] ) && $_GET['page'] == 'wp-easycart-products' && ( $_GET['subpage'] == 'menus' || $_GET['subpage'] == 'submenus' || $_GET['subpage'] == 'subsubmenus' ) ) )
	include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_menus.php' );

include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_miscellaneous.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_option.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_undo.php' ); /* 6.0.1: shared 15-minute undo for list deletions */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_orders.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_packages.php' ); /* 6.0.2: Settings › Shipping › Boxes and the order screen's Packages */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_shipping_receipts.php' ); /* 6.0.6: shipping receipts on the order screen */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_order_screen.php' ); /* 6.0.2: the order screen's helpers and actions */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_order_board.php' ); /* 6.0.8: Orders › Order board ( the menu link, its styles, the locked preview ) */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_staff_locations.php' ); /* 6.0.8: Works at on profiles, the Kitchen staff role, the location gate */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_policy_drafts.php' ); /* 6.0.7: terms, privacy and returns drafted from the store's answers ( D22 ) */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_withdrawals.php' ); /* 6.0.4: the EU withdrawal button's settings, order notice, orders list tile and product switch */
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_direct_affirm.php' ); /* 6.0.6: direct Affirm retired: the notice for a store that had it on */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_cart_fit.php' ); /* 6.0.5: Settings › Design's Fit the cart to your theme's content area: the measurement and the recommendation */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_page_access.php' ); /* 6.0.5: Limit Access: the editor box, Users › Limit Access, the Access column */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_features.php' ); /* 6.0.8: features a store turns on ( bookings ), the Settings home's More features */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_bookings.php' ); /* 6.0.8: EasyCart › Bookings ( WP EasyCart PRO draws it ), the order screen's Booking card */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_search.php' ); /* 6.0.5: one admin search: pages, settings, help, orders, products, customers */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_payments.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_preloader.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_products.php' );
require_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_ai.php' ); /* 6.0.7: Write with AI ( WordPress's AI Client ) for the builder and the product editor */
require_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_ai_assistants.php' ); /* 6.0.7: Settings › AI assistants ( the abilities and the store's MCP server ) */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_product_builder.php' ); /* 6.0.7: Products › Add product, the product builder */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_option_builder.php' ); /* 6.0.7: the option builder window ( pick, make, change option sets from a product or the list ) */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_price_history.php' ); /* 6.0.5: the product editor's lowest price of the last 30 days */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_tax_setup.php' ); /* 6.0.5: recommended tax settings by store country */

if( $wp_easycart_is_ajax || ( isset( $_GET['page'] ) && isset( $_GET['subpage'] ) && $_GET['page'] == 'wp-easycart-products' && $_GET['subpage'] == 'reviews' ) )
	include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_reviews.php' );

include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_subscriptions.php' );

if( isset( $_GET['page'] ) && isset( $_GET['subpage'] ) && $_GET['page'] == 'wp-easycart-products' && $_GET['subpage'] == 'subscriptionplans' )
	include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_subscription_plans.php' );

include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_table.php' );
// include_once: the V2 catalog table classes load this base themselves ( they extend it and are included from constructors above ).
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_table_v2.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_inventory_table.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_product_table.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_product_import.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_order_table.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_user_table.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_details_user.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_details_user_v2.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_users.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_user_role.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_subscribers.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_cart_importer.php' ); 
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_import.php' ); /* 6.0.3: Products › Import */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_online_docs.php' ); 
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_abandon_cart.php' ); 
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_store_status.php' ); 
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_store_links.php' ); /* 6.0.8: Diagnostics › Store links */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_product_photos.php' ); /* 6.0.8: Diagnostics › Product photos */
wp_easycart_admin_product_photos::init();
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_product_photo_check.php' ); /* 6.0.8: photo checks where products are edited, the products list's Photos panel */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_product_media.php' ); /* 6.0.9: the product editor's Media section, one gallery for every plan */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_product_pricing.php' ); /* 6.0.9: the product editor's Price card and how shoppers see the price */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_product_shipping.php' ); /* 6.0.9: the product editor's Shipping section */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_product_badge.php' ); /* 6.0.9: the product editor's Design section ( the badge and the Classic card look ) */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_registration.php' ); 
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_trial_ended.php' ); /* 6.0.8: the ended Pro trial's window */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_coupons.php' ); 
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_promotions.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_offers.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_extensions.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_tabs_offer.php' ); /* 6.0.9: the WP EasyCart Tabs window ( Settings › Products, the product editor ) */
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_shortcodes.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_fee.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_schedule.php' );
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_location.php' );

include( EC_PLUGIN_DIRECTORY . '/admin/gutenberg/class-wp-easycart-gutenberg.php' );

if( get_option( 'ec_option_allow_tracking' ) && get_option( 'ec_option_allow_tracking' ) == '1' ){
	include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_tracking.php' );
}

// Load Main Files Last
include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin.php' );
//include( EC_PLUGIN_DIRECTORY . '/inc/admin/admin_ajax_functions.php' );
do_action( 'wpeasycart_admin_load_complete' );
?>