<?php
/**
 * Features a store turns on ( 6.0.8, Matt: "most people will not need bookings" ).
 *
 * Some features are for a few kinds of stores only. They stay out of the admin until a store wants them: the Settings home's More
 * features lists them, each with its switch, and the places a merchant shows they want one offer it too ( the product builder, the
 * admin search ). Bookings are the first: wp_easycart_bookings::enabled() decides; the switch is ec_option_bookings_enabled, and a
 * store that sells booking products or has bookings to come keeps them on ( wp_easycart_bookings::in_use() ).
 *
 * @package WP EasyCart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'ecv2_features_guard' ) ) {
	/**
	 * Turning a feature on or off: who may, and the request's nonce.
	 *
	 * @since 6.0.8
	 */
	function ecv2_features_guard() {
		if ( ! wp_easycart_admin_features::can() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
		}
		check_ajax_referer( wp_easycart_admin_features::NONCE, 'nonce' );
	}
}

if ( ! class_exists( 'wp_easycart_admin_features' ) ) :

	/**
	 * Features a store turns on, and the Settings home's More features.
	 */
	class wp_easycart_admin_features {

		/** The nonce of the switch's request. */
		const NONCE = 'wp-easycart-ecv2-features';

		/** Settings pages that belong to a feature ( page slug => feature ): left out of the settings menu and the search while it is off. */
		const PAGES = array( 'bookings' => 'bookings' );

		/** Sections of settings pages that belong to a feature ( page => section => feature ). */
		const SECTIONS = array( 'documents' => array( 'booking-emails' => 'bookings' ) );

		/**
		 * The switch's script: false, wanted ( a button was drawn ) or printed.
		 *
		 * @var bool|string
		 */
		private static $script = false;

		/**
		 * Hook in ( from admin/admin-init.php ).
		 */
		public static function init() {
			add_action( 'wp_ajax_ecv2_features_set', array( __CLASS__, 'ajax_set' ) );
			foreach ( array_keys( self::SECTIONS ) as $page ) {
				add_filter( 'wp_easycart_settings_page_' . $page, array( __CLASS__, 'page_sections' ), 50 );
			}
			add_filter( 'wp_easycart_admin_search_version_parts', array( __CLASS__, 'search_version' ) );
		}

		/**
		 * Who may turn a feature on or off: the people who change settings.
		 *
		 * @return bool
		 */
		public static function can() {
			return current_user_can( 'manage_options' ) || current_user_can( 'wpec_settings' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- EasyCart's own capability.
		}

		/**
		 * The features: key => title, text, icon ( an SVG path set ), plan ( '' | pro ), ready ( the database has it ), on, in_use,
		 * why ( why it can't be turned off ), url ( where it is set up ).
		 *
		 * @return array
		 */
		public static function features() {
			$out = array();
			if ( class_exists( 'wp_easycart_bookings' ) ) {
				$ready           = wp_easycart_bookings::ready();
				$out['bookings'] = array(
					'title'  => __( 'Bookings', 'wp-easycart' ),
					'text'   => __( 'Customers book a time, a place or a stay from your calendar: appointments, classes, rentals, rooms, tables, tours and event tickets.', 'wp-easycart' ),
					'icon'   => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="m9 15 2 2 4-4"/>',
					'plan'   => 'pro',
					'ready'  => $ready,
					'on'     => $ready && wp_easycart_bookings::enabled(),
					'in_use' => $ready && wp_easycart_bookings::in_use(),
					'why'    => $ready ? wp_easycart_bookings::in_use_text() : '',
					'url'    => admin_url( 'admin.php?page=wp-easycart-settings&subpage=bookings' ),
				);
			}
			/**
			 * Features a store turns on ( the Settings home's More features ).
			 *
			 * @since 6.0.8
			 * @param array $out key => title, text, icon, plan, ready, on, in_use, why, url.
			 */
			$out = apply_filters( 'wp_easycart_admin_features', $out );
			return is_array( $out ) ? $out : array();
		}

		/**
		 * A feature is on.
		 *
		 * @param string $key Feature.
		 * @return bool
		 */
		public static function on( $key ) {
			if ( 'bookings' === $key ) {
				return class_exists( 'wp_easycart_bookings' ) && wp_easycart_bookings::enabled();
			}
			$features = self::features();
			return isset( $features[ $key ] ) && ! empty( $features[ $key ]['on'] );
		}

		/**
		 * A settings page waits for a feature that is off ( the settings menu and the admin search leave it out; its own address
		 * still opens, with the switch ).
		 *
		 * @param string $slug Page slug.
		 * @return bool
		 */
		public static function page_off( $slug ) {
			return isset( self::PAGES[ $slug ] ) && ! self::on( self::PAGES[ $slug ] );
		}

		/**
		 * Settings pages drop the sections of a feature that is off ( Settings › Documents' Booking emails ).
		 *
		 * @param array $page The declaration.
		 * @return array
		 */
		public static function page_sections( $page ) {
			if ( ! is_array( $page ) || empty( $page['slug'] ) || empty( $page['sections'] ) || ! isset( self::SECTIONS[ $page['slug'] ] ) ) {
				return $page;
			}
			foreach ( self::SECTIONS[ $page['slug'] ] as $section => $feature ) {
				if ( isset( $page['sections'][ $section ] ) && ! self::on( $feature ) ) {
					unset( $page['sections'][ $section ] );
				}
			}
			return $page;
		}

		/**
		 * The settings menu without the pages of features that are off ( the sidebar keeps the page being shown, so it is marked ).
		 *
		 * @param array       $nav  wp_easycart_admin_settings_home::navigation().
		 * @param string|null $here A page kept whatever its feature; null = the settings page being shown.
		 * @return array
		 */
		public static function nav( $nav, $here = null ) {
			if ( null === $here ) {
				$here = isset( $_GET['page'], $_GET['subpage'] ) && 'wp-easycart-settings' === $_GET['page'] ? sanitize_key( wp_unslash( $_GET['subpage'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: the page being shown.
			}
			foreach ( (array) $nav as $group => $entry ) {
				if ( empty( $entry['pages'] ) || ! is_array( $entry['pages'] ) ) {
					continue;
				}
				foreach ( array_keys( $entry['pages'] ) as $slug ) {
					if ( $slug !== $here && self::page_off( (string) $slug ) ) {
						unset( $nav[ $group ]['pages'][ $slug ] );
					}
				}
				if ( ! $nav[ $group ]['pages'] ) {
					unset( $nav[ $group ] );
				}
			}
			return $nav;
		}

		/**
		 * The admin search's index changes when a feature is turned on or off.
		 *
		 * @param array $parts Version parts.
		 * @return array
		 */
		public static function search_version( $parts ) {
			$parts[] = 'features:' . ( self::on( 'bookings' ) ? 'b' : '' );
			return $parts;
		}

		/**
		 * Turn a feature on or off.
		 *
		 * @param string $key  Feature.
		 * @param bool   $on   On.
		 * @param string $from Where ( home, settings, builder, bookings ).
		 * @return true|WP_Error
		 */
		public static function set( $key, $on, $from = 'settings' ) {
			if ( 'bookings' === $key && class_exists( 'wp_easycart_bookings' ) ) {
				$done = wp_easycart_bookings::set_enabled( $on, $from );
			} else {
				/**
				 * Turn on or off a feature another plugin added ( true or WP_Error ).
				 *
				 * @since 6.0.8
				 * @param true|WP_Error $done Refused until something answers.
				 * @param string        $key  Feature.
				 * @param bool          $on   On.
				 * @param string        $from Where.
				 */
				$done = apply_filters( 'wp_easycart_admin_feature_set', new WP_Error( 'wp_easycart_feature_unknown', __( 'That feature is not here.', 'wp-easycart' ) ), $key, (bool) $on, $from );
			}
			return $done;
		}

		/**
		 * AJAX ecv2_features_set: feature, on, from. Answers the message, where to go next, the row drawn again, and for the product
		 * builder its bookings facts.
		 */
		public static function ajax_set() {
			ecv2_features_guard();
			$key  = isset( $_POST['feature'] ) ? sanitize_key( wp_unslash( $_POST['feature'] ) ) : '';
			$on   = ! empty( $_POST['on'] ) && '0' !== (string) sanitize_text_field( wp_unslash( $_POST['on'] ) );
			$from = isset( $_POST['from'] ) ? sanitize_key( wp_unslash( $_POST['from'] ) ) : 'settings';
			$done = self::set( $key, $on, $from );
			if ( is_wp_error( $done ) ) {
				wp_send_json_error(
					array(
						'message' => $done->get_error_message(),
						'code'    => $done->get_error_code(),
					)
				);
			}
			$features = self::features();
			$out      = array(
				/* translators: %s: a feature, such as Bookings. */
				'message' => sprintf( $on ? __( '%s are on.', 'wp-easycart' ) : __( '%s are off.', 'wp-easycart' ), isset( $features[ $key ]['title'] ) ? $features[ $key ]['title'] : $key ),
				'on'      => $on,
				'goto'    => ( $on && 'home' === $from && isset( $features[ $key ]['url'] ) ) ? $features[ $key ]['url'] : '',
				'html'    => isset( $features[ $key ] ) ? self::row_html( $key, $features[ $key ] ) : '',
			);
			if ( 'bookings' === $key && class_exists( 'wp_easycart_admin_product_builder' ) && method_exists( 'wp_easycart_admin_product_builder', 'bookings_data' ) ) {
				$out['bookings'] = wp_easycart_admin_product_builder::bookings_data( true );
			}
			wp_send_json_success( $out );
		}

		/* ---------------------------------------------------------------- The Settings home's More features */

		/**
		 * More features, on the Settings home under Grow ( only for people who change settings ).
		 */
		public static function print_section() {
			$features = array_filter(
				self::features(),
				function ( $feature ) {
					return ! empty( $feature['ready'] );
				}
			);
			if ( ! $features || ! self::can() ) {
				return;
			}
			?>
		<section class="ecsu-features" id="ecsu_features" aria-labelledby="ecsu_features_title">
			<div class="ecsu-section-head">
				<h2 id="ecsu_features_title"><?php esc_html_e( 'More features', 'wp-easycart' ); ?></h2>
				<span><?php esc_html_e( 'For some stores only. Turn one on and it joins your menus.', 'wp-easycart' ); ?></span>
			</div>
			<ul class="ecsu-worth-list ecsu-feature-list">
				<?php
				foreach ( $features as $key => $feature ) {
					echo self::row_html( $key, $feature ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
				}
				?>
			</ul>
		</section>
			<?php
			self::print_script();
		}

		/**
		 * One feature's row: its icon, name, plan, what it does, and On with Set up / Turn off, or Turn on.
		 *
		 * @param string $key     Feature.
		 * @param array  $feature A features() entry.
		 * @return string
		 */
		public static function row_html( $key, $feature ) {
			$on   = ! empty( $feature['on'] );
			$plan = '';
			if ( ! empty( $feature['plan'] ) && class_exists( 'wp_easycart_admin_edition' ) && 'free' === wp_easycart_admin_edition::tier() ) {
				$plan = ' <span class="ecsu-plan">' . esc_html( wp_easycart_admin_edition::badge( (string) $feature['plan'] ) ) . '</span>';
			}
			$h  = '<li class="ecsu-worth-item ecsu-feature' . ( $on ? ' is-on' : '' ) . '" id="ecsu_feature_' . esc_attr( $key ) . '" data-feature="' . esc_attr( $key ) . '">';
			$h .= '<span class="ecsu-feature-ico" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . wp_kses( (string) $feature['icon'], self::svg_tags() ) . '</svg></span>';
			$h .= '<span class="ecsu-worth-text"><b>' . esc_html( $feature['title'] ) . $plan;
			if ( $on ) {
				$h .= ' <span class="ecsu-feature-state">' . esc_html__( 'On', 'wp-easycart' ) . '</span>';
			}
			$h .= '</b><span>' . esc_html( $feature['text'] ) . '</span>';
			if ( $on && ! empty( $feature['in_use'] ) && '' !== (string) $feature['why'] ) {
				$h .= '<span class="ecsu-feature-why">' . esc_html( $feature['why'] ) . '</span>';
			}
			$h .= '</span><span class="ecsu-worth-actions">';
			if ( $on ) {
				$h .= '<a class="ecv2-btn" href="' . esc_url( $feature['url'] ) . '">' . esc_html__( 'Settings', 'wp-easycart' ) . '</a>';
				if ( empty( $feature['in_use'] ) ) {
					/* translators: %s: a feature, such as Bookings. */
					$h .= self::switch_button( $key, false, 'home', __( 'Turn off', 'wp-easycart' ), sprintf( __( 'Turn off %s', 'wp-easycart' ), $feature['title'] ), 'ecv2-btn ecsu-btn-quiet' );
				}
			} else {
				/* translators: %s: a feature, such as Bookings. */
				$h .= self::switch_button( $key, true, 'home', __( 'Turn on', 'wp-easycart' ), sprintf( __( 'Turn on %s', 'wp-easycart' ), $feature['title'] ), 'ecv2-btn ecv2-btn-primary' );
			}
			$h .= '</span></li>';
			return $h;
		}

		/**
		 * A Turn on / Turn off button ( print_script() sends it ).
		 *
		 * @param string $key   Feature.
		 * @param bool   $on    What it turns the feature to.
		 * @param string $from  Where it is ( home, settings, bookings ).
		 * @param string $words Its words.
		 * @param string $label Its name for screen readers ( '' = its words ).
		 * @param string $classes Its classes.
		 * @return string
		 */
		public static function switch_button( $key, $on, $from, $words, $label = '', $classes = 'ecv2-btn ecv2-btn-primary' ) {
			self::$script = self::$script ? self::$script : 'wanted';
			return '<button type="button" class="' . esc_attr( $classes ) . '" data-ecft-feature="' . esc_attr( $key ) . '" data-ecft-on="' . ( $on ? '1' : '0' ) . '" data-ecft-from="' . esc_attr( $from ) . '" data-ecft-nonce="' . esc_attr( wp_create_nonce( self::NONCE ) ) . '"' . ( '' !== $label && $label !== $words ? ' aria-label="' . esc_attr( $label ) . '"' : '' ) . '>' . esc_html( $words ) . '</button>';
		}

		/**
		 * The buttons' script, once a page: posts the switch, then opens where the feature is set up, or draws the page again ( the
		 * EasyCart menu changes with the feature ). A refusal is said under the button.
		 */
		public static function print_script() {
			if ( 'printed' === self::$script ) {
				return;
			}
			self::$script = 'printed';
			$words        = array(
				'busy'   => __( 'Saving…', 'wp-easycart' ),
				'failed' => __( 'That did not save. Try again.', 'wp-easycart' ),
			);
			?>
<script>
( function() {
	if ( window.wpecFeatureSwitch ) {
		return;
	}
	window.wpecFeatureSwitch = true;
	var words = <?php echo wp_json_encode( $words ); ?>;
	var ajax = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
	document.addEventListener( 'click', function( e ) {
		var btn = e.target && e.target.closest ? e.target.closest( '[data-ecft-feature]' ) : null;
		if ( ! btn || btn.disabled ) {
			return;
		}
		e.preventDefault();
		var box = btn.parentNode, note = box.querySelector( '.ecft-note' ), old = btn.textContent;
		if ( note ) {
			note.parentNode.removeChild( note );
		}
		btn.disabled = true;
		btn.setAttribute( 'aria-busy', 'true' );
		btn.textContent = words.busy;
		var body = new window.FormData();
		body.append( 'action', 'ecv2_features_set' );
		body.append( 'nonce', btn.getAttribute( 'data-ecft-nonce' ) );
		body.append( 'feature', btn.getAttribute( 'data-ecft-feature' ) );
		body.append( 'on', btn.getAttribute( 'data-ecft-on' ) );
		body.append( 'from', btn.getAttribute( 'data-ecft-from' ) );
		var fail = function( message ) {
			btn.disabled = false;
			btn.removeAttribute( 'aria-busy' );
			btn.textContent = old;
			var p = document.createElement( 'span' );
			p.className = 'ecft-note';
			p.style.cssText = 'flex-basis:100%;display:block;margin-top:6px;color:#b91c1c;font-size:13px;font-weight:600;';
			p.setAttribute( 'role', 'alert' );
			p.textContent = message || words.failed;
			box.appendChild( p );
			btn.focus();
		};
		window.fetch( ajax, { method: 'POST', credentials: 'same-origin', body: body } ).then( function( r ) {
			return r.json();
		} ).then( function( r ) {
			if ( ! r || ! r.success ) {
				fail( r && r.data && r.data.message );
				return;
			}
			if ( r.data && r.data.goto ) {
				window.location.href = r.data.goto;
			} else {
				window.location.reload();
			}
		} ).catch( function() {
			fail( '' );
		} );
	} );
}() );
</script>
			<?php
		}

		/**
		 * Print the script at the foot of a page that drew a switch button outside the Settings home.
		 */
		public static function footer() {
			if ( 'wanted' === self::$script ) {
				self::print_script();
			}
		}

		/**
		 * The SVG tags a feature's icon may use.
		 *
		 * @return array
		 */
		private static function svg_tags() {
			$attrs = array(
				'd'      => true,
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
				'cx'     => true,
				'cy'     => true,
				'r'      => true,
				'points' => true,
			);
			return array(
				'path'     => $attrs,
				'rect'     => $attrs,
				'circle'   => $attrs,
				'polyline' => $attrs,
				'line'     => array(
					'x1' => true,
					'y1' => true,
					'x2' => true,
					'y2' => true,
				),
			);
		}
	}

	wp_easycart_admin_features::init();
	add_action( 'admin_footer', array( 'wp_easycart_admin_features', 'footer' ) );

endif;
