<?php
/**
 * Settings › Shipping rates ( V2 declaration ).
 *
 * Replaces the classic "shipping-rates" subpage ( shipping-rates.php with the
 * static-rates, price-based, weight-based, quantity-based and percentage-rates
 * partials, plus the PRO live-rates partial hooked to
 * 'wpeasycart_admin_shipping_rates' ). The method chooser that headed the classic
 * page is declared on Shipping settings ( ec_option_shipping_method ); this page
 * shows which method is on, offers a compact switcher that saves that same field
 * through ecv2_settings_save ( page 'shipping-settings' ), and edits the rate tables.
 *
 * Nothing here is a wp_option: every table is rows of ec_shippingrate, listed as
 * rows and edited in a side drawer ( 6.0.2 ) through the ecv2_shipping_rate_* handlers in
 * admin/inc/wp_easycart_admin_shipping_rates_v2.php, which also holds the render
 * callables. The PRO live-rate list is declared locked here and rendered by
 * wp-easycart-pro/admin/template/settings/shipping-rates.php through the page filter.
 *
 * @since 6.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_shipping_rates_v2' ) && defined( 'EC_PLUGIN_DIRECTORY' ) && file_exists( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_shipping_rates_v2.php' ) ) {
	require_once EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_shipping_rates_v2.php';
}
if ( ! class_exists( 'wp_easycart_admin_shipping_places' ) && defined( 'EC_PLUGIN_DIRECTORY' ) && file_exists( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_shipping_places.php' ) ) {
	require_once EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_shipping_places.php'; /* 6.0.7: places, the zone rule, who pays what */
}

$ecv2_shipping_rates_sections = array(
	'active' => array(
		'title'  => __( 'Active method', 'wp-easycart' ),
		'hint'   => __( 'How shipping is charged; only this method’s table is used at checkout', 'wp-easycart' ),
		'icon'   => 'truck',
		'fields' => array(),
		'render' => array( 'wp_easycart_admin_shipping_rates_v2', 'render_active' ),
	),
);

/* 6.0.7 ( D5 ): whether a place with prices of its own also gets the prices for everywhere else. */
$ecv2_shipping_rates_sections['zone-rule'] = array(
	'title'  => __( 'Which prices a shopper in one of your shipping zones sees', 'wp-easycart' ),
	'hint'   => __( 'Only that zone’s prices, or those and your prices for Everywhere else', 'wp-easycart' ),
	'icon'   => 'map',
	'fields' => array(
		'ec_option_shipping_zone_rule' => array(
			'type'     => 'pills',
			'label'    => __( 'A shopper in one of your shipping zones sees', 'wp-easycart' ),
			'desc'     => __( 'Only that zone’s prices is how most stores work: a shopper in Canada pays your Canada rate, not your rates for everywhere else as well. Stores set up before 6.0.7 show both together until they choose.', 'wp-easycart' ),
			'default'  => 'both',
			'options'  => array(
				'only' => __( 'Only that zone’s prices', 'wp-easycart' ),
				'both' => __( 'That zone’s prices and Everywhere else’s', 'wp-easycart' ),
			),
			'on_save'  => array( 'wp_easycart_admin_shipping_places', 'rule_saved' ),
			'keywords' => array( 'zone', 'zones', 'zone rule', 'destination', 'everywhere else', 'own prices', 'place', 'prices of its own', 'when an address is in a place with prices of its own' ),
			'legacy'   => array( 'page' => 'shipping-rates', 'section' => '( new in 6.0.7 )', 'label' => 'A place with prices of its own uses', 'note' => 'before 6.0.7 every store added zone 0 rows to a zone’s rows' ),
		),
		'ecv2_shipping_rates_rule_example' => array(
			'type'   => 'html',
			'render' => array( 'wp_easycart_admin_shipping_places', 'render_rule_example' ),
		),
	),
);

if ( class_exists( 'wp_easycart_admin_shipping_rates_v2' ) ) {
	foreach ( wp_easycart_admin_shipping_rates_v2::types() as $ecv2_shipping_rates_type => $ecv2_shipping_rates_def ) {
		$ecv2_shipping_rates_sections[ $ecv2_shipping_rates_type ] = array(
			'title'  => $ecv2_shipping_rates_def['title'],
			'hint'   => $ecv2_shipping_rates_def['hint'],
			'icon'   => $ecv2_shipping_rates_def['icon'],
			'fields' => array(),
			'render' => array( 'wp_easycart_admin_shipping_rates_v2', 'render_section' ),
		);
	}
}

$ecv2_shipping_rates_sections['live'] = array(
	'title'  => __( 'Live carrier rates', 'wp-easycart' ),
	'hint'   => __( 'The carrier services offered when the method is live rates, in the order shoppers see them', 'wp-easycart' ),
	'icon'   => 'zap',
	'pro'    => true,
	'fields' => array(
		'ecv2_shipping_rates_live_note' => array(
			'type'   => 'html',
			'render' => array( 'wp_easycart_admin_shipping_rates_v2', 'render_live_note' ),
		),
	),
	'render' => null, // PRO attaches the live-rate list here via the page filter.
);

/* 6.0.7 ( D6 ): the places, edited where their prices are, and who pays what for every place you ship. */
$ecv2_shipping_rates_sections['places']   = array(
	'title'   => __( 'Shipping zones with prices of their own', 'wp-easycart' ),
	'hint'    => __( 'Countries, states and provinces grouped so a rate can charge them its own price', 'wp-easycart' ),
	'icon'    => 'globe',
	'fields'  => array(),
	'render'  => array( 'wp_easycart_admin_shipping_places', 'render_places' ),
	'enqueue' => array( 'wp_easycart_admin_shipping_places', 'enqueue_places' ),
);
$ecv2_shipping_rates_sections['coverage'] = array(
	'title'  => __( 'Who pays what', 'wp-easycart' ),
	'hint'   => __( 'Each shipping zone, and the choices checkout offers there', 'wp-easycart' ),
	'icon'   => 'check',
	'fields' => array(),
	'render' => array( 'wp_easycart_admin_shipping_places', 'render_coverage' ),
);

return array(
	'slug'        => 'shipping-rates',
	'title'       => __( 'Rates', 'wp-easycart' ),
	'description' => __( 'What each shipping choice costs in each of your shipping zones. Addresses outside your zones pay your rates for everywhere else.', 'wp-easycart' ),
	'group'       => 'shipping',
	'order'       => 20,
	'icon'        => 'list',
	'docs'        => array( 'settings', 'shipping-rates', 'shipping-method' ),
	'legacy'      => array( 'shipping-rates' ),
	'upsell'      => 'default',
	'enqueue'     => array( 'wp_easycart_admin_shipping_rates_v2', 'enqueue' ),
	'sections'    => $ecv2_shipping_rates_sections,
);
