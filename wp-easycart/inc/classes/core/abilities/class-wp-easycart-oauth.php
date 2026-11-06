<?php
/**
 * WP EasyCart — sign in with OAuth for the store's MCP server ( 6.0.7, D12 of https://claude.ai/artifact/19GdUHzi7wXAir4tnSvPbm ).
 *
 * The custom connectors of claude.ai, ChatGPT and the Gemini app ( and Claude Code, Gemini CLI ) sign in to an MCP server with OAuth
 * 2.1, never an application password. This is a small authorization server for /wp-json/wp-easycart/mcp alone, as the MCP
 * authorization spec asks: protected resource metadata ( RFC 9728 ) named in the 401's WWW-Authenticate header, authorization server
 * metadata ( RFC 8414, also as openid-configuration ), dynamic client registration ( RFC 7591 ) and client ID metadata documents,
 * the authorization code grant with PKCE S256, resource indicators ( RFC 8707 ), rotating refresh tokens and revocation ( RFC 7009 ).
 *
 * 6.0.7, for ChatGPT and Gemini: apps that ask for a secret when they register get one, and the store owner can make an app with a
 * client ID and secret for apps that never register ( Gemini Enterprise ), which may sign in without PKCE; an http address to this
 * computer matches whatever its port; scopes the store doesn't know are left out, not refused; an app that has signed in is kept
 * for months; Google's apps keep one refresh token ( keeps_refresh() ).
 *
 * The store owner signs in to WordPress and presses Allow on a consent page; the app then acts as that WordPress user, and only
 * on the MCP server ( a token is refused on every other route ). WP EasyCart's own rules still apply on every call: reads and
 * changes switched on, the user's EasyCart permissions. Tokens are kept as SHA-256 hashes. Everything is kept in options ( autoload
 * off ): a store has a few connected apps, and no database update is needed.
 *
 * Needs pretty permalinks ( the issuer is the REST address ) and HTTPS ( localhost excepted, for testing ).
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_oauth' ) ) :

	/**
	 * The OAuth authorization server for the store's MCP server.
	 */
	class wp_easycart_oauth {

		/** "Let AI apps such as Claude, ChatGPT and Gemini sign in" ( '1' unless switched off ). */
		const OPTION = 'ec_option_ai_assistants_oauth';

		/** Registered apps ( client_id => name, redirect_uris, kind, created, used ). */
		const CLIENTS = 'wp_easycart_oauth_clients';

		/** Sign-ins ( grant id => user, client, token hashes, expiry, resource ). */
		const GRANTS = 'wp_easycart_oauth_grants';

		/** Scope ( the MCP server, as the user ). */
		const SCOPE = 'wp-easycart';

		/** Seconds an authorization code lasts. */
		const CODE_SECONDS = 600;

		/** Seconds an access token lasts. */
		const ACCESS_SECONDS = 3600;

		/** Seconds a refresh token lasts ( a month of not using the app signs it out ). */
		const REFRESH_SECONDS = 2592000;

		/** Apps kept at most. */
		const MAX_CLIENTS = 100;

		/** Registrations from one address an hour. */
		const REGISTER_PER_HOUR = 10;

		/** Days an app that has signed in is kept after it was last used ( ChatGPT keeps the client_id it registered once ). */
		const KEEP_USED_DAYS = 180;

		/** A client secret shown once to the store owner ( per user, 10 minutes ). */
		const SECRET_SHOWN = 'wpec_oauth_secret_';

		/** Redirect addresses of apps that need a client ID and secret, offered on the settings page. */
		const KNOWN_REDIRECTS = array(
			'gemini_enterprise' => 'https://vertexaisearch.cloud.google.com/oauth-redirect',
		);

		/** The admin-post action of the consent page. */
		const AUTHORIZE = 'wp_easycart_oauth_authorize';

		/**
		 * Why a Bearer token this request carried was refused ( '' none ).
		 *
		 * @var string
		 */
		private static $bearer_error = '';

		/**
		 * A Bearer token was sent.
		 *
		 * @var bool
		 */
		private static $bearer_sent = false;

		/**
		 * Hook in ( with the abilities, WordPress 6.9+ ).
		 */
		public static function init() {
			add_action( 'init', array( __CLASS__, 'well_known' ), 1 );
			add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
			add_filter( 'determine_current_user', array( __CLASS__, 'bearer_user' ), 25 );
			add_filter( 'application_password_is_api_request', array( __CLASS__, 'not_application_password' ) );
			add_filter( 'rest_post_dispatch', array( __CLASS__, 'challenge' ), 10, 3 );
			add_action( 'admin_post_' . self::AUTHORIZE, array( __CLASS__, 'authorize' ) );
			add_action( 'admin_post_nopriv_' . self::AUTHORIZE, array( __CLASS__, 'authorize_signed_out' ) );
			add_action( 'admin_post_wp_easycart_oauth_disconnect', array( __CLASS__, 'admin_disconnect' ) );
		}

		/* ---- State ---- */

		/** Switched on ( and reads on ). */
		public static function enabled() {
			return '0' !== (string) get_option( self::OPTION, '1' ) && class_exists( 'wp_easycart_abilities' ) && wp_easycart_abilities::reads_on();
		}

		/**
		 * Why sign-in can't work here ( '' = it can ): off | permalinks | https | adapter.
		 *
		 * @return string
		 */
		public static function blocker() {
			if ( ! self::enabled() ) {
				return 'off';
			}
			if ( ! wp_easycart_abilities::adapter_active() ) {
				return 'adapter';
			}
			if ( '' === (string) get_option( 'permalink_structure' ) ) {
				return 'permalinks';
			}
			if ( ! self::secure() ) {
				return 'https';
			}
			return '';
		}

		/** Ready to answer. */
		public static function ready() {
			return '' === self::blocker();
		}

		/** The site is served over HTTPS, or is a local development address. */
		public static function secure() {
			$home = wp_parse_url( home_url() );
			if ( isset( $home['scheme'] ) && 'https' === $home['scheme'] ) {
				return true;
			}
			return isset( $home['host'] ) && self::loopback( $home['host'] );
		}

		/**
		 * A loopback host.
		 *
		 * @param string $host Host.
		 * @return bool
		 */
		private static function loopback( $host ) {
			$host = strtolower( trim( (string) $host, '[]' ) );
			return in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) || '.localhost' === substr( $host, -10 );
		}

		/** The issuer ( the REST address of these endpoints ). */
		public static function issuer() {
			return untrailingslashit( rest_url( wp_easycart_abilities::SERVER . '/v1/oauth' ) );
		}

		/** The protected resource ( the MCP server ). */
		public static function resource() {
			/* determine_current_user can run before WordPress makes $wp_rewrite ( a plugin asking for the user early ): rest_url() needs it. */
			if ( empty( $GLOBALS['wp_rewrite'] ) ) {
				return untrailingslashit( home_url( rest_get_url_prefix() . '/' . wp_easycart_abilities::SERVER . '/mcp' ) );
			}
			return untrailingslashit( wp_easycart_abilities::server_url() );
		}

		/** The protected resource metadata's address ( named in WWW-Authenticate ). */
		public static function resource_metadata_url() {
			return rest_url( wp_easycart_abilities::SERVER . '/v1/oauth/resource' );
		}

		/** The consent page. */
		public static function authorize_url() {
			return admin_url( 'admin-post.php?action=' . self::AUTHORIZE );
		}

		/**
		 * Authorization server metadata ( RFC 8414 ).
		 *
		 * @return array
		 */
		public static function metadata() {
			return array(
				'issuer'                                => self::issuer(),
				'authorization_endpoint'                => self::authorize_url(),
				'token_endpoint'                        => self::issuer() . '/token',
				'registration_endpoint'                 => self::issuer() . '/register',
				'revocation_endpoint'                   => self::issuer() . '/revoke',
				/* 6.0.7: offline_access too: ChatGPT and Gemini Enterprise read it to expect a refresh token ( one is always given ). */
				'scopes_supported'                      => array( self::SCOPE, 'offline_access' ),
				'response_types_supported'              => array( 'code' ),
				'response_modes_supported'              => array( 'query' ),
				'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
				// none first: Claude uses its published identity only where none is listed. The secrets are for apps the store
				// owner makes on the settings page ( Gemini Enterprise ) and apps that ask for one when they register.
				'token_endpoint_auth_methods_supported' => array( 'none', 'client_secret_post', 'client_secret_basic' ),
				'revocation_endpoint_auth_methods_supported' => array( 'none', 'client_secret_post', 'client_secret_basic' ),
				'code_challenge_methods_supported'      => array( 'S256' ),
				'client_id_metadata_document_supported' => true,
				'authorization_response_iss_parameter_supported' => true,
				'service_documentation'                 => 'https://docs.wpeasycart.com/',
			);
		}

		/**
		 * Protected resource metadata ( RFC 9728 ).
		 *
		 * @return array
		 */
		public static function resource_metadata() {
			return array(
				'resource'                 => self::resource(),
				'authorization_servers'    => array( self::issuer() ),
				'scopes_supported'         => array( self::SCOPE ),
				'bearer_methods_supported' => array( 'header' ),
				'resource_name'            => sprintf( 'WP EasyCart ( %s )', wp_parse_url( home_url(), PHP_URL_HOST ) ),
			);
		}

		/* ---- Metadata at /.well-known ---- */

		/**
		 * Answer the well-known addresses a client derives from the issuer and the resource ( init 1 ): RFC 8414's path-inserted
		 * oauth-authorization-server and openid-configuration, openid-configuration after the issuer, and RFC 9728's
		 * path-inserted oauth-protected-resource. A site in a sub-folder never sees the host-root ones, so clients find it through
		 * WWW-Authenticate and the issuer's own address.
		 */
		public static function well_known() {
			if ( ! isset( $_SERVER['REQUEST_URI'] ) || false === strpos( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), '.well-known' ) ) {
				return;
			}
			$path   = (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
			$path   = untrailingslashit( $path );
			$issuer = untrailingslashit( (string) wp_parse_url( self::issuer(), PHP_URL_PATH ) );
			$res    = untrailingslashit( (string) wp_parse_url( self::resource(), PHP_URL_PATH ) );
			$doc    = null;
			if ( in_array( $path, array( '/.well-known/oauth-authorization-server' . $issuer, '/.well-known/openid-configuration' . $issuer, $issuer . '/.well-known/openid-configuration', $issuer . '/.well-known/oauth-authorization-server' ), true ) ) {
				$doc = 'server';
			} elseif ( in_array( $path, array( '/.well-known/oauth-protected-resource' . $res, $res . '/.well-known/oauth-protected-resource' ), true ) ) {
				$doc = 'resource';
			}
			if ( null === $doc ) {
				return;
			}
			if ( ! self::ready() ) {
				status_header( 404 );
				exit;
			}
			nocache_headers();
			status_header( 200 );
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Access-Control-Allow-Origin: *' );
			echo wp_json_encode( 'server' === $doc ? self::metadata() : self::resource_metadata() );
			exit;
		}

		/* ---- REST routes ---- */

		/** Register the endpoints ( rest_api_init ). */
		public static function routes() {
			$ns = wp_easycart_abilities::SERVER . '/v1';
			register_rest_route(
				$ns,
				'/oauth/resource',
				array(
					'methods'             => 'GET',
					'permission_callback' => '__return_true',
					'callback'            => function () {
						return wp_easycart_oauth::ready() ? wp_easycart_oauth::json( wp_easycart_oauth::resource_metadata() ) : wp_easycart_oauth::error( 'temporarily_unavailable', 'Sign-in is switched off in this store.', 404 );
					},
				)
			);
			register_rest_route(
				$ns,
				'/oauth',
				array(
					'methods'             => 'GET',
					'permission_callback' => '__return_true',
					'callback'            => function () {
						return wp_easycart_oauth::ready() ? wp_easycart_oauth::json( wp_easycart_oauth::metadata() ) : wp_easycart_oauth::error( 'temporarily_unavailable', 'Sign-in is switched off in this store.', 404 );
					},
				)
			);
			register_rest_route(
				$ns,
				'/oauth/register',
				array(
					'methods'             => 'POST',
					'permission_callback' => '__return_true',
					'callback'            => array( __CLASS__, 'register' ),
				)
			);
			register_rest_route(
				$ns,
				'/oauth/token',
				array(
					'methods'             => 'POST',
					'permission_callback' => '__return_true',
					'callback'            => array( __CLASS__, 'token' ),
				)
			);
			register_rest_route(
				$ns,
				'/oauth/revoke',
				array(
					'methods'             => 'POST',
					'permission_callback' => '__return_true',
					'callback'            => array( __CLASS__, 'revoke' ),
				)
			);
		}

		/**
		 * A JSON answer that is never cached.
		 *
		 * @param array $body   Body.
		 * @param int   $status Status.
		 * @return WP_REST_Response
		 */
		public static function json( $body, $status = 200 ) {
			$response = new WP_REST_Response( $body, $status );
			$response->header( 'Cache-Control', 'no-store' );
			$response->header( 'Pragma', 'no-cache' );
			return $response;
		}

		/**
		 * An OAuth error ( RFC 6749 5.2 ).
		 *
		 * @param string $code        Error code.
		 * @param string $description What happened.
		 * @param int    $status      Status.
		 * @return WP_REST_Response
		 */
		public static function error( $code, $description, $status = 400 ) {
			return self::json(
				array(
					'error'             => $code,
					'error_description' => $description,
				),
				$status
			);
		}

		/* ---- Apps ---- */

		/** Every app. */
		public static function clients() {
			$clients = get_option( self::CLIENTS, array() );
			return is_array( $clients ) ? $clients : array();
		}

		/**
		 * Whether a redirect address may receive codes: https, or http to this computer.
		 *
		 * @param string $uri Address.
		 * @return bool
		 */
		public static function redirect_ok( $uri ) {
			$parts = wp_parse_url( (string) $uri );
			if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) || isset( $parts['fragment'] ) || strlen( (string) $uri ) > 2000 ) {
				return false;
			}
			if ( 'https' === strtolower( $parts['scheme'] ) ) {
				return true;
			}
			return 'http' === strtolower( $parts['scheme'] ) && self::loopback( $parts['host'] );
		}

		/**
		 * POST /oauth/register: dynamic client registration ( RFC 7591 ), public clients only.
		 *
		 * @param WP_REST_Request $request Request.
		 * @return WP_REST_Response
		 */
		public static function register( $request ) {
			if ( ! self::ready() ) {
				return self::error( 'temporarily_unavailable', 'Sign-in is switched off in this store.', 404 );
			}
			$body = $request->get_json_params();
			$body = is_array( $body ) ? $body : $request->get_body_params();
			$uris = isset( $body['redirect_uris'] ) && is_array( $body['redirect_uris'] ) ? array_values( array_unique( array_map( 'strval', $body['redirect_uris'] ) ) ) : array();
			if ( ! $uris || count( $uris ) > 10 ) {
				return self::error( 'invalid_redirect_uri', 'Give one to ten redirect_uris.' );
			}
			foreach ( $uris as $uri ) {
				if ( ! self::redirect_ok( $uri ) ) {
					return self::error( 'invalid_redirect_uri', 'Redirect addresses must be https, or http to localhost.' );
				}
			}
			// 6.0.7: grant types the store doesn't offer are left out of the registration ( RFC 7591 3.2.1: the server answers what it
			// registered ), so an app that also lists one it may use elsewhere ( Claude's jwt-bearer ) still registers. Only an app
			// that wants none of these is refused.
			$grants = isset( $body['grant_types'] ) ? array_map( 'strval', (array) $body['grant_types'] ) : array( 'authorization_code' );
			if ( ! in_array( 'authorization_code', $grants, true ) ) {
				return self::error( 'invalid_client_metadata', 'The store signs apps in with authorization_code ( and refresh_token ).' );
			}
			/* An app that asks for a secret gets one ( kept as a hash ); any other is a public client, as before. */
			$method = isset( $body['token_endpoint_auth_method'] ) ? (string) $body['token_endpoint_auth_method'] : 'none';
			$method = in_array( $method, array( 'client_secret_post', 'client_secret_basic' ), true ) ? $method : 'none';
			$ip     = self::client_ip();
			$count  = (int) get_transient( 'wpec_oauth_reg_' . md5( $ip ) );
			if ( $count >= self::REGISTER_PER_HOUR ) {
				return self::error( 'slow_down', 'Too many registrations from this address. Try again later.', 429 );
			}
			set_transient( 'wpec_oauth_reg_' . md5( $ip ), $count + 1, HOUR_IN_SECONDS );

			$id     = 'wpec_' . wp_generate_password( 32, false );
			$name   = isset( $body['client_name'] ) ? substr( sanitize_text_field( (string) $body['client_name'] ), 0, 100 ) : '';
			$client = array(
				'name'          => '' !== $name ? $name : wp_parse_url( $uris[0], PHP_URL_HOST ),
				'redirect_uris' => $uris,
				'kind'          => 'registered',
				'created'       => time(),
				'used'          => 0,
				'uri'           => isset( $body['client_uri'] ) && self::redirect_ok( $body['client_uri'] ) ? esc_url_raw( (string) $body['client_uri'] ) : '',
			);
			$secret = '';
			if ( 'none' !== $method ) {
				$secret           = self::new_secret();
				$client['secret'] = hash( 'sha256', $secret );
				$client['auth']   = $method;
			}
			self::with_lock(
				function () use ( $id, $client ) {
					$clients        = wp_easycart_oauth::prune_clients( wp_easycart_oauth::clients() );
					$clients[ $id ] = $client;
					update_option( wp_easycart_oauth::CLIENTS, $clients, false );
				}
			);
			$answer = array(
				'client_id'                  => $id,
				'client_id_issued_at'        => $client['created'],
				'client_name'                => $client['name'],
				'redirect_uris'              => $uris,
				'grant_types'                => array( 'authorization_code', 'refresh_token' ),
				'response_types'             => array( 'code' ),
				'token_endpoint_auth_method' => $method,
				'scope'                      => self::SCOPE,
			);
			if ( '' !== $secret ) {
				$answer['client_secret']            = $secret;
				$answer['client_secret_expires_at'] = 0;
			}
			return self::json( $answer, 201 );
		}

		/** A new client secret. */
		private static function new_secret() {
			return 'wpec_cs_' . wp_generate_password( 48, false );
		}

		/**
		 * 6.0.7: an app the store owner makes on the settings page, for apps that ask for a client ID and secret rather than register
		 * themselves ( Gemini Enterprise ). The secret is shown once and kept as a hash.
		 *
		 * @param string $name         What the owner calls it.
		 * @param string $redirect_uri Where the app wants the browser sent back.
		 * @return array|WP_Error client_id, client_secret.
		 */
		public static function make_client( $name, $redirect_uri ) {
			$name         = substr( sanitize_text_field( (string) $name ), 0, 100 );
			$redirect_uri = trim( (string) $redirect_uri );
			if ( ! self::redirect_ok( $redirect_uri ) ) {
				return new WP_Error( 'redirect', __( 'Paste the redirect address the app gives you: it starts with https://.', 'wp-easycart' ) );
			}
			$id     = 'wpec_' . wp_generate_password( 32, false );
			$secret = self::new_secret();
			$client = array(
				'name'          => '' !== $name ? $name : wp_parse_url( $redirect_uri, PHP_URL_HOST ),
				'redirect_uris' => array( $redirect_uri ),
				'kind'          => 'manual',
				'created'       => time(),
				'used'          => 0,
				'uri'           => '',
				'secret'        => hash( 'sha256', $secret ),
				'auth'          => 'client_secret_post',
				'by'            => get_current_user_id(),
			);
			self::with_lock(
				function () use ( $id, $client ) {
					$clients        = wp_easycart_oauth::prune_clients( wp_easycart_oauth::clients() );
					$clients[ $id ] = $client;
					update_option( wp_easycart_oauth::CLIENTS, $clients, false );
				}
			);
			return array(
				'client_id'     => $id,
				'client_secret' => $secret,
			);
		}

		/**
		 * Remove an app the store owner made, and end its sign-ins.
		 *
		 * @param string $client_id Client.
		 * @return bool
		 */
		public static function delete_client( $client_id ) {
			$ended = array();
			$done  = (bool) self::with_lock(
				function () use ( $client_id, &$ended ) {
					$clients = wp_easycart_oauth::clients();
					if ( ! isset( $clients[ $client_id ] ) || 'manual' !== $clients[ $client_id ]['kind'] ) {
						return false;
					}
					unset( $clients[ $client_id ] );
					update_option( wp_easycart_oauth::CLIENTS, $clients, false );
					$grants = wp_easycart_oauth::grants();
					foreach ( $grants as $id => $grant ) {
						if ( $grant['client'] === $client_id ) {
							$ended[ $id ] = $grant;
							unset( $grants[ $id ] );
						}
					}
					update_option( wp_easycart_oauth::GRANTS, $grants, false );
					return true;
				}
			);
			foreach ( $ended as $id => $grant ) {
				/** This action is documented in disconnect(). */
				do_action( 'wp_easycart_oauth_revoked', $id, $grant );
			}
			return $done;
		}

		/**
		 * The apps the store owner made ( newest first ).
		 *
		 * @return array client_id => name, redirect_uris, created, used.
		 */
		public static function manual_clients() {
			$out = array();
			foreach ( self::clients() as $id => $client ) {
				if ( isset( $client['kind'] ) && 'manual' === $client['kind'] ) {
					$out[ $id ] = $client;
				}
			}
			uasort(
				$out,
				function ( $a, $b ) {
					return (int) $b['created'] - (int) $a['created'];
				}
			);
			return $out;
		}

		/**
		 * Apps that never signed in after a day are forgotten, and the list is kept short. 6.0.7: an app that has signed in is kept
		 * KEEP_USED_DAYS after it was last used, even with no sign-in now ( ChatGPT registers once per connection and comes back with
		 * that client_id after a Disconnect or an expired refresh token ); an app the store owner made is kept until removed.
		 *
		 * @param array $clients Apps.
		 * @return array
		 */
		public static function prune_clients( $clients ) {
			$grants = self::grants();
			$used   = array();
			foreach ( $grants as $grant ) {
				$used[ $grant['client'] ] = true;
			}
			$kept = function ( $id, $client ) use ( $used ) {
				return ! empty( $used[ $id ] ) || ( isset( $client['kind'] ) && 'manual' === $client['kind'] ) || (int) $client['used'] >= time() - self::KEEP_USED_DAYS * DAY_IN_SECONDS;
			};
			foreach ( $clients as $id => $client ) {
				if ( ! $kept( $id, $client ) && (int) $client['created'] < time() - DAY_IN_SECONDS ) {
					unset( $clients[ $id ] );
				}
			}
			for ( $left = count( $clients ); $left >= self::MAX_CLIENTS; --$left ) {
				$oldest = null;
				foreach ( $clients as $id => $client ) {
					if ( ! $kept( $id, $client ) && ( null === $oldest || $client['created'] < $clients[ $oldest ]['created'] ) ) {
						$oldest = $id;
					}
				}
				if ( null === $oldest ) {
					break;
				}
				unset( $clients[ $oldest ] );
			}
			return $clients;
		}

		/**
		 * An app by its client_id: a registered one, or a client ID metadata document ( an https address whose JSON names the
		 * app and its redirect addresses ), fetched and kept a day.
		 *
		 * @param string $client_id Client id.
		 * @return array|null name, redirect_uris, kind.
		 */
		public static function client( $client_id ) {
			$client_id = (string) $client_id;
			$clients   = self::clients();
			if ( isset( $clients[ $client_id ] ) ) {
				return $clients[ $client_id ];
			}
			$parts = wp_parse_url( $client_id );
			if ( ! is_array( $parts ) || 'https' !== ( isset( $parts['scheme'] ) ? $parts['scheme'] : '' ) || empty( $parts['path'] ) || '/' === $parts['path'] || strlen( $client_id ) > 500 ) {
				return null;
			}
			$key = 'wpec_oauth_cimd_' . md5( $client_id );
			$doc = get_transient( $key );
			if ( ! is_array( $doc ) ) {
				$response = wp_safe_remote_get(
					$client_id,
					array(
						'timeout'             => 5,
						'redirection'         => 0,
						'limit_response_size' => 65536,
						'headers'             => array( 'Accept' => 'application/json' ),
					)
				);
				$doc      = ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
				if ( ! is_array( $doc ) || ! isset( $doc['client_id'] ) || $doc['client_id'] !== $client_id || empty( $doc['redirect_uris'] ) || ! is_array( $doc['redirect_uris'] ) ) {
					// 6.0.7: the copy that last read well, for a month: an app's own site can refuse a host's fetches for a while
					// ( claude.ai's firewall has answered 403 to some hosting addresses ).
					$good = get_transient( $key . '_good' );
					if ( is_array( $good ) && isset( $good['client_id'] ) && $good['client_id'] === $client_id ) {
						$doc = $good;
						set_transient( $key, $doc, HOUR_IN_SECONDS );
					} else {
						set_transient( $key, array( 'bad' => 1 ), 10 * MINUTE_IN_SECONDS );
						return null;
					}
				} else {
					set_transient( $key, $doc, DAY_IN_SECONDS );
					set_transient( $key . '_good', $doc, 30 * DAY_IN_SECONDS );
				}
			}
			if ( ! empty( $doc['bad'] ) ) {
				return null;
			}
			$uris = array_values( array_filter( array_map( 'strval', (array) $doc['redirect_uris'] ), array( __CLASS__, 'redirect_ok' ) ) );
			return $uris ? array(
				'name'          => isset( $doc['client_name'] ) ? substr( sanitize_text_field( (string) $doc['client_name'] ), 0, 100 ) : $parts['host'],
				'redirect_uris' => $uris,
				'kind'          => 'metadata',
				'created'       => time(),
				'used'          => 0,
				'uri'           => isset( $doc['client_uri'] ) && self::redirect_ok( $doc['client_uri'] ) ? esc_url_raw( (string) $doc['client_uri'] ) : '',
			) : null;
		}

		/* ---- The consent page ---- */

		/**
		 * The request's authorization parameters, checked, or WP_Error ( shown on the page, never sent to the redirect address
		 * before it is known to be the app's ).
		 *
		 * @param array $in Request.
		 * @return array|WP_Error
		 */
		private static function authorize_request( $in ) {
			$get       = function ( $key ) use ( $in ) {
				return isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) ? trim( (string) wp_unslash( $in[ $key ] ) ) : '';
			};
			$client_id = $get( 'client_id' );
			$client    = '' !== $client_id ? self::client( $client_id ) : null;
			if ( ! $client ) {
				return new WP_Error( 'client', __( 'This app is not known to the store. Add the connector again from the app.', 'wp-easycart' ) );
			}
			$redirect = $get( 'redirect_uri' );
			if ( '' === $redirect && 1 === count( $client['redirect_uris'] ) ) {
				$redirect = $client['redirect_uris'][0];
			}
			if ( ! self::redirect_registered( $redirect, $client['redirect_uris'] ) ) {
				return new WP_Error( 'redirect', __( 'The app asked to return to an address it did not register.', 'wp-easycart' ) );
			}
			$asked  = preg_split( '/\s+/', $get( 'scope' ), -1, PREG_SPLIT_NO_EMPTY );
			$req    = array(
				'client_id'    => $client_id,
				'client'       => $client,
				'redirect_uri' => $redirect,
				'state'        => substr( $get( 'state' ), 0, 1000 ),
				'challenge'    => $get( 'code_challenge' ),
				'resource'     => $get( 'resource' ),
				// 6.0.7: every sign-in is for the MCP server as the user, whatever else the app asks for ( RFC 6749 3.3: the token
				// answer says what was given ). An app asking for openid, email or Google's own scopes is no longer refused.
				'scope'        => self::SCOPE . ( in_array( 'offline_access', $asked, true ) ? ' offline_access' : '' ),
				'error'        => '',
			);
			$secret = ! empty( $client['secret'] );
			if ( 'code' !== $get( 'response_type' ) ) {
				$req['error'] = 'unsupported_response_type';
			} elseif ( ! ( $secret && '' === $req['challenge'] && '' === $get( 'code_challenge_method' ) ) && ( 'S256' !== $get( 'code_challenge_method' ) || ! preg_match( '/^[A-Za-z0-9\-_]{43,128}$/', $req['challenge'] ) ) ) {
				// PKCE S256, always for a public app. An app with a secret ( Gemini Enterprise ) may leave it out: it proves who it is
				// with the secret at the token endpoint instead.
				$req['error'] = 'invalid_request';
			} elseif ( '' !== $req['resource'] && untrailingslashit( $req['resource'] ) !== self::resource() ) {
				$req['error'] = 'invalid_target';
			}
			return $req;
		}

		/**
		 * Whether the address an app asks to return to is one it registered. 6.0.7: an http address to this computer matches
		 * whatever its port ( RFC 8252 7.3: Claude Code and Gemini CLI listen on a port the system picks, and Claude Code's published
		 * identity lists its addresses without one ); every other address matches exactly.
		 *
		 * @param string $redirect   Asked for.
		 * @param array  $registered Registered.
		 * @return bool
		 */
		public static function redirect_registered( $redirect, $registered ) {
			$redirect = (string) $redirect;
			if ( in_array( $redirect, (array) $registered, true ) ) {
				return true;
			}
			$asked = wp_parse_url( $redirect );
			if ( ! is_array( $asked ) || empty( $asked['host'] ) || 'http' !== ( isset( $asked['scheme'] ) ? strtolower( $asked['scheme'] ) : '' ) || ! self::loopback( $asked['host'] ) ) {
				return false;
			}
			$plain = function ( $parts ) {
				return strtolower( $parts['host'] ) . '|' . ( isset( $parts['path'] ) ? $parts['path'] : '' ) . '|' . ( isset( $parts['query'] ) ? $parts['query'] : '' ) . '|' . ( isset( $parts['user'] ) ? '1' : '' );
			};
			foreach ( (array) $registered as $uri ) {
				$parts = wp_parse_url( (string) $uri );
				if ( is_array( $parts ) && ! empty( $parts['host'] ) && 'http' === ( isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '' ) && $plain( $parts ) === $plain( $asked ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Send the browser back to the app.
		 *
		 * @param array $req  authorize_request().
		 * @param array $args code, or error.
		 */
		private static function back_to_app( $req, $args ) {
			$args['iss'] = self::issuer();
			if ( '' !== $req['state'] ) {
				$args['state'] = $req['state'];
			}
			$url = $req['redirect_uri'] . ( false === strpos( $req['redirect_uri'], '?' ) ? '?' : '&' ) . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
			nocache_headers();
			wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the app's own registered address, matched exactly.
			exit;
		}

		/** A visitor who is not signed in signs in first, then comes back. */
		public static function authorize_signed_out() {
			auth_redirect();
		}

		/**
		 * The consent page ( admin-post.php?action=wp_easycart_oauth_authorize ): the page ( GET ) and its answer ( POST ).
		 */
		public static function authorize() {
			$post = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
			$in   = $post ? $_POST : $_GET; // phpcs:ignore WordPress.Security.NonceVerification -- the POST is checked below; the GET only shows the page.
			if ( ! self::ready() ) {
				self::page( __( 'Sign-in is switched off', 'wp-easycart' ), '<p>' . esc_html__( 'This store does not let apps sign in now ( WP EasyCart › Settings › AI assistants ).', 'wp-easycart' ) . '</p>' );
			}
			$req = self::authorize_request( $in );
			if ( is_wp_error( $req ) ) {
				self::page( __( 'This app can’t sign in', 'wp-easycart' ), '<p>' . esc_html( $req->get_error_message() ) . '</p>' );
			}
			if ( '' !== $req['error'] ) {
				self::back_to_app( $req, array( 'error' => $req['error'] ) );
			}
			$allowed = wp_easycart_abilities::transport_permission();
			if ( true !== $allowed ) {
				self::page(
					__( 'This user can’t use WP EasyCart’s assistant tools', 'wp-easycart' ),
					'<p>' . esc_html( is_wp_error( $allowed ) ? $allowed->get_error_message() : '' ) . '</p><p><a href="' . esc_url( wp_logout_url( self::current_url( $in ) ) ) . '">' . esc_html__( 'Sign in as someone else', 'wp-easycart' ) . '</a></p>'
				);
			}
			if ( $post ) {
				if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'wp-easycart-oauth-' . $req['client_id'] ) ) {
					self::page( __( 'That page had expired', 'wp-easycart' ), '<p>' . esc_html__( 'Go back to the app and connect again.', 'wp-easycart' ) . '</p>' );
				}
				if ( empty( $_POST['wpec_allow'] ) ) {
					self::back_to_app( $req, array( 'error' => 'access_denied' ) );
				}
				$code = wp_generate_password( 48, false );
				set_transient(
					'wpec_oauth_code_' . hash( 'sha256', $code ),
					array(
						'client_id'    => $req['client_id'],
						'client'       => $req['client'],
						'user'         => get_current_user_id(),
						'redirect_uri' => $req['redirect_uri'],
						'challenge'    => $req['challenge'],
						'resource'     => self::resource(),
						'scope'        => $req['scope'],
					),
					self::CODE_SECONDS
				);
				self::back_to_app( $req, array( 'code' => $code ) );
			}
			self::consent( $req, $in );
		}

		/**
		 * The consent page's own address with its parameters ( to come back after signing in as someone else ).
		 *
		 * @param array $in Request.
		 * @return string
		 */
		private static function current_url( $in ) {
			$keep = array();
			foreach ( array( 'response_type', 'client_id', 'redirect_uri', 'state', 'code_challenge', 'code_challenge_method', 'resource', 'scope' ) as $key ) {
				if ( isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) ) {
					$keep[ $key ] = (string) wp_unslash( $in[ $key ] );
				}
			}
			return add_query_arg( array_map( 'rawurlencode', $keep ), self::authorize_url() );
		}

		/**
		 * Print the consent page.
		 *
		 * @param array $req authorize_request().
		 * @param array $in  The request.
		 */
		private static function consent( $req, $in ) {
			$user    = wp_get_current_user();
			$host    = wp_parse_url( $req['redirect_uri'], PHP_URL_HOST );
			$changes = wp_easycart_abilities::changes_on();
			ob_start();
			?>
			<p class="wpec-oauth-lead">
				<?php
				// 6.0.7: the app names itself, so the page also says where it lives ( the MCP authorization spec asks the consent
				// screen to name it ): "ChatGPT ( chatgpt.com )".
				$named = $req['client']['name'];
				if ( is_string( $host ) && '' !== $host && false === stripos( $named, $host ) ) {
					$named .= ' ( ' . $host . ' )';
				}
				/* translators: 1: app name and its address, 2: store name */
				echo wp_kses( sprintf( __( '<strong>%1$s</strong> wants to use WP EasyCart on <strong>%2$s</strong>.', 'wp-easycart' ), esc_html( $named ), esc_html( get_bloginfo( 'name' ) ) ), array( 'strong' => array() ) );
				?>
			</p>
			<p class="wpec-oauth-user">
				<?php
				/* translators: 1: user's name, 2: email */
				echo esc_html( sprintf( __( 'It will act as %1$s ( %2$s ), with what that user may do in WP EasyCart.', 'wp-easycart' ), $user->display_name, $user->user_email ) );
				?>
				<a href="<?php echo esc_url( wp_logout_url( self::current_url( $in ) ) ); ?>"><?php esc_html_e( 'Not you?', 'wp-easycart' ); ?></a>
			</p>
			<ul class="wpec-oauth-list">
				<li><?php esc_html_e( 'See where setup stands, settings, products, orders, sales and help articles.', 'wp-easycart' ); ?></li>
				<?php if ( $changes ) : ?>
					<li><?php esc_html_e( 'Make changes you ask for: settings, tax and shipping, draft products and offers, tracking. Each one is listed in Recent changes, most with Undo.', 'wp-easycart' ); ?></li>
				<?php else : ?>
					<li><?php esc_html_e( 'Not make changes: the store has "Let AI assistants make changes" switched off.', 'wp-easycart' ); ?></li>
				<?php endif; ?>
				<li><?php esc_html_e( 'Never take payments, refund, delete or change payment settings: those stay with you.', 'wp-easycart' ); ?></li>
			</ul>
			<form method="post" action="<?php echo esc_url( self::authorize_url() ); ?>">
				<?php
				wp_nonce_field( 'wp-easycart-oauth-' . $req['client_id'] );
				foreach ( array( 'response_type', 'client_id', 'redirect_uri', 'state', 'code_challenge', 'code_challenge_method', 'resource', 'scope' ) as $key ) {
					if ( isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) ) {
						echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( wp_unslash( (string) $in[ $key ] ) ) . '">';
					}
				}
				?>
				<div class="wpec-oauth-buttons">
					<button type="submit" name="wpec_allow" value="1" class="wpec-oauth-allow"><?php esc_html_e( 'Allow', 'wp-easycart' ); ?></button>
					<button type="submit" name="wpec_deny" value="1" class="wpec-oauth-deny"><?php esc_html_e( 'Cancel', 'wp-easycart' ); ?></button>
				</div>
				<p class="wpec-oauth-note">
					<?php
					/* translators: %s: the app's address */
					echo esc_html( sprintf( __( 'You will go back to %s. You can disconnect the app at any time in WP EasyCart › Settings › AI assistants.', 'wp-easycart' ), $host ) );
					?>
				</p>
			</form>
			<?php
			/* translators: %s: app name */
			self::page( sprintf( __( 'Connect %s', 'wp-easycart' ), $req['client']['name'] ), ob_get_clean(), false );
		}

		/**
		 * Print a page and stop.
		 *
		 * @param string $title Title.
		 * @param string $body  Escaped HTML.
		 * @param bool   $error An error page.
		 */
		private static function page( $title, $body, $error = true ) {
			nocache_headers();
			header( 'X-Frame-Options: DENY' );
			header( "Content-Security-Policy: frame-ancestors 'none'" );
			status_header( $error ? 400 : 200 );
			?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $title ); ?></title>
