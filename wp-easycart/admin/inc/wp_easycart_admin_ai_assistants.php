<?php
/**
 * WP EasyCart Admin — Settings › AI assistants ( 6.0.7; plan https://claude.ai/artifact/19GdUHzi7wXAir4tnSvPbm ).
 *
 * What a store owner needs to let their own AI assistant set up and run the store through WP EasyCart's abilities
 * ( wp_easycart_abilities ): what the site has ( WordPress 6.9's Abilities API, the MCP Adapter plugin with a one-click install
 * from wordpress.org, HTTPS and application passwords, whether the host passes the Authorization header on ), the two switches
 * ( read the store, make changes: D3 ), a Connect Claude Code button that makes an application password for the signed-in user
 * and shows the commands to paste once, and the assistant activity log.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_ai_assistants' ) ) :

	/**
	 * Settings › AI assistants.
	 */
	class wp_easycart_admin_ai_assistants {

		/** The Authorization header check's answer ( 12 hours ). */
		const CHECK = 'wpec_ai_auth_check';

		/** A new password, shown once ( per user, 10 minutes ). */
		const SHOWN = 'wpec_ai_connect_';

		/** The application password's name. */
		const APP_NAME = 'Claude ( WP EasyCart )';

		/** WP EasyCart for Claude: its marketplace ( as `claude plugin marketplace add` takes it ), the plugin, its page. */
		const CLAUDE_MARKETPLACE = 'wpeasycart/wp-easycart-claude';
		const CLAUDE_PLUGIN      = 'wp-easycart@wp-easycart';
		const CLAUDE_PLUGIN_URL  = 'https://github.com/wpeasycart/wp-easycart-claude';

		/**
		 * Hook the screen in.
		 */
		public static function init() {
			add_filter( 'wp_easycart_admin_deferred_checks', array( __CLASS__, 'deferred_checks' ) );
			add_action( 'admin_post_wp_easycart_ai_connect', array( __CLASS__, 'connect' ) );
			add_action( 'admin_post_wp_easycart_ai_make_client', array( __CLASS__, 'make_client' ) );
			add_action( 'admin_post_wp_easycart_ai_delete_client', array( __CLASS__, 'delete_client' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		}

		/** The sign-in switch's name, as the declaration gives it ( said again where it must be switched on ). */
		public static function oauth_label() {
			return __( 'Let AI apps such as Claude, ChatGPT and Gemini sign in', 'wp-easycart' );
		}

		/**
		 * 6.0.7: the assistants the page shows how to connect, each with the sign-ins it counts ( wp_easycart_oauth::assistant_of() )
		 * and its maker's guide. Filter wp_easycart_admin_ai_assistants.
		 *
		 * @return array key => label, keys, help.
		 */
		public static function assistants() {
			return (array) apply_filters(
				'wp_easycart_admin_ai_assistants',
				array(
					'claude'  => array(
						'label' => 'Claude',
						'keys'  => array( 'claude', 'claude_code' ),
						'help'  => 'https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp',
					),
					'chatgpt' => array(
						'label' => 'ChatGPT',
						'keys'  => array( 'chatgpt' ),
						'help'  => 'https://help.openai.com/en/articles/12584461-connecting-custom-mcp-servers-in-chatgpt',
					),
					'gemini'  => array(
						'label' => 'Gemini',
						'keys'  => array( 'gemini', 'gemini_cli', 'gemini_enterprise' ),
						'help'  => 'https://support.google.com/gemini/answer/17209137',
					),
				)
			);
		}

		/** The script and styles, on Settings › AI assistants. */
		public static function enqueue() {
			if ( ! isset( $_GET['page'], $_GET['subpage'] ) || 'wp-easycart-settings' !== $_GET['page'] || 'ai-assistants' !== $_GET['subpage'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is.
				return;
			}
			wp_enqueue_style( 'wp_easycart_ai_assistants_css', plugins_url( 'wp-easycart/admin/css/ai-assistants-v2.css', EC_PLUGIN_DIRECTORY ), array(), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_ai_assistants_js', plugins_url( 'wp-easycart/admin/js/ai-assistants-v2.js', EC_PLUGIN_DIRECTORY ), array(), EC_CURRENT_VERSION, true );
			wp_localize_script(
				'wp_easycart_ai_assistants_js',
				'wpecAiAssistants',
				array(
					'copied' => __( 'Copied', 'wp-easycart' ),
					'copy'   => __( 'Copy', 'wp-easycart' ),
					'remove' => __( 'Remove it? Its sign-ins end too.', 'wp-easycart' ),
					'yes'    => __( 'Remove', 'wp-easycart' ),
					'no'     => __( 'Keep it', 'wp-easycart' ),
				)
			);
		}

		/**
		 * 6.0.7 ( D11 ): the Settings home's line under its title: whether assistants are on, and how many apps are connected.
		 *
		 * @return string Escaped HTML, or '' where WordPress has no abilities ( before 6.9 ).
		 */
		public static function home_line() {
			if ( ! class_exists( 'wp_easycart_abilities' ) ) {
				return '';
			}
			$apps = class_exists( 'wp_easycart_oauth' ) ? count( wp_easycart_oauth::connected() ) : 0;
			if ( ! wp_easycart_abilities::reads_on() ) {
				$text = __( 'AI assistants are off', 'wp-easycart' );
			} elseif ( wp_easycart_abilities::changes_on() ) {
				$text = __( 'AI assistants can read and change your store', 'wp-easycart' );
			} else {
				$text = __( 'AI assistants can read your store', 'wp-easycart' );
			}
			if ( $apps > 0 ) {
				/* translators: %s: number of apps */
				$text .= ' · ' . sprintf( _n( '%s app connected', '%s apps connected', $apps, 'wp-easycart' ), number_format_i18n( $apps ) );
			}
			$on = wp_easycart_abilities::reads_on();
			return '<a class="ecst-ai-line' . ( $on ? ' is-on' : '' ) . '" href="' . esc_url( wp_easycart_abilities::settings_url() ) . '">' . esc_html( $text ) . '</a>';
		}

		/* ---- What the site has ---- */

		/** The MCP Adapter plugin: active | installed | missing. */
		public static function adapter_state() {
			if ( class_exists( 'WP\MCP\Core\McpAdapter' ) ) {
				return 'active';
			}
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$plugins = get_plugins();
			return isset( $plugins['mcp-adapter/mcp-adapter.php'] ) ? 'installed' : 'missing';
		}

		/** WordPress's one-click install or activate link for the adapter, or '' when this user can't. */
		public static function adapter_url( $state ) {
			if ( 'installed' === $state && current_user_can( 'activate_plugins' ) ) {
				return wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( 'mcp-adapter/mcp-adapter.php' ) ), 'activate-plugin_mcp-adapter/mcp-adapter.php' );
			}
			if ( 'missing' === $state && current_user_can( 'install_plugins' ) && ! ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) ) {
				return wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=mcp-adapter' ), 'install-plugin_mcp-adapter' );
			}
			return '';
		}

		/**
		 * The checks: key => array( ok ( true | false | null ), text, link, link_text ).
		 *
		 * @return array
		 */
		public static function checks() {
			global $wp_version;
			$out              = array();
			$abilities        = class_exists( 'wp_easycart_abilities' ) && wp_easycart_abilities::ready();
			$out['wp']        = array(
				'ok'   => $abilities,
				/* translators: %s: WordPress version */
				'text' => $abilities ? __( 'WordPress has the Abilities API.', 'wp-easycart' ) : sprintf( __( 'AI assistants need WordPress 6.9 or newer; this site runs %s.', 'wp-easycart' ), $wp_version ),
			);
			$state            = self::adapter_state();
			$url              = self::adapter_url( $state );
			$texts            = array(
				'active'    => __( 'The MCP Adapter plugin is active, so assistants can connect.', 'wp-easycart' ),
				'installed' => __( 'The MCP Adapter plugin is installed but switched off.', 'wp-easycart' ),
				'missing'   => __( 'Assistants connect through WordPress’s MCP Adapter plugin, which isn’t installed.', 'wp-easycart' ),
			);
			$out['adapter']   = array(
				'ok'        => 'active' === $state,
				'text'      => $texts[ $state ],
				'link'      => $url,
				'link_text' => 'installed' === $state ? __( 'Activate it', 'wp-easycart' ) : __( 'Install it from wordpress.org', 'wp-easycart' ),
			);
			$https            = is_ssl() || 0 === strpos( home_url(), 'https://' );
			$local            = function_exists( 'wp_get_environment_type' ) && 'local' === wp_get_environment_type();
			$out['https']     = array(
				'ok'   => $https || $local,
				'text' => $https ? __( 'The site uses HTTPS.', 'wp-easycart' ) : ( $local ? __( 'A local site: application passwords work without HTTPS here, and assistants on this computer ( Claude Code, Gemini CLI ) can connect.', 'wp-easycart' ) : __( 'Application passwords need HTTPS, and Claude, ChatGPT and Gemini connect only over HTTPS.', 'wp-easycart' ) ),
			);
			$app              = function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available() && wp_is_application_passwords_available_for_user( wp_get_current_user() );
			$out['passwords'] = array(
				'ok'   => $app,
				'text' => $app ? __( 'Application passwords are on.', 'wp-easycart' ) : __( 'Application passwords are switched off on this site ( a security plugin can do this, Wordfence among them ). Assistants sign in with one.', 'wp-easycart' ),
			);
			return $out;
		}

		/* ---- The section's rows ---- */

		/** Requirements, the address and the header check. */
		public static function render_status( $field = array(), $page = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- settings render callable signature.
			self::row_head( $field );
			echo '<ul class="ecai-checks">';
			foreach ( self::checks() as $key => $check ) {
				echo '<li class="' . ( $check['ok'] ? 'is-ok' : 'is-warn' ) . '" data-check="' . esc_attr( $key ) . '">' . esc_html( $check['text'] );
				if ( ! $check['ok'] && ! empty( $check['link'] ) ) {
					echo ' <a class="ecst-link" href="' . esc_url( $check['link'] ) . '">' . esc_html( $check['link_text'] ) . '</a>';
				}
				echo '</li>';
			}
			echo '</ul>';
			if ( class_exists( 'wp_easycart_admin_deferred_checks' ) ) {
				wp_easycart_admin_deferred_checks::maybe( 'ai_auth_header', __( 'Checking that the host passes sign-in headers on…', 'wp-easycart' ), 'ecai-deferred' );
			}
			if ( class_exists( 'wp_easycart_abilities' ) && wp_easycart_abilities::ready() ) {
				echo '<p class="ecai-label">' . esc_html__( 'Your store’s MCP server', 'wp-easycart' ) . '</p>';
				self::copy_box( 'ecai_url', wp_easycart_abilities::server_url() );
				echo '<p class="ecst-row-desc ecai-tools">' . esc_html(
					sprintf(
						/* translators: %d: number of tools */
						_n( 'It offers assistants %d tool. After you update WP EasyCart, an assistant may keep the tools it had before: start a new chat, or remove the connector and add it again, so it sees the new ones.', 'It offers assistants %d tools. After you update WP EasyCart, an assistant may keep the tools it had before: start a new chat, or remove the connector and add it again, so it sees the new ones.', wp_easycart_abilities::tool_count(), 'wp-easycart' ),
						wp_easycart_abilities::tool_count()
					)
				) . '</p>';
			}
		}

		/** Connect Claude Code: make a password and show the commands once. */
		public static function render_connect( $field = array(), $page = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- settings render callable signature.
			self::row_head( $field );
			if ( ! class_exists( 'wp_easycart_abilities' ) || ! wp_easycart_abilities::ready() ) {
				echo '<p class="ecst-row-desc">' . esc_html__( 'Available on WordPress 6.9 and newer.', 'wp-easycart' ) . '</p>';
				return;
			}
			$user  = wp_get_current_user();
			$shown = get_transient( self::SHOWN . get_current_user_id() );
			if ( is_array( $shown ) && ! empty( $shown['password'] ) ) {
				delete_transient( self::SHOWN . get_current_user_id() );
				$basic = base64_encode( $user->user_login . ':' . str_replace( ' ', '', $shown['password'] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth.
				echo '<div class="ecai-made">';
				echo '<p><strong>' . esc_html__( 'Copy these now: the password is shown only once.', 'wp-easycart' ) . '</strong></p>';
				echo '<p class="ecai-label">' . esc_html__( '1. In a terminal, keep the password in an environment variable ( add it to your shell profile to keep it )', 'wp-easycart' ) . '</p>';
				self::copy_box( 'ecai_env', 'export WP_EASYCART_AUTH=' . $basic );
				echo '<p class="ecai-label">' . esc_html__( 'On Windows, in PowerShell ( then open a new terminal )', 'wp-easycart' ) . '</p>';
				self::copy_box( 'ecai_env_win', 'setx WP_EASYCART_AUTH ' . $basic );
				echo '<p class="ecai-label">' . esc_html__( '2. Add your store to Claude Code', 'wp-easycart' ) . '</p>';
				self::copy_box( 'ecai_cmd', 'claude mcp add --transport http wp-easycart ' . wp_easycart_abilities::server_url() . " --header 'Authorization: Basic \${WP_EASYCART_AUTH}'" );
				echo '<p class="ecai-label">' . esc_html__( 'Claude Desktop: add this to claude_desktop_config.json ( Settings › Developer › Edit Config )', 'wp-easycart' ) . '</p>';
				self::copy_box(
					'ecai_desktop',
					wp_json_encode(
						array(
							'mcpServers' => array(
								'wp-easycart' => array(
									'command' => 'npx',
									'args'    => array( '-y', '@automattic/mcp-wordpress-remote@latest' ),
									'env'     => array(
										'WP_API_URL'      => wp_easycart_abilities::server_url(),
										'WP_API_USERNAME' => $user->user_login,
										'WP_API_PASSWORD' => $shown['password'],
									),
								),
							),
						),
						JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
					),
					true
				);
				echo '<p class="ecst-row-desc">' . esc_html__( 'Then ask Claude: “Use WP EasyCart to show me my store overview.”', 'wp-easycart' ) . '</p>';
				echo '</div>';
			}
			/* translators: %s: the WordPress user's name */
			echo '<p class="ecst-row-desc">' . esc_html( sprintf( __( 'Without the plugin, or where apps can’t sign in: makes an application password for you ( %s ), so Claude Code or Claude Desktop signs in as you and can do what you can do in WP EasyCart. For an assistant with less access, sign in as a user with a store manager role and make it there. Remove it any time under Users › Profile › Application Passwords.', 'wp-easycart' ), $user->display_name ) ) . '</p>';
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=wp_easycart_ai_connect' ), 'wp-easycart-ai-connect' );
			echo '<p><a class="ecst-btn ecst-btn-primary button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Connect Claude Code', 'wp-easycart' ) . '</a> ';
			echo '<a class="ecst-link" href="' . esc_url( admin_url( 'profile.php#application-passwords-section' ) ) . '">' . esc_html__( 'Your application passwords', 'wp-easycart' ) . '</a></p>';
		}

		/**
		 * Connect Claude, ChatGPT or Gemini ( OAuth ), and the apps signed in. 6.0.7: a tab for each assistant ( assistants() ) with its
		 * own steps, plans and what it asks before a change; an assistant already signed in says so first and folds its steps away.
		 */
		public static function render_apps( $field = array(), $page = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- settings render callable signature.
			self::row_head( $field );
			if ( ! class_exists( 'wp_easycart_oauth' ) ) {
				echo '<p class="ecst-row-desc">' . esc_html__( 'Available on WordPress 6.9 and newer.', 'wp-easycart' ) . '</p>';
				return;
			}
			if ( isset( $_GET['ec_ai_disconnected'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a message after a redirect.
				echo '<p class="ecai-done" role="status">' . esc_html__( 'Disconnected. That app has to sign in again to use the store.', 'wp-easycart' ) . '</p>';
			}
			$all     = current_user_can( 'manage_options' );
			$apps    = wp_easycart_oauth::connected( $all ? null : get_current_user_id() );
			$blocker = wp_easycart_oauth::blocker();
			$reasons = array(
				/* translators: %s: the switch's name */
				'off'        => sprintf( __( 'Switch "%s" on first.', 'wp-easycart' ), self::oauth_label() ),
				'adapter'    => __( 'The MCP Adapter plugin needs to be active first ( above ).', 'wp-easycart' ),
				'permalinks' => __( 'Apps sign in through the site’s REST addresses, which need pretty permalinks: choose any setting but Plain in Settings › Permalinks.', 'wp-easycart' ),
				'https'      => __( 'Claude, ChatGPT and Gemini sign in to HTTPS sites only. This site isn’t on HTTPS.', 'wp-easycart' ),
			);
			if ( '' !== $blocker ) {
				echo '<p class="ecai-warn">' . esc_html( $reasons[ $blocker ] );
				if ( 'permalinks' === $blocker ) {
					echo ' <a class="ecst-link" href="' . esc_url( admin_url( 'options-permalink.php' ) ) . '">' . esc_html__( 'Permalinks', 'wp-easycart' ) . '</a>';
				}
				echo '</p>';
			} else {
				echo '<p class="ecai-label">' . esc_html__( 'Your store’s MCP server: each assistant asks for this address', 'wp-easycart' ) . '</p>';
				self::copy_box( 'ecai_oauth_url', wp_easycart_abilities::server_url() );
				self::print_assistant_tabs( $apps );
			}
			if ( ! $apps ) {
				echo '<p class="ecst-row-desc">' . esc_html__( 'No app is signed in.', 'wp-easycart' ) . '</p>';
				return;
			}
			echo '<p class="ecai-label">' . esc_html__( 'Apps signed in', 'wp-easycart' ) . '</p>';
			echo '<div class="ecai-log-wrap"><table class="ecai-log ecai-apps"><thead><tr><th>' . esc_html__( 'App', 'wp-easycart' ) . '</th><th>' . esc_html__( 'Signed in as', 'wp-easycart' ) . '</th><th>' . esc_html__( 'Last used', 'wp-easycart' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Actions', 'wp-easycart' ) . '</span></th></tr></thead><tbody>';
			foreach ( $apps as $id => $app ) {
				$user  = get_userdata( $app['user'] );
				$url   = wp_nonce_url( admin_url( 'admin-post.php?action=wp_easycart_oauth_disconnect&grant=' . rawurlencode( $id ) ), 'wp-easycart-oauth-disconnect-' . $id );
				$label = self::app_name( $app );
				echo '<tr data-assistant="' . esc_attr( $app['assistant'] ) . '"><td><span class="ecai-app-name">' . esc_html( $label ) . '</span>';
				if ( '' !== $app['via'] ) {
					echo '<span class="ecai-app-via">' . esc_html( $app['via'] ) . '</span>';
				}
				/* translators: %s: app name */
				echo '</td><td>' . esc_html( $user ? $user->display_name : __( 'Unknown', 'wp-easycart' ) ) . '</td><td>' . esc_html( self::when( $app['used'] ) ) . '</td><td><a class="ecst-link" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( sprintf( __( 'Disconnect %s', 'wp-easycart' ), $label ) ) . '">' . esc_html__( 'Disconnect', 'wp-easycart' ) . '</a></td></tr>';
			}
			echo '</tbody></table></div>';
		}

		/**
		 * A sign-in's name: the assistant's, then the app's own name when it says more ( "Gemini · Gemini Connector" ).
		 *
		 * @param array $app wp_easycart_oauth::connected() row.
		 * @return string
		 */
		private static function app_name( $app ) {
			$known = wp_easycart_oauth::assistant_label( isset( $app['assistant'] ) ? $app['assistant'] : '' );
			if ( '' === $known ) {
				return $app['name'];
			}
			return ( '' === $app['name'] || 0 === strcasecmp( $known, $app['name'] ) ) ? $known : $known . ' · ' . $app['name'];
		}

		/** A time in the store's day and clock. */
		private static function when( $time ) {
			return function_exists( 'wp_easycart_admin_date' ) ? wp_easycart_admin_date( (int) $time + (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ), 'day_time' ) : gmdate( 'Y-m-d H:i', (int) $time );
		}

		/**
		 * The assistants' tabs.
		 *
		 * @param array $apps wp_easycart_oauth::connected().
		 */
		private static function print_assistant_tabs( $apps ) {
			$list = self::assistants();
			if ( ! $list ) {
				return;
			}
			$signed = array();
			foreach ( $list as $key => $assistant ) {
				$signed[ $key ] = array();
				foreach ( $apps as $app ) {
					if ( in_array( $app['assistant'], (array) $assistant['keys'], true ) ) {
						$signed[ $key ][] = $app;
					}
				}
			}
			$first = key( $list );
			echo '<div class="ecai-tabs" data-ecai-tabs>';
			echo '<div class="ecai-tablist" role="tablist" aria-label="' . esc_attr__( 'Assistants', 'wp-easycart' ) . '">';
			foreach ( $list as $key => $assistant ) {
				$on = $key === $first;
				echo '<button type="button" class="ecai-tab" role="tab" id="ecai_tab_' . esc_attr( $key ) . '" aria-controls="ecai_panel_' . esc_attr( $key ) . '" aria-selected="' . ( $on ? 'true' : 'false' ) . '" tabindex="' . ( $on ? '0' : '-1' ) . '">' . esc_html( $assistant['label'] );
				if ( $signed[ $key ] ) {
					echo ' <span class="ecai-tab-on">' . esc_html__( 'Connected', 'wp-easycart' ) . '</span>';
				}
				echo '</button>';
			}
			echo '</div>';
			foreach ( $list as $key => $assistant ) {
				echo '<div class="ecai-panel" role="tabpanel" id="ecai_panel_' . esc_attr( $key ) . '" aria-labelledby="ecai_tab_' . esc_attr( $key ) . '" tabindex="0" data-assistant="' . esc_attr( $key ) . '">';
				if ( $signed[ $key ] ) {
					$app  = $signed[ $key ][0];
					$user = get_userdata( $app['user'] );
					echo '<p class="ecai-on" role="status">' . esc_html(
						sprintf(
							/* translators: 1: the app, 2: the WordPress user, 3: when it was last used */
							__( '%1$s is connected, signed in as %2$s, last used %3$s. You can disconnect it below.', 'wp-easycart' ),
							self::app_name( $app ),
							$user ? $user->display_name : __( 'Unknown', 'wp-easycart' ),
							self::when( $app['used'] )
						)
					) . '</p>';
					/* translators: %s: the assistant */
					echo '<details class="ecai-again"><summary>' . esc_html( sprintf( __( 'How to connect %s again, or on another account', 'wp-easycart' ), $assistant['label'] ) ) . '</summary>';
				}
				self::print_assistant_steps( $key );
				if ( ! empty( $assistant['help'] ) ) {
					/* translators: %s: the assistant */
					echo '<p class="ecst-row-desc"><a class="ecst-link" href="' . esc_url( $assistant['help'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( sprintf( __( '%s’s own guide', 'wp-easycart' ), $assistant['label'] ) ) . '<span class="screen-reader-text"> ' . esc_html__( '( opens in a new tab )', 'wp-easycart' ) . '</span></a> ' . esc_html__( '( menus and plans change from time to time )', 'wp-easycart' ) . '</p>';
				}
				if ( $signed[ $key ] ) {
					echo '</details>';
				}
				echo '</div>';
			}
			echo '</div>';
		}

		/**
		 * One assistant's steps and notes ( action wp_easycart_admin_ai_assistant_steps for an assistant added through the filter ).
		 *
		 * @param string $key Assistant.
		 */
		private static function print_assistant_steps( $key ) {
			$sign = __( 'It opens your site: sign in to WordPress as yourself ( or a store manager ) and press Allow.', 'wp-easycart' );
			if ( 'claude' === $key ) {
				echo '<ol class="ecai-steps">';
				echo '<li>' . esc_html__( 'In claude.ai or the Claude desktop app, open Customize › Connectors, press + Add and choose Add custom connector.', 'wp-easycart' ) . '</li>';
				echo '<li>' . esc_html__( 'Name it WP EasyCart, paste your store’s MCP server address and add it.', 'wp-easycart' ) . '</li>';
				echo '<li>' . esc_html__( 'Press Connect.', 'wp-easycart' ) . ' ' . esc_html( $sign ) . '</li>';
				echo '<li>' . esc_html__( 'In a chat, switch it on under + › Connectors, then ask: “Use WP EasyCart to show me my store overview.”', 'wp-easycart' ) . '</li>';
				echo '</ol>';
				echo '<p class="ecst-row-desc">' . esc_html__( 'Every Claude plan can add it; the Free plan allows one custom connector. On Team and Enterprise, an owner adds it under Organization settings › Connectors, then each member presses Connect. It works in claude.ai, the Claude apps on your phone and computer, and scheduled tasks.', 'wp-easycart' ) . '</p>';
				echo '<p class="ecst-row-desc">' . esc_html__( 'Claude asks you before each change that runs the store, such as adding tracking. If signing in fails, remove the connector and add it again with Register automatically chosen in its sign-in settings.', 'wp-easycart' ) . '</p>';
				echo '<p class="ecst-row-desc">' . esc_html__( 'After you update WP EasyCart, Claude keeps the tools it had until you start a new chat. If new tools still don’t show, remove the connector and add it again. For Claude Code, use the plugin or Connect Claude Code below.', 'wp-easycart' ) . '</p>';
			} elseif ( 'chatgpt' === $key ) {
				echo '<ol class="ecai-steps">';
				echo '<li>' . esc_html__( 'On chatgpt.com ( in a browser: it can’t be added from the phone apps ), open Plugins, press + and choose Add custom MCP server.', 'wp-easycart' ) . '</li>';
				echo '<li>' . esc_html__( 'Name it WP EasyCart, paste your store’s MCP server address under Connection and choose OAuth for authentication.', 'wp-easycart' ) . '</li>';
				echo '<li>' . esc_html__( 'Tick I understand and want to continue, press Create as a plugin, then install it.', 'wp-easycart' ) . ' ' . esc_html( $sign ) . '</li>';
				echo '<li>' . esc_html__( 'In a chat, type @, choose WP EasyCart and ask: “Show me my store overview.”', 'wp-easycart' ) . '</li>';
				echo '</ol>';
				echo '<p class="ecst-row-desc">' . esc_html__( 'ChatGPT Business and Enterprise / Edu can use every tool; on Business, only admins and owners can add it. ChatGPT Pro can use only the tools that read the store, not the ones that change it. Other plans may not offer custom MCP servers yet.', 'wp-easycart' ) . '</p>';
				echo '<p class="ecst-row-desc">' . esc_html__( 'ChatGPT asks you before each change, unless you choose Always allow. After you update WP EasyCart, open the plugin in ChatGPT and press Refresh so it sees the new tools.', 'wp-easycart' ) . '</p>';
			} elseif ( 'gemini' === $key ) {
				echo '<ol class="ecai-steps">';
				echo '<li>' . esc_html__( 'On gemini.google.com ( in a browser ), open Settings › Connected Apps and choose Add a custom app.', 'wp-easycart' ) . '</li>';
				echo '<li>' . esc_html__( 'Paste your store’s MCP server address and press Next.', 'wp-easycart' ) . ' ' . esc_html( $sign ) . ' ' . esc_html__( 'Then press Connect.', 'wp-easycart' ) . '</li>';
				echo '<li>' . esc_html__( 'In a chat, type @, choose WP EasyCart and ask: “Show me my store overview.” It works in the Gemini phone app too once added.', 'wp-easycart' ) . '</li>';
				echo '</ol>';
				echo '<p class="ecst-row-desc">' . esc_html__( 'Custom apps are for personal Google accounts of adults in the US, in English, for now. Gemini asks you before each change.', 'wp-easycart' ) . '</p>';
				echo '<p class="ecai-label">' . esc_html__( 'Gemini CLI: add the store, then start Gemini CLI and run /mcp auth wp-easycart to sign in', 'wp-easycart' ) . '</p>';
				self::copy_box( 'ecai_gemini_cli', 'gemini mcp add --transport http wp-easycart ' . wp_easycart_abilities::server_url() );
				echo '<p class="ecst-row-desc">' . esc_html__( 'Gemini Enterprise ( work and school accounts ): it asks for a client ID and secret. Make them under Apps that need a client ID and secret, below.', 'wp-easycart' ) . '</p>';
			} else {
				/**
				 * Steps for an assistant added through wp_easycart_admin_ai_assistants.
				 *
				 * @since 6.0.7
				 * @param string $key The assistant.
				 */
				do_action( 'wp_easycart_admin_ai_assistant_steps', $key );
			}
		}

		/**
		 * 6.0.7: apps that need a client ID and secret ( Gemini Enterprise, and any app that asks for them rather than registering
		 * itself ): make one for its redirect address, see the secret once, remove it.
		 */
		public static function render_clients( $field = array(), $page = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- settings render callable signature.
			self::row_head( $field );
			if ( ! class_exists( 'wp_easycart_oauth' ) ) {
				echo '<p class="ecst-row-desc">' . esc_html__( 'Available on WordPress 6.9 and newer.', 'wp-easycart' ) . '</p>';
				return;
			}
			echo '<p class="ecst-row-desc">' . esc_html__( 'Claude, ChatGPT and the Gemini app need nothing here: they register themselves. Some apps, such as Gemini Enterprise, ask you to type a client ID and secret instead.', 'wp-easycart' ) . '</p>';
			if ( ! current_user_can( 'manage_options' ) ) {
				echo '<p class="ecst-row-desc">' . esc_html__( 'A site administrator makes them.', 'wp-easycart' ) . '</p>';
				return;
			}
			$blocker = wp_easycart_oauth::blocker();
			if ( '' !== $blocker ) {
				/* translators: %s: the switch's name */
				echo '<p class="ecai-warn">' . esc_html( 'off' === $blocker ? sprintf( __( 'Switch "%s" on first.', 'wp-easycart' ), self::oauth_label() ) : __( 'Apps can’t sign in yet: see Connect Claude, ChatGPT or Gemini, above.', 'wp-easycart' ) ) . '</p>';
				return;
			}
			$notice = isset( $_GET['wpec_ai_client'] ) ? sanitize_key( wp_unslash( $_GET['wpec_ai_client'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a message after a redirect.
			if ( 'bad' === $notice ) {
				echo '<p class="ecai-warn" role="alert">' . esc_html__( 'Paste the redirect address the app gives you: it starts with https://.', 'wp-easycart' ) . '</p>';
			} elseif ( 'removed' === $notice ) {
				echo '<p class="ecai-done" role="status">' . esc_html__( 'Removed. That app can’t sign in with its client ID any more.', 'wp-easycart' ) . '</p>';
			}
			$shown = get_transient( wp_easycart_oauth::SECRET_SHOWN . get_current_user_id() );
			if ( is_array( $shown ) && ! empty( $shown['client_secret'] ) ) {
				delete_transient( wp_easycart_oauth::SECRET_SHOWN . get_current_user_id() );
				echo '<div class="ecai-made" role="status">';
				/* translators: %s: the app's name */
				echo '<p><strong>' . esc_html( sprintf( __( 'Copy these into %s now: the secret is shown only once.', 'wp-easycart' ), $shown['name'] ) ) . '</strong></p>';
				foreach ( self::client_fields( $shown['client_id'], $shown['client_secret'] ) as $id => $row ) {
					echo '<p class="ecai-label">' . esc_html( $row[0] ) . '</p>';
					self::copy_box( $id, $row[1] );
				}
				echo '</div>';
			}
			$clients = wp_easycart_oauth::manual_clients();
			if ( $clients ) {
				echo '<div class="ecai-log-wrap"><table class="ecai-log ecai-clients"><thead><tr><th>' . esc_html__( 'App', 'wp-easycart' ) . '</th><th>' . esc_html__( 'Client ID', 'wp-easycart' ) . '</th><th>' . esc_html__( 'Last signed in', 'wp-easycart' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Actions', 'wp-easycart' ) . '</span></th></tr></thead><tbody>';
				foreach ( $clients as $id => $client ) {
					$url = wp_nonce_url( admin_url( 'admin-post.php?action=wp_easycart_ai_delete_client&client=' . rawurlencode( $id ) ), 'wp-easycart-ai-delete-client-' . $id );
					/* translators: %s: the app's name */
					echo '<tr><td>' . esc_html( $client['name'] ) . '<span class="ecai-app-via">' . esc_html( (string) wp_parse_url( $client['redirect_uris'][0], PHP_URL_HOST ) ) . '</span></td><td><code>' . esc_html( $id ) . '</code></td><td>' . esc_html( $client['used'] ? self::when( $client['used'] ) : __( 'Not yet', 'wp-easycart' ) ) . '</td><td><a class="ecst-link ecai-remove" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( sprintf( __( 'Remove %s', 'wp-easycart' ), $client['name'] ) ) . '">' . esc_html__( 'Remove', 'wp-easycart' ) . '</a></td></tr>';
				}
				echo '</tbody></table></div>';
			}
			$known = array(
				'gemini_enterprise' => 'Gemini Enterprise',
			);
			echo '<form class="ecai-client-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="wp_easycart_ai_make_client">';
			wp_nonce_field( 'wp-easycart-ai-make-client', 'ecai_client_nonce' );
			echo '<p class="ecai-label"><label for="ecai_client_for">' . esc_html__( 'The app', 'wp-easycart' ) . '</label></p>';
			echo '<select id="ecai_client_for" name="ecai_client_for" data-ecai-client-for>';
			foreach ( $known as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '" data-redirect="' . esc_attr( wp_easycart_oauth::KNOWN_REDIRECTS[ $key ] ) . '">' . esc_html( $label ) . '</option>';
			}
			echo '<option value="other" data-redirect="">' . esc_html__( 'Another app', 'wp-easycart' ) . '</option>';
			echo '</select>';
			echo '<p class="ecai-label"><label for="ecai_client_name">' . esc_html__( 'Name it ( shown on the Allow page and in the list above )', 'wp-easycart' ) . '</label></p>';
			echo '<input type="text" class="regular-text" id="ecai_client_name" name="ecai_client_name" value="Gemini Enterprise" maxlength="100">';
			echo '<p class="ecai-label"><label for="ecai_client_redirect">' . esc_html__( 'Its redirect address ( the app shows it where you add the server )', 'wp-easycart' ) . '</label></p>';
			echo '<input type="url" class="regular-text ecai-mono" id="ecai_client_redirect" name="ecai_client_redirect" value="' . esc_attr( wp_easycart_oauth::KNOWN_REDIRECTS['gemini_enterprise'] ) . '" required spellcheck="false">';
			echo '<p><button type="submit" class="ecst-btn ecst-btn-primary button button-primary">' . esc_html__( 'Make a client ID and secret', 'wp-easycart' ) . '</button></p>';
			echo '</form>';
			echo '<p class="ecst-row-desc">' . esc_html__( 'Gemini Enterprise: a team admin opens Settings & help › Manage team › Connected apps › Add MCP Server and pastes the server address, the addresses below and the client ID and secret.', 'wp-easycart' ) . '</p>';
			foreach ( self::client_fields( '', '' ) as $id => $row ) {
				if ( '' !== $row[1] ) {
					echo '<p class="ecai-label">' . esc_html( $row[0] ) . '</p>';
					self::copy_box( $id . '_ref', $row[1] );
				}
			}
		}

		/**
		 * What an app that asks for a client ID and secret needs: id => array( label, value ); the ID and secret only when given.
		 *
		 * @param string $client_id Client.
		 * @param string $secret    Secret.
		 * @return array
		 */
		private static function client_fields( $client_id, $secret ) {
			$issuer = wp_easycart_oauth::issuer();
			return array(
				'ecai_client_id'     => array( __( 'Client ID', 'wp-easycart' ), $client_id ),
				'ecai_client_secret' => array( __( 'Client secret', 'wp-easycart' ), $secret ),
				'ecai_client_auth'   => array( __( 'Authorization URL', 'wp-easycart' ), wp_easycart_oauth::authorize_url() ),
				'ecai_client_token'  => array( __( 'Token URL', 'wp-easycart' ), $issuer . '/token' ),
				'ecai_client_scopes' => array( __( 'Scopes', 'wp-easycart' ), wp_easycart_oauth::SCOPE . ' offline_access' ),
			);
		}

		/** Make an app's client ID and secret ( admin-post ), then go back to the section. */
		public static function make_client() {
			check_admin_referer( 'wp-easycart-ai-make-client', 'ecai_client_nonce' );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Only a site administrator can make an app’s client ID and secret.', 'wp-easycart' ), 403 );
			}
			$back = wp_easycart_abilities::settings_url() . '#ecst-ecst_ai_clients';
			if ( ! class_exists( 'wp_easycart_oauth' ) ) {
				wp_safe_redirect( $back );
				exit;
			}
			$name     = isset( $_POST['ecai_client_name'] ) ? sanitize_text_field( wp_unslash( $_POST['ecai_client_name'] ) ) : '';
			$redirect = isset( $_POST['ecai_client_redirect'] ) ? esc_url_raw( trim( wp_unslash( $_POST['ecai_client_redirect'] ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- esc_url_raw() is the sanitizer.
			$made     = wp_easycart_oauth::make_client( $name, $redirect );
			if ( is_wp_error( $made ) ) {
				wp_safe_redirect( add_query_arg( 'wpec_ai_client', 'bad', wp_easycart_abilities::settings_url() ) . '#ecst-ecst_ai_clients' );
				exit;
			}
			$clients = wp_easycart_oauth::clients();
			set_transient(
				wp_easycart_oauth::SECRET_SHOWN . get_current_user_id(),
				array(
					'client_id'     => $made['client_id'],
					'client_secret' => $made['client_secret'],
					'name'          => isset( $clients[ $made['client_id'] ] ) ? $clients[ $made['client_id'] ]['name'] : $name,
				),
				10 * MINUTE_IN_SECONDS
			);
			wp_safe_redirect( $back );
			exit;
		}

		/** Remove an app's client ID ( admin-post ). */
		public static function delete_client() {
			$client = isset( $_GET['client'] ) ? sanitize_text_field( wp_unslash( $_GET['client'] ) ) : '';
			check_admin_referer( 'wp-easycart-ai-delete-client-' . $client );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Only a site administrator can remove an app.', 'wp-easycart' ), 403 );
			}
			if ( class_exists( 'wp_easycart_oauth' ) ) {
				wp_easycart_oauth::delete_client( $client );
			}
			wp_safe_redirect( add_query_arg( 'wpec_ai_client', 'removed', wp_easycart_abilities::settings_url() ) . '#ecst-ecst_ai_clients' );
			exit;
		}

		/**
		 * The store address WP EasyCart for Claude reads: its .mcp.json asks for ${WP_EASYCART_URL}/wp-json/wp-easycart/mcp, so this is the
		 * store's MCP server address without that ending. '' when the server is at another address ( a REST prefix other than wp-json, a
		 * rest_url filter ), where the plugin can't find it.
		 *
		 * @return string
		 */
		public static function plugin_store_url() {
			$server = untrailingslashit( wp_easycart_abilities::server_url() );
			$tail   = '/wp-json/' . wp_easycart_abilities::SERVER . '/mcp';
			if ( strlen( $server ) <= strlen( $tail ) || substr( $server, -strlen( $tail ) ) !== $tail ) {
				return '';
			}
			return substr( $server, 0, -strlen( $tail ) );
		}

		/**
		 * WP EasyCart for Claude: its marketplace, plugin and page ( filter wp_easycart_admin_claude_plugin ).
		 *
		 * @return array marketplace, plugin, url.
		 */
		public static function claude_plugin() {
			return wp_parse_args(
				(array) apply_filters( 'wp_easycart_admin_claude_plugin', array() ),
				array(
					'marketplace' => self::CLAUDE_MARKETPLACE,
					'plugin'      => self::CLAUDE_PLUGIN,
					'url'         => self::CLAUDE_PLUGIN_URL,
				)
			);
		}

		/** Install WP EasyCart for Claude: Claude Code with the store's MCP server and WP EasyCart's skills, signed in through the Allow page. */
		public static function render_plugin( $field = array(), $page = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- settings render callable signature.
			self::row_head( $field );
			if ( ! class_exists( 'wp_easycart_abilities' ) || ! wp_easycart_abilities::ready() || ! class_exists( 'wp_easycart_oauth' ) ) {
				echo '<p class="ecst-row-desc">' . esc_html__( 'Available on WordPress 6.9 and newer.', 'wp-easycart' ) . '</p>';
				return;
			}
			$plugin = self::claude_plugin();
			echo '<p class="ecst-row-desc">' . esc_html__( 'A plugin for Claude Code that connects it to this store and adds WP EasyCart’s skills: set up the store, ship orders, handle returns and a weekly marketing check. Claude Code signs in through the same Allow page as claude.ai, so there is no password to copy.', 'wp-easycart' );
			echo ' <a class="ecst-link" href="' . esc_url( $plugin['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'About WP EasyCart for Claude', 'wp-easycart' ) . '<span class="screen-reader-text"> ' . esc_html__( '( opens in a new tab )', 'wp-easycart' ) . '</span></a></p>';
			$base    = self::plugin_store_url();
			$blocker = wp_easycart_oauth::blocker();
			$reasons = array(
				/* translators: %s: the switch's name */
				'off'        => sprintf( __( 'Claude Code signs in to the plugin through the Allow page: switch "%s" on first, or use Connect Claude Code below.', 'wp-easycart' ), self::oauth_label() ),
				'adapter'    => __( 'The MCP Adapter plugin needs to be active first ( above ).', 'wp-easycart' ),
				'permalinks' => __( 'Claude Code signs in through the site’s REST addresses, which need pretty permalinks: choose any setting but Plain in Settings › Permalinks. Until then, use Connect Claude Code below.', 'wp-easycart' ),
				'https'      => __( 'Claude Code signs in to HTTPS sites only, or to a site on the same computer. Until this site is on HTTPS, use Connect Claude Code below.', 'wp-easycart' ),
			);
			if ( '' !== $blocker ) {
				echo '<p class="ecai-warn">' . esc_html( $reasons[ $blocker ] );
				if ( 'permalinks' === $blocker ) {
					echo ' <a class="ecst-link" href="' . esc_url( admin_url( 'options-permalink.php' ) ) . '">' . esc_html__( 'Permalinks', 'wp-easycart' ) . '</a>';
				}
				echo '</p>';
				return;
			}
			if ( '' === $base ) {
				/* translators: %s: the address the plugin looks for, /wp-json/wp-easycart/mcp */
				echo '<p class="ecai-warn">' . esc_html( sprintf( __( 'The plugin looks for your store’s MCP server at %s, and this store’s is at another address. Use Connect Claude Code below instead.', 'wp-easycart' ), '/wp-json/' . wp_easycart_abilities::SERVER . '/mcp' ) ) . '</p>';
				return;
			}
			echo '<ol class="ecai-steps">';
			echo '<li>' . esc_html__( 'In a terminal, tell Claude Code where your store is ( add it to your shell profile to keep it ):', 'wp-easycart' );
			self::copy_box( 'ecai_plugin_env', 'export WP_EASYCART_URL=' . $base );
			echo '<p class="ecai-label">' . esc_html__( 'On Windows, in PowerShell ( then open a new terminal )', 'wp-easycart' ) . '</p>';
			self::copy_box( 'ecai_plugin_env_win', 'setx WP_EASYCART_URL ' . $base );
			echo '</li>';
			echo '<li>' . esc_html__( 'Add WP EasyCart’s plugin marketplace:', 'wp-easycart' );
			self::copy_box( 'ecai_plugin_market', 'claude plugin marketplace add ' . $plugin['marketplace'] );
			echo '</li>';
			echo '<li>' . esc_html__( 'Install the plugin:', 'wp-easycart' );
			self::copy_box( 'ecai_plugin_install', 'claude plugin install ' . $plugin['plugin'] );
			echo '</li>';
			/* translators: 1: the /mcp command, 2: the server's name, wp-easycart */
			echo '<li>' . sprintf( esc_html__( 'In Claude Code, run %1$s, choose %2$s and sign in to WordPress as yourself ( or a store manager ), then press Allow.', 'wp-easycart' ), '<code>/mcp</code>', '<code>wp-easycart</code>' ) . '</li>';
			echo '</ol>';
			echo '<p class="ecst-row-desc">' . esc_html__( 'Then ask Claude: “Use WP EasyCart to show me my store overview.” To get new versions of the plugin as they come out, turn on auto-update for the wp-easycart marketplace in /plugin › Marketplaces.', 'wp-easycart' ) . '</p>';
		}

		/** The latest assistant calls. */
		public static function render_activity( $field = array(), $page = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- settings render callable signature.
			self::row_head( $field );
			$rows = class_exists( 'wp_easycart_abilities' ) ? wp_easycart_abilities::activity( 20 ) : array();
			if ( ! $rows ) {
				echo '<p class="ecst-row-desc">' . esc_html__( 'No assistant has used the store yet. Each call is listed here for 30 days: when, who, what, and whether it changed anything.', 'wp-easycart' ) . '</p>';
				return;
			}
			$defs  = wp_easycart_abilities::definitions();
			$users = array();
			echo '<div class="ecai-log-wrap"><table class="ecai-log"><thead><tr><th>' . esc_html__( 'When', 'wp-easycart' ) . '</th><th>' . esc_html__( 'What', 'wp-easycart' ) . '</th><th>' . esc_html__( 'Signed in as', 'wp-easycart' ) . '</th><th>' . esc_html__( 'Result', 'wp-easycart' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $row ) {
				$uid = (int) $row['u'];
				if ( ! isset( $users[ $uid ] ) ) {
					$user          = get_userdata( $uid );
					$users[ $uid ] = $user ? $user->display_name : __( 'Unknown', 'wp-easycart' );
				}
				$label = isset( $defs[ $row['a'] ]['label'] ) ? $defs[ $row['a'] ]['label'] : $row['a'];
				$when  = function_exists( 'wp_easycart_admin_date' ) ? wp_easycart_admin_date( (int) $row['t'] + (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ), 'day_time' ) : gmdate( 'Y-m-d H:i', (int) $row['t'] );
				echo '<tr><td>' . esc_html( $when ) . '</td><td>' . esc_html( $label );
				if ( 'change' === $row['k'] ) {
					echo ' <span class="ecai-kind">' . esc_html__( 'Change', 'wp-easycart' ) . '</span>';
				}
				echo '</td><td>' . esc_html( $users[ $uid ] ) . '</td><td>' . ( $row['ok'] ? esc_html__( 'Done', 'wp-easycart' ) : '<span class="ecai-err">' . esc_html( $row['e'] ) . '</span>' ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
		}

		/**
		 * An html row's name as its heading, as the switches above show theirs: the settings engine draws an html row's callback without
		 * it, and this page's rows are three ways to connect Claude one after another.
		 *
		 * @param array $field The row the engine is drawing.
		 */
		private static function row_head( $field ) {
			if ( is_array( $field ) && ! empty( $field['label'] ) ) {
				echo '<h4 class="ecai-head">' . esc_html( $field['label'] ) . '</h4>';
			}
		}

		/** A read-only box with a Copy button. */
		private static function copy_box( $id, $value, $multi = false ) {
			echo '<div class="ecai-copy">';
			if ( $multi ) {
				echo '<textarea id="' . esc_attr( $id ) . '" readonly rows="10" spellcheck="false">' . esc_textarea( $value ) . '</textarea>';
			} else {
				echo '<input type="text" id="' . esc_attr( $id ) . '" readonly spellcheck="false" value="' . esc_attr( $value ) . '" />';
			}
			echo '<button type="button" class="button ecai-copy-btn" data-ecai-copy="' . esc_attr( $id ) . '">' . esc_html__( 'Copy', 'wp-easycart' ) . '</button></div>';
		}

		/* ---- Connect ---- */

		/** Make the application password ( admin-post ), then go back to the section. */
		public static function connect() {
			check_admin_referer( 'wp-easycart-ai-connect' );
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_settings' ) ) {
				wp_die( esc_html__( 'You can’t connect assistants to this store.', 'wp-easycart' ), 403 );
			}
			$back = wp_easycart_abilities::settings_url();
			if ( ! class_exists( 'WP_Application_Passwords' ) || ! wp_is_application_passwords_available_for_user( wp_get_current_user() ) ) {
				wp_safe_redirect( add_query_arg( 'wpec_ai', 'passwords_off', $back ) );
				exit;
			}
			$made = WP_Application_Passwords::create_new_application_password( get_current_user_id(), array( 'name' => self::APP_NAME ) );
			if ( is_wp_error( $made ) ) {
				wp_safe_redirect( add_query_arg( 'wpec_ai', 'failed', $back ) );
				exit;
			}
			set_transient(
				self::SHOWN . get_current_user_id(),
				array(
					'password' => WP_Application_Passwords::chunk_password( $made[0] ),
				),
				10 * MINUTE_IN_SECONDS
			);
			wp_safe_redirect( $back );
			exit;
		}

		/* ---- The Authorization header check ---- */

		/**
		 * The deferred check ( it fetches the site's own address ).
		 *
		 * @param array $checks Checks.
		 * @return array
		 */
		public static function deferred_checks( $checks ) {
			$checks['ai_auth_header'] = array(
				'caps'   => array( 'manage_options', 'wpec_settings' ),
				'ready'  => function () {
					return is_array( get_transient( self::CHECK ) );
				},
				'render' => array( __CLASS__, 'print_header_check' ),
			);
			return $checks;
		}

		/**
		 * Whether a request's Authorization header reaches WordPress: a Basic header with a user that doesn't exist goes to the
		 * check route. Answered 401 by WordPress's application password check, or 200 with the header seen: it passes; 200 without
		 * it: the host drops it.
		 *
		 * @return array ok ( true | false | null ), code
		 */
		public static function header_check() {
			$kept = get_transient( self::CHECK );
			if ( is_array( $kept ) ) {
				return $kept;
			}
			$response = wp_remote_get(
				rest_url( 'wp-easycart/v1/assistant-check' ),
				array(
					'timeout'   => 10,
					'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own filter for requests to the site itself.
					'headers'   => array( 'Authorization' => 'Basic ' . base64_encode( 'wpec-header-check-' . wp_generate_password( 8, false ) . ':x' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth.
				)
			);
			$out      = array(
				'ok'   => null,
				'code' => '',
			);
			if ( is_wp_error( $response ) ) {
				$out['code'] = $response->get_error_code();
			} else {
				$status = (int) wp_remote_retrieve_response_code( $response );
				$body   = json_decode( wp_remote_retrieve_body( $response ), true );
				if ( 401 === $status && is_array( $body ) && isset( $body['code'] ) && in_array( $body['code'], array( 'invalid_username', 'incorrect_password', 'invalid_email' ), true ) ) {
					$out['ok'] = true;
				} elseif ( 200 === $status && is_array( $body ) && isset( $body['header'] ) ) {
					$out['ok'] = (bool) $body['header'];
				} else {
					$out['code'] = 'http_' . $status;
				}
			}
			set_transient( self::CHECK, $out, null === $out['ok'] ? HOUR_IN_SECONDS : 12 * HOUR_IN_SECONDS );
			return $out;
		}

		/** The header check's line. */
		public static function print_header_check() {
			$check = self::header_check();
			if ( true === $check['ok'] ) {
				echo '<ul class="ecai-checks"><li class="is-ok">' . esc_html__( 'The host passes sign-in headers on to WordPress.', 'wp-easycart' ) . '</li></ul>';
			} elseif ( false === $check['ok'] ) {
				echo '<ul class="ecai-checks"><li class="is-warn">' . esc_html__( 'The host drops the Authorization header, so assistants can’t sign in. Ask the host to pass it on, or add this to the site’s .htaccess file above the WordPress rules:', 'wp-easycart' ) . ' <code>SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1</code></li></ul>';
			} else {
				/* translators: %s: an error code */
				echo '<ul class="ecai-checks"><li class="is-info">' . esc_html( sprintf( __( 'The site could not reach itself to check sign-in headers ( %s ). A firewall or a security plugin may block it; if an assistant can’t sign in, check there first.', 'wp-easycart' ), $check['code'] ) ) . '</li></ul>';
			}
		}
	}

	wp_easycart_admin_ai_assistants::init();

endif;
