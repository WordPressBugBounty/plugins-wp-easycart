<?php
/**
 * WP EasyCart Admin — Store setup › Your storefront ( 6.0.7 ).
 *
 * Whether the store, cart and account pages are in place. Their design moves to the storefront designer in 6.1; until then the row
 * opens Settings › Design. A store page with a problem already has its red banner on the Settings home, so it is not also listed
 * under Worth a look.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_setup_storefront' ) && class_exists( 'wp_easycart_admin_setup_area' ) ) :

	class wp_easycart_admin_setup_storefront extends wp_easycart_admin_setup_area {

		public function slug() {
			return 'storefront';
		}

		public function title() {
			return __( 'Your storefront', 'wp-easycart' );
		}

		public function stage() {
			return 'storefront';
		}

		public function order() {
			return 10;
		}

		public function icon() {
			return 'store';
		}

		public function url() {
			return $this->settings_url( 'design' );
		}

		/**
		 * Store pages with a problem ( missing, unpublished, without their shortcode ).
		 *
		 * @return array
		 */
		private function problems() {
			return ( class_exists( 'wp_easycart_admin_settings_page_v2' ) && method_exists( 'wp_easycart_admin_settings_page_v2', 'store_pages_health' ) ) ? wp_easycart_admin_settings_page_v2::store_pages_health() : array();
		}

		public function summary() {
			$problems = $this->problems();
			return array(
				'status'   => $problems ? 'attention' : 'ready',
				'sentence' => $problems ? __( 'A store page needs attention before shoppers can reach it.', 'wp-easycart' ) : __( 'Your store, cart and account pages are in place. Colors, fonts and layout are in Design.', 'wp-easycart' ),
				'lines'    => array(),
				'action'   => array(
					'label' => __( 'Open Design', 'wp-easycart' ),
					'url'   => $this->url(),
				),
			);
		}
	}

endif;
