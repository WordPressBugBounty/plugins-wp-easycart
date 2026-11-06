<?php
/**
 * Settings › AI assistants ( V2 declaration ).
 *
 * 6.0.7 ( D11 of the remaining settings plan, as recommended: https://claude.ai/artifact/TZiracjvGp8mNgXcPKTQxe ): the store owner's own AI
 * assistant ( Claude, ChatGPT, Gemini, Cursor ) sets up and runs the store through WP EasyCart's abilities and the store's MCP server. The section
 * moved from Settings › Integrations with its keys and its id ( ai-assistants ), so saved settings and the admin search keep working;
 * Integrations sends its old link here. Free.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'slug'        => 'ai-assistants',
	'title'       => __( 'AI assistants', 'wp-easycart' ),
	'description' => __( 'Let your own AI assistant, such as Claude, ChatGPT or Gemini, set up and run your store, with every change previewed and listed with Undo.', 'wp-easycart' ),
	'group'       => 'advanced',
	'order'       => 1,
	'icon'        => 'zap',
	'docs'        => array( 'settings', 'ai-assistants', 'ai-assistants' ),
	'keywords'    => array( 'ai', 'claude', 'chatgpt', 'openai', 'gemini', 'google', 'cursor', 'mcp', 'assistant', 'agent', 'connector' ),
	'sections'    => array(

		/*
		6.0.7: the store owner's own AI assistant sets up and runs the store through WP EasyCart's abilities ( wp_easycart_abilities,
			wp_easycart_admin_ai_assistants ). Free. */
		'ai-assistants' => array(
			'title'  => __( 'AI assistants', 'wp-easycart' ),
			'hint'   => __( 'Let your own AI assistant, such as Claude, ChatGPT or Gemini, set up and run your store', 'wp-easycart' ),
			'icon'   => 'zap',
			'fields' => array(
				'ecst_ai_status'                 => array(
					'type'     => 'html',
					'label'    => __( 'What your site has', 'wp-easycart' ),
					'keywords' => array( 'ai', 'claude', 'chatgpt', 'gemini', 'cursor', 'mcp', 'assistant', 'abilities', 'agent' ),
					'render'   => array( 'wp_easycart_admin_ai_assistants', 'render_status' ),
				),
				'ec_option_ai_assistants_read'   => array(
					'type'     => 'toggle',
					'label'    => __( 'Let AI assistants read the store', 'wp-easycart' ),
					'desc'     => __( 'An assistant signed in as a store user can see where setup stands, settings, orders, sales and help articles. It sees only what that user may see in WP EasyCart.', 'wp-easycart' ),
					'default'  => 1,
					'keywords' => array( 'ai', 'claude', 'mcp', 'assistant', 'read' ),
					'legacy'   => array(
						'page'    => 'integrations',
						'section' => 'AI assistants',
						'label'   => 'New in 6.0.7',
					),
				),
				'ec_option_ai_assistants_change' => array(
					'type'      => 'toggle',
					'label'     => __( 'Let AI assistants make changes', 'wp-easycart' ),
					'desc'      => __( 'Set up tax and shipping and change settings; make products as drafts and change them ( options, variations, modifiers, stock, categories and photos copied from the web ); change offers on the Pro plan; draft policy pages; add tracking. Each change is previewed first and listed in Recent changes with Undo. Payments, refunds and deletes always stay with you.', 'wp-easycart' ),
					'default'   => 0,
					'parent'    => 'ec_option_ai_assistants_read',
					'show_when' => '1',
					'keywords'  => array( 'ai', 'claude', 'mcp', 'assistant', 'changes', 'write' ),
					'legacy'    => array(
						'page'    => 'integrations',
						'section' => 'AI assistants',
						'label'   => 'New in 6.0.7',
					),
				),
				'ec_option_ai_assistants_oauth'  => array(
					'type'      => 'toggle',
					'label'     => __( 'Let AI apps such as Claude, ChatGPT and Gemini sign in', 'wp-easycart' ),
					'desc'      => __( 'Apps sign in to your store’s MCP server through your WordPress sign-in and an Allow page, then act as you. Disconnect them below at any time.', 'wp-easycart' ),
					'default'   => 1,
					'parent'    => 'ec_option_ai_assistants_read',
					'show_when' => '1',
					'keywords'  => array( 'claude.ai', 'chatgpt', 'gemini', 'oauth', 'connector', 'sign in', 'phone' ),
					'legacy'    => array(
						'page'    => 'integrations',
						'section' => 'AI assistants',
						'label'   => 'New in 6.0.7',
					),
				),
				'ecst_ai_apps'                   => array(
					'type'      => 'html',
					'label'     => __( 'Connect Claude, ChatGPT or Gemini', 'wp-easycart' ),
					'parent'    => 'ec_option_ai_assistants_read',
					'show_when' => '1',
					'keywords'  => array( 'claude.ai', 'chatgpt', 'gemini', 'connector', 'custom app', 'plugin', 'connected apps', 'disconnect' ),
					'render'    => array( 'wp_easycart_admin_ai_assistants', 'render_apps' ),
				),
				'ecst_ai_plugin'                 => array(
					'type'      => 'html',
					'label'     => __( 'Install WP EasyCart for Claude', 'wp-easycart' ),
					'parent'    => 'ec_option_ai_assistants_read',
					'show_when' => '1',
					'keywords'  => array( 'claude code', 'plugin', 'marketplace', 'skills', 'install', 'wp easycart for claude' ),
					'render'    => array( 'wp_easycart_admin_ai_assistants', 'render_plugin' ),
				),
				'ecst_ai_connect'                => array(
					'type'      => 'html',
					'label'     => __( 'Connect Claude Code', 'wp-easycart' ),
					'parent'    => 'ec_option_ai_assistants_read',
					'show_when' => '1',
					'keywords'  => array( 'claude code', 'claude desktop', 'application password', 'connect' ),
					'render'    => array( 'wp_easycart_admin_ai_assistants', 'render_connect' ),
				),
				/* 6.0.7: for apps that ask for a client ID and secret rather than register themselves ( Gemini Enterprise ). */
				'ecst_ai_clients'                => array(
					'type'      => 'html',
					'label'     => __( 'Apps that need a client ID and secret', 'wp-easycart' ),
					'parent'    => 'ec_option_ai_assistants_read',
					'show_when' => '1',
					'keywords'  => array( 'gemini enterprise', 'client id', 'client secret', 'oauth', 'connector' ),
					'render'    => array( 'wp_easycart_admin_ai_assistants', 'render_clients' ),
				),
				'ecst_ai_activity'               => array(
					'type'      => 'html',
					'label'     => __( 'Assistant activity', 'wp-easycart' ),
					'parent'    => 'ec_option_ai_assistants_read',
					'show_when' => '1',
					'keywords'  => array( 'log', 'activity', 'audit' ),
					'render'    => array( 'wp_easycart_admin_ai_assistants', 'render_activity' ),
				),
			),
		),
	),
);