<style>
body{margin:0;background:#f0f0f1;color:#1d2327;font:15px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}
.wpec-oauth{max-width:440px;margin:8vh auto;padding:0 16px}
.wpec-oauth-card{background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:28px 28px 22px;box-shadow:0 1px 3px rgba(0,0,0,.06)}
.wpec-oauth h1{font-size:20px;line-height:1.3;margin:0 0 14px}
.wpec-oauth-list{margin:14px 0;padding-left:20px}.wpec-oauth-list li{margin:6px 0}
.wpec-oauth-user{color:#50575e;font-size:14px}.wpec-oauth a{color:#2271b1}
.wpec-oauth-buttons{display:flex;gap:10px;margin:20px 0 12px}
.wpec-oauth button{font:inherit;font-weight:600;border-radius:8px;padding:10px 18px;cursor:pointer;min-height:44px}
.wpec-oauth-allow{background:#2271b1;border:1px solid #2271b1;color:#fff;flex:1}
.wpec-oauth-deny{background:#fff;border:1px solid #8c8f94;color:#1d2327}
.wpec-oauth button:focus-visible{outline:2px solid #2271b1;outline-offset:2px}
.wpec-oauth-note{color:#50575e;font-size:13px;margin:0}
.wpec-oauth-site{color:#50575e;font-size:13px;text-align:center;margin:14px 0 0}
</style>
</head>
<body>
<main class="wpec-oauth">
	<div class="wpec-oauth-card">
		<h1><?php echo esc_html( $title ); ?></h1>
			<?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it was built. ?>
	</div>
	<p class="wpec-oauth-site"><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?> · WP EasyCart</p>
</main>
</body>
</html>
			<?php
			exit;
		}

		/* ---- Tokens ---- */

		/** Every sign-in. */
		public static function grants() {
			$grants = get_option( self::GRANTS, array() );
			return is_array( $grants ) ? $grants : array();
		}

		/**
		 * Run a change of the stored apps or sign-ins under a lock ( a refresh token or a code is used once ).
		 *
		 * @param callable $change Change; it is passed whether the lock was taken.
		 * @return mixed
		 */
		private static function with_lock( $change ) {
			global $wpdb;
			$locked = (bool) $wpdb->get_var( "SELECT GET_LOCK( 'wpec_oauth', 5 )" );
			wp_cache_delete( self::GRANTS, 'options' );
			wp_cache_delete( self::CLIENTS, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			try {
				$out = call_user_func( $change, $locked );
			} finally {
				if ( $locked ) {
					$wpdb->query( "SELECT RELEASE_LOCK( 'wpec_oauth' )" );
				}
			}
			return $out;
		}

		/**
		 * Take an authorization code: read and delete it under the lock, so two token requests sent at once with one code can't
		 * both use it ( RFC 6749 4.1.2: a code is used once ). Where the lock was not taken, only the request whose delete
		 * removed the code has it. A code is gone once presented, whatever comes after ( a wrong app, verifier or address ).
		 *
		 * @param string $code The code the app sent.
		 * @return array|false The code's details, or false when it is unknown, used or expired.
		 */
		private static function take_code( $code ) {
			if ( '' === (string) $code ) {
				return false;
			}
			$key = 'wpec_oauth_code_' . hash( 'sha256', (string) $code );
			return self::with_lock(
				function ( $locked ) use ( $key ) {
					if ( ! wp_using_ext_object_cache() ) {
						/* Read the database as it is now, never a copy this request kept ( transients are options here ). */
						wp_cache_delete( '_transient_' . $key, 'options' );
						wp_cache_delete( '_transient_timeout_' . $key, 'options' );
					}
					$found = get_transient( $key );
					$gone  = delete_transient( $key );
					return ( is_array( $found ) && ( $locked || $gone ) ) ? $found : false;
				}
			);
		}

		/**
		 * New tokens for a sign-in.
		 *
		 * @param array $grant Sign-in.
		 * @return array tokens ( access, refresh ), grant.
		 */
		private static function mint( $grant ) {
			$access = 'wpec_at_' . wp_generate_password( 48, false );
			if ( ! empty( $grant['seed'] ) ) {
				// 6.0.7: a sign-in that keeps its refresh token ( keeps_refresh() ) answers the same one every time, worked out
				// again from its seed and the site's salt, so only its hash is kept.
				$refresh                   = 'wpec_rt_' . substr( hash_hmac( 'sha256', (string) $grant['seed'], wp_salt( 'auth' ) ), 0, 48 );
				$grant['previous_refresh'] = '';
			} else {
				$refresh                   = 'wpec_rt_' . wp_generate_password( 48, false );
				$grant['previous_refresh'] = isset( $grant['refresh'] ) ? $grant['refresh'] : '';
			}
			$grant['access']          = hash( 'sha256', $access );
			$grant['access_expires']  = time() + self::ACCESS_SECONDS;
			$grant['refresh']         = hash( 'sha256', $refresh );
			$grant['refresh_expires'] = time() + self::REFRESH_SECONDS;
			$grant['used']            = time();
			return array(
				'grant'  => $grant,
				'tokens' => array(
					'access_token'  => $access,
					'token_type'    => 'Bearer',
					'expires_in'    => self::ACCESS_SECONDS,
					'refresh_token' => $refresh,
					'scope'         => isset( $grant['scope'] ) && '' !== (string) $grant['scope'] ? (string) $grant['scope'] : self::SCOPE,
				),
			);
		}

		/**
		 * 6.0.7: whether a sign-in keeps one refresh token for its life rather than a new one at every refresh. Google's apps ( the
		 * Gemini app, Gemini Enterprise ) keep the first refresh token they are given and send it again ( Google's guide for
		 * connected apps: "Do not rotate the refresh token" ), so a new one each time ended their sign-in an hour in, at the second
		 * refresh. Every other app gets a new one each time, and an old one used again ends the sign-in ( OAuth 2.1 4.3.1 ). Filter
		 * wp_easycart_oauth_keeps_refresh.
		 *
		 * @param string $redirect_uri Where the app's sign-in returned.
		 * @param array  $client       The app.
		 * @return bool
		 */
		public static function keeps_refresh( $redirect_uri, $client ) {
			$host  = strtolower( (string) wp_parse_url( (string) $redirect_uri, PHP_URL_HOST ) );
			$keeps = 'google.com' === $host || '.google.com' === substr( $host, -11 ) || '.googleusercontent.com' === substr( $host, -22 );
			/**
			 * Whether a sign-in keeps one refresh token for its life.
			 *
			 * @since 6.0.7
			 * @param bool   $keeps        Google's apps.
			 * @param string $redirect_uri Where the sign-in returned.
			 * @param array  $client       The app.
			 */
			return (bool) apply_filters( 'wp_easycart_oauth_keeps_refresh', $keeps, $redirect_uri, $client );
		}

		/**
		 * Sign-ins no longer of use, left out.
		 *
		 * @param array $grants Sign-ins.
		 * @return array
		 */
		public static function prune_grants( $grants ) {
			foreach ( $grants as $id => $grant ) {
				if ( (int) $grant['refresh_expires'] < time() || ! get_userdata( (int) $grant['user'] ) ) {
					unset( $grants[ $id ] );
				}
			}
			return $grants;
		}

		/**
		 * POST /oauth/token: authorization_code ( with the PKCE verifier ) or refresh_token.
		 *
		 * @param WP_REST_Request $request Request.
		 * @return WP_REST_Response
		 */
		public static function token( $request ) {
			if ( ! self::ready() ) {
				return self::error( 'temporarily_unavailable', 'Sign-in is switched off in this store.', 404 );
			}
			$p     = function ( $key ) use ( $request ) {
				$value = $request->get_param( $key );
				return is_scalar( $value ) ? trim( (string) $value ) : '';
			};
			$type  = $p( 'grant_type' );
			$found = null;
			/* 6.0.7: the app's client_id, from the request or an HTTP Basic header ( RFC 6749 2.3.1 ), and its secret where it has one. */
			$auth = self::client_auth( $request );
			if ( 'authorization_code' === $type ) {
				$code = self::take_code( $p( 'code' ) );
				if ( ! is_array( $code ) ) {
					return self::error( 'invalid_grant', 'The code is unknown, used or expired.' );
				}
				if ( $auth['id'] !== $code['client_id'] ) {
					return self::error( 'invalid_grant', 'The code was given to another app.' );
				}
				$refused = self::check_secret( $code['client_id'], $auth );
				if ( $refused ) {
					return $refused;
				}
				if ( '' !== $p( 'redirect_uri' ) && $p( 'redirect_uri' ) !== $code['redirect_uri'] ) {
					return self::error( 'invalid_grant', 'redirect_uri does not match.' );
				}
				$verifier = $p( 'code_verifier' );
				if ( '' === (string) $code['challenge'] ) {
					/* Only an app with a secret, which check_secret() has just checked, signs in without PKCE ( authorize_request() ). */
					$clients = self::clients();
					if ( empty( $clients[ $code['client_id'] ]['secret'] ) ) {
						return self::error( 'invalid_grant', 'This sign-in has no code_challenge.' );
					}
					if ( '' !== $verifier ) {
						return self::error( 'invalid_grant', 'This sign-in started without a code_challenge.' );
					}
				} elseif ( ! preg_match( '/^[A-Za-z0-9\-._~]{43,128}$/', $verifier ) || ! hash_equals( $code['challenge'], rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ) ) ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE S256 ( RFC 7636 ).
					return self::error( 'invalid_grant', 'The code_verifier does not match.' );
				}
				if ( '' !== $p( 'resource' ) && untrailingslashit( $p( 'resource' ) ) !== self::resource() ) {
					return self::error( 'invalid_target', 'This server signs in to its own MCP server only.' );
				}
				$client_id = $code['client_id'];
				$out       = self::with_lock(
					function () use ( $code, $client_id ) {
						$grants = wp_easycart_oauth::prune_grants( wp_easycart_oauth::grants() );
						foreach ( $grants as $id => $grant ) {
							if ( $grant['client'] === $client_id && (int) $grant['user'] === (int) $code['user'] ) {
								unset( $grants[ $id ] ); /* a new sign-in of the same app replaces the old one */
							}
						}
						$id    = substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 16 );
						$grant = array(
							'user'     => (int) $code['user'],
							'client'   => $client_id,
							'name'     => $code['client']['name'],
							'kind'     => $code['client']['kind'],
							'resource' => $code['resource'],
							'created'  => time(),
							/* 6.0.7: where the app lives, to tell the apps apart on the settings page ( its name is its own word ). */
							'via'      => strtolower( (string) wp_parse_url( (string) $code['redirect_uri'], PHP_URL_HOST ) ),
							'scope'    => isset( $code['scope'] ) ? (string) $code['scope'] : wp_easycart_oauth::SCOPE,
						);
						if ( wp_easycart_oauth::keeps_refresh( $code['redirect_uri'], $code['client'] ) ) {
							$grant['seed'] = wp_generate_password( 32, false );
						}
						$minted        = wp_easycart_oauth::mint_public( $grant );
						$grants[ $id ] = $minted['grant'];
						update_option( wp_easycart_oauth::GRANTS, $grants, false );
						$clients = wp_easycart_oauth::clients();
						if ( isset( $clients[ $client_id ] ) ) {
							$clients[ $client_id ]['used'] = time();
							update_option( wp_easycart_oauth::CLIENTS, $clients, false );
						}
						return $minted['tokens'];
					}
				);
				return self::json( $out );
			}
			if ( 'refresh_token' === $type ) {
				$hash = hash( 'sha256', $p( 'refresh_token' ) );
				$cid  = $auth['id'];
				$out  = self::with_lock(
					function () use ( $hash, $cid, $auth ) {
						$grants = wp_easycart_oauth::grants();
						foreach ( $grants as $id => $grant ) {
							if ( '' !== (string) $grant['previous_refresh'] && hash_equals( (string) $grant['previous_refresh'], $hash ) ) {
								/* An old refresh token used again: someone else may hold it. The sign-in ends. */
								unset( $grants[ $id ] );
								update_option( wp_easycart_oauth::GRANTS, $grants, false );
								return null;
							}
							if ( hash_equals( (string) $grant['refresh'], $hash ) ) {
								if ( (int) $grant['refresh_expires'] < time() || ( '' !== $cid && $cid !== $grant['client'] ) ) {
									return null;
								}
								/* 6.0.7: an app with a secret proves it on every refresh too. */
								$refused = wp_easycart_oauth::check_secret_public( $grant['client'], $auth );
								if ( $refused ) {
									return $refused;
								}
								$minted        = wp_easycart_oauth::mint_public( $grant );
								$grants[ $id ] = $minted['grant'];
								update_option( wp_easycart_oauth::GRANTS, $grants, false );
								/* The app stays known KEEP_USED_DAYS after its last refresh ( prune_clients() ). */
								$clients = wp_easycart_oauth::clients();
								if ( isset( $clients[ $grant['client'] ] ) && (int) $clients[ $grant['client'] ]['used'] < time() - DAY_IN_SECONDS ) {
									$clients[ $grant['client'] ]['used'] = time();
									update_option( wp_easycart_oauth::CLIENTS, $clients, false );
								}
								return $minted['tokens'];
							}
						}
						return null;
					}
				);
				if ( $out instanceof WP_REST_Response ) {
					return $out;
				}
				return is_array( $out ) ? self::json( $out ) : self::error( 'invalid_grant', 'The refresh token is unknown or expired. Connect the app again.' );
			}
			return self::error( 'unsupported_grant_type', 'authorization_code or refresh_token.' );
		}

		/**
		 * The same as mint(), for the lock's closures.
		 *
		 * @param array $grant Sign-in.
		 * @return array
		 */
		public static function mint_public( $grant ) {
			return self::mint( $grant );
		}

		/**
		 * 6.0.7: the app's client_id and secret on a token request: client_id / client_secret in the request ( client_secret_post, and
		 * every public app ), else an HTTP Basic header ( client_secret_basic, each part form-encoded: RFC 6749 2.3.1 ). The request's
		 * own client_id comes first: a site behind its host's password sends that password as Basic on every request.
		 *
		 * @param WP_REST_Request $request Request.
		 * @return array id, secret, how ( basic | post ).
		 */
		public static function client_auth( $request ) {
			$get   = function ( $key ) use ( $request ) {
				$value = $request->get_param( $key );
				return is_scalar( $value ) ? trim( (string) $value ) : '';
			};
			$out   = array(
				'id'     => $get( 'client_id' ),
				'secret' => $get( 'client_secret' ),
				'how'    => 'post',
			);
			$basic = array();
			$head  = (string) $request->get_header( 'authorization' );
			if ( '' === $head ) {
				$head = self::authorization_header();
			}
			if ( 0 === stripos( $head, 'basic ' ) ) {
				$pair = base64_decode( trim( substr( $head, 6 ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- HTTP Basic client authentication ( RFC 6749 2.3.1 ).
				if ( is_string( $pair ) && false !== strpos( $pair, ':' ) ) {
					list( $id, $secret ) = explode( ':', $pair, 2 );
					$basic               = array(
						'id'     => urldecode( $id ),
						'secret' => urldecode( $secret ),
					);
				}
			}
			if ( $basic && ( '' === $out['id'] || $basic['id'] === $out['id'] ) && '' === $out['secret'] ) {
				$out = array(
					'id'     => $basic['id'],
					'secret' => $basic['secret'],
					'how'    => 'basic',
				);
			}
			return $out;
		}

		/**
		 * An app with a secret ( it asked for one when it registered, or the store owner made it ) must send it: null when it did, or
		 * the error answer ( 401 invalid_client ). A public app needs none.
		 *
		 * @param string $client_id The app the code or sign-in belongs to.
		 * @param array  $auth      client_auth().
		 * @return WP_REST_Response|null
		 */
		private static function check_secret( $client_id, $auth ) {
			$clients = self::clients();
			if ( empty( $clients[ $client_id ]['secret'] ) ) {
				return null;
			}
			if ( $auth['id'] === $client_id && '' !== $auth['secret'] && hash_equals( (string) $clients[ $client_id ]['secret'], hash( 'sha256', $auth['secret'] ) ) ) {
				return null;
			}
			$response = self::error( 'invalid_client', 'The client secret is missing or wrong.', 401 );
			if ( 'basic' === $auth['how'] ) {
				$response->header( 'WWW-Authenticate', 'Basic realm="WP EasyCart"' );
			}
			return $response;
		}

		/**
		 * The same as check_secret(), for the lock's closures.
		 *
		 * @param string $client_id The app.
		 * @param array  $auth      client_auth().
		 * @return WP_REST_Response|null
		 */
		public static function check_secret_public( $client_id, $auth ) {
			return self::check_secret( $client_id, $auth );
		}

		/**
		 * 6.0.7: WordPress reads an HTTP Basic header on a REST request as an application password, and refuses the request when no
		 * user has that name ( an app's client_id ), before the token endpoint sees it. Not on the store's OAuth endpoints, where
		 * Basic carries an app's client_id and secret ( application_password_is_api_request ).
		 *
		 * @param bool $is_api A REST or XML-RPC request.
		 * @return bool
		 */
		public static function not_application_password( $is_api ) {
			if ( ! $is_api || ! isset( $_SERVER['REQUEST_URI'] ) ) {
				return $is_api;
			}
			$uri   = rawurldecode( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
			$route = '/' . wp_easycart_abilities::SERVER . '/v1/oauth/';
			$path  = (string) wp_parse_url( $uri, PHP_URL_PATH );
			return ( false === strpos( $path, $route ) && false === strpos( $uri, 'rest_route=' . $route ) );
		}

		/**
		 * POST /oauth/revoke ( RFC 7009 ): an access or refresh token ends its sign-in. Always 200.
		 *
		 * @param WP_REST_Request $request Request.
		 * @return WP_REST_Response
		 */
		public static function revoke( $request ) {
			$token = $request->get_param( 'token' );
			if ( is_scalar( $token ) && '' !== (string) $token ) {
				$hash = hash( 'sha256', (string) $token );
				self::with_lock(
					function () use ( $hash ) {
						$grants = wp_easycart_oauth::grants();
						foreach ( $grants as $id => $grant ) {
							if ( hash_equals( (string) $grant['access'], $hash ) || hash_equals( (string) $grant['refresh'], $hash ) ) {
								unset( $grants[ $id ] );
								update_option( wp_easycart_oauth::GRANTS, $grants, false );
								do_action( 'wp_easycart_oauth_revoked', $id, $grant );
							}
						}
					}
				);
			}
			return self::json( array() );
		}

		/**
		 * End a sign-in ( the settings' Disconnect ).
		 *
		 * @param string $grant_id Sign-in.
		 * @return bool
		 */
		public static function disconnect( $grant_id ) {
			return (bool) self::with_lock(
				function () use ( $grant_id ) {
					$grants = wp_easycart_oauth::grants();
					if ( ! isset( $grants[ $grant_id ] ) ) {
						return false;
					}
					$grant = $grants[ $grant_id ];
					unset( $grants[ $grant_id ] );
					update_option( wp_easycart_oauth::GRANTS, $grants, false );
					/**
					 * An app's sign-in to the store's MCP server ended.
					 *
					 * @since 6.0.7
					 * @param string $grant_id Sign-in.
					 * @param array  $grant    It.
					 */
					do_action( 'wp_easycart_oauth_revoked', $grant_id, $grant );
					return true;
				}
			);
		}

		/** Disconnect from the settings ( admin-post wp_easycart_oauth_disconnect, Settings › AI assistants ). */
		public static function admin_disconnect() {
			$grant = isset( $_GET['grant'] ) ? sanitize_key( wp_unslash( $_GET['grant'] ) ) : '';
			check_admin_referer( 'wp-easycart-oauth-disconnect-' . $grant );
			$grants = self::grants();
			$own    = isset( $grants[ $grant ] ) && get_current_user_id() === (int) $grants[ $grant ]['user'];
			if ( ! current_user_can( 'manage_options' ) && ! $own ) {
				wp_die( esc_html__( 'You can’t disconnect that app.', 'wp-easycart' ), '', array( 'response' => 403 ) );
			}
			self::disconnect( $grant );
			wp_safe_redirect( add_query_arg( 'ec_ai_disconnected', '1', wp_easycart_abilities::settings_url() ) );
			exit;
		}

		/* ---- Bearer tokens on the MCP server ---- */

		/** This request is for the MCP server's route. */
		private static function mcp_request() {
			$uri   = isset( $_SERVER['REQUEST_URI'] ) ? rawurldecode( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) : '';
			$route = '/' . wp_easycart_abilities::SERVER . '/mcp';
			$path  = (string) wp_parse_url( self::resource(), PHP_URL_PATH );
			return ( '' !== $path && 0 === strpos( (string) wp_parse_url( $uri, PHP_URL_PATH ), $path ) ) || false !== strpos( $uri, 'rest_route=' . $route );
		}

		/** The request's Authorization header. */
		private static function authorization_header() {
			foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $key ) {
				if ( ! empty( $_SERVER[ $key ] ) ) {
					return trim( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) );
				}
			}
			if ( function_exists( 'getallheaders' ) ) {
				foreach ( (array) getallheaders() as $name => $value ) {
					if ( 'authorization' === strtolower( $name ) ) {
						return trim( sanitize_text_field( (string) $value ) );
					}
				}
			}
			return '';
		}

		/**
		 * Sign in the user of a valid Bearer token, on the MCP server's route only ( determine_current_user 25, after
		 * application passwords ).
		 *
		 * @param int|false $user_id User so far.
		 * @return int|false
		 */
		public static function bearer_user( $user_id ) {
			if ( $user_id || ! self::mcp_request() ) {
				return $user_id;
			}
			$header = self::authorization_header();
			if ( 0 !== stripos( $header, 'bearer ' ) ) {
				return $user_id;
			}
			self::$bearer_sent = true;
			if ( ! self::ready() ) {
				self::$bearer_error = 'invalid_token';
				return $user_id;
			}
			$hash = hash( 'sha256', trim( substr( $header, 7 ) ) );
			foreach ( self::grants() as $id => $grant ) {
				if ( ! hash_equals( (string) $grant['access'], $hash ) ) {
					continue;
				}
				if ( (int) $grant['access_expires'] < time() || self::resource() !== $grant['resource'] ) {
					break;
				}
				if ( (int) $grant['used'] < time() - 10 * MINUTE_IN_SECONDS ) {
					self::with_lock(
						function () use ( $id ) {
							$grants = wp_easycart_oauth::grants();
							if ( isset( $grants[ $id ] ) ) {
								$grants[ $id ]['used'] = time();
								update_option( wp_easycart_oauth::GRANTS, $grants, false );
							}
						}
					);
				}
				return (int) $grant['user'];
			}
			self::$bearer_error = 'invalid_token';
			return $user_id;
		}

		/**
		 * A 401 from the MCP server names where to sign in ( rest_post_dispatch ): WWW-Authenticate with the protected
		 * resource metadata, as the MCP authorization spec asks.
		 *
		 * @param WP_HTTP_Response $result  Response.
		 * @param WP_REST_Server   $server  Server.
		 * @param WP_REST_Request  $request Request.
		 * @return WP_HTTP_Response
		 */
		public static function challenge( $result, $server, $request ) {
			if ( ! ( $result instanceof WP_HTTP_Response ) || 401 !== (int) $result->get_status() || 0 !== strpos( (string) $request->get_route(), '/' . wp_easycart_abilities::SERVER . '/mcp' ) || ! self::ready() ) {
				return $result;
			}
			$value = 'Bearer resource_metadata="' . self::resource_metadata_url() . '", scope="' . self::SCOPE . '"';
			if ( self::$bearer_sent && '' !== self::$bearer_error ) {
				$value .= ', error="' . self::$bearer_error . '", error_description="The access token is unknown or expired"';
			}
			$result->header( 'WWW-Authenticate', $value );
			return $result;
		}

		/* ---- For the settings ---- */

		/**
		 * The apps signed in, newest first, for one user or ( null ) everyone.
		 *
		 * @param int|null $user_id User.
		 * @return array grant id => name, user, created, used, kind.
		 */
		public static function connected( $user_id = null ) {
			$out     = array();
			$clients = null;
			foreach ( self::prune_grants( self::grants() ) as $id => $grant ) {
				if ( null === $user_id || (int) $grant['user'] === (int) $user_id ) {
					$via = isset( $grant['via'] ) ? (string) $grant['via'] : '';
					if ( '' === $via ) {
						/* A sign-in from before 6.0.7: the app's own address, or the first it returns to. */
						$clients = null === $clients ? self::clients() : $clients;
						$client  = isset( $clients[ $grant['client'] ] ) ? $clients[ $grant['client'] ] : null;
						$via     = strtolower( (string) wp_parse_url( $client && ! empty( $client['redirect_uris'][0] ) ? $client['redirect_uris'][0] : (string) $grant['client'], PHP_URL_HOST ) );
					}
					$out[ $id ] = array(
						'name'      => (string) $grant['name'],
						'user'      => (int) $grant['user'],
						'created'   => (int) $grant['created'],
						'used'      => (int) $grant['used'],
						'kind'      => (string) $grant['kind'],
						'via'       => $via,
						'assistant' => self::assistant_of( (string) $grant['name'], $via, (string) $grant['client'] ),
					);
				}
			}
			uasort(
				$out,
				function ( $a, $b ) {
					return $b['used'] - $a['used'];
				}
			);
			return $out;
		}

		/**
		 * 6.0.7: which assistant a sign-in is, from where it returned ( an app's name is its own word ): claude | claude_code | chatgpt
		 * | gemini | gemini_cli | gemini_enterprise, or '' for another app.
		 *
		 * @param string $name      The app's name.
		 * @param string $host      Where its sign-in returned.
		 * @param string $client_id Its client_id ( an address for an app with a published identity ).
		 * @return string
		 */
		public static function assistant_of( $name, $host, $client_id = '' ) {
			$host   = strtolower( trim( (string) $host, '[]' ) );
			$name   = strtolower( (string) $name );
			$id     = strtolower( (string) $client_id );
			$ends   = function ( $domain ) use ( $host ) {
				return $domain === $host || '.' . $domain === substr( $host, -( strlen( $domain ) + 1 ) );
			};
			$claude = false !== strpos( $id, 'claude-code' ) || false !== strpos( $name, 'claude code' );
			if ( $ends( 'claude.ai' ) || $ends( 'claude.com' ) || $ends( 'anthropic.com' ) ) {
				return $claude ? 'claude_code' : 'claude';
			}
			if ( $ends( 'chatgpt.com' ) || $ends( 'openai.com' ) ) {
				return 'chatgpt';
			}
			if ( 'vertexaisearch.cloud.google.com' === $host || false !== strpos( $name, 'gemini enterprise' ) ) {
				return 'gemini_enterprise';
			}
			if ( $ends( 'googleusercontent.com' ) || $ends( 'google.com' ) ) {
				return 'gemini';
			}
			if ( '' === $host || self::loopback( $host ) ) {
				/* An app on this computer names itself. */
				if ( $claude || false !== strpos( $name, 'claude' ) ) {
					return 'claude_code';
				}
				if ( false !== strpos( $name, 'gemini' ) ) {
					return 'gemini_cli';
				}
			}
			return '';
		}

		/**
		 * An assistant's name ( assistant_of() ).
		 *
		 * @param string $key Assistant.
		 * @return string
		 */
		public static function assistant_label( $key ) {
			$labels = array(
				'claude'            => 'Claude',
				'claude_code'       => 'Claude Code',
				'chatgpt'           => 'ChatGPT',
				'gemini'            => 'Gemini',
				'gemini_cli'        => 'Gemini CLI',
				'gemini_enterprise' => 'Gemini Enterprise',
			);
			return isset( $labels[ $key ] ) ? $labels[ $key ] : '';
		}

		/** The visitor's address ( for the registration limit ). */
		private static function client_ip() {
			return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		}
	}

endif;
