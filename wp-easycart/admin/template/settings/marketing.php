<?php
/**
 * Settings › Marketing ( V2 declaration ).
 *
 * 6.0.7 ( D1 and D2 of the remaining settings plan https://claude.ai/artifact/TZiracjvGp8mNgXcPKTQxe ): the first page of the Marketing
 * group, every way the store finds shoppers and brings them back, one card per job. The page itself is the Marketing setup area
 * ( admin/inc/setup/wp_easycart_admin_setup_marketing.php ), drawn at this page's address. It declares no settings of its own ( D3 ):
 * the switches its cards draw stay declared where they are used ( Accounts, Checkout, Products, Search & AI, Integrations, Email
 * marketing ), so search, Recent changes and Undo find them there. This declaration gives the page its place in the Settings menu,
 * its search words, and a plain list of the marketing pages for &view=all.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'slug'        => 'marketing',
	'title'       => __( 'Marketing', 'wp-easycart' ),
	'description' => __( 'Every way your store finds shoppers and brings them back: your list, cart reminders, reviews, discounts, search and the tags that measure them.', 'wp-easycart' ),
	'group'       => 'marketing',
	'order'       => 5,
	'plan'        => '',
	'icon'        => 'megaphone',
	'docs'        => array(),
	'legacy'      => array(),
	'sections'    => array(
		'overview' => array(
			'title'    => __( 'Marketing', 'wp-easycart' ),
			'icon'     => 'megaphone',
			'hint'     => __( 'The marketing pages and lists', 'wp-easycart' ),
			'fields'   => array(),
			'keywords' => array( 'marketing', 'grow', 'grow your list', 'newsletter', 'cart reminders', 'abandoned cart', 'review requests', 'reviews', 'offers', 'coupons', 'gift cards', 'cart links', 'analytics', 'tracking', 'ads', 'search', 'affiliates', 'channels', 'facebook', 'instagram' ),
			'render'   => array( 'wp_easycart_admin_setup_marketing', 'render_fallback' ),
		),
	),
);
