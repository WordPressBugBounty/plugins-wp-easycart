<?php
class ec_category {
	protected $mysqli;

	public $options;

	public $account_page;
	public $cart_page;
	public $store_page;
	public $permalink_divider;

	function __construct( $category ) {
		$this->options = $category;

		$accountpageid = apply_filters( 'wp_easycart_account_page_id', get_option( 'ec_option_accountpage' ) );
		$cartpageid = get_option( 'ec_option_cartpage' );
		$storepageid = get_option( 'ec_option_storepage' );

		if ( function_exists( 'icl_object_id' ) ) {
			$accountpageid = icl_object_id( $accountpageid, 'page', true, ICL_LANGUAGE_CODE );
			$cartpageid = icl_object_id( $cartpageid, 'page', true, ICL_LANGUAGE_CODE );
			$storepageid = icl_object_id( $storepageid, 'page', true, ICL_LANGUAGE_CODE );
		}

		$this->account_page = get_permalink( $accountpageid );
		$this->cart_page = get_permalink( $cartpageid );
		$this->store_page = get_permalink( $storepageid );

		if ( class_exists( 'WordPressHTTPS' ) && isset( $_SERVER['HTTPS'] ) ) {
			$https_class = new WordPressHTTPS();
			$this->account_page = $https_class->makeUrlHttps( $this->account_page );
			$this->cart_page = $https_class->makeUrlHttps( $this->cart_page );
			$this->store_page = $https_class->makeUrlHttps( $this->store_page );
		}

		if ( substr_count( $this->store_page, '?' ) ) {
			$this->permalink_divider = '&';
		} else {
			$this->permalink_divider = '?';
		}
	}

	public function display_category() {
		if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_category.php' ) ) {
			include( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option('ec_option_base_layout') . '/ec_category.php' );
		} else {
			include( EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option('ec_option_latest_layout') . '/ec_category.php' );
		}
	}

	/**
	 * The category's picture: a web address as saved, a file in products/categories, else the store's default product picture,
	 * else the theme's "image not found" picture.
	 *
	 * 6.0.8: ec_category.image is a nullable text column ( NULL for a category saved without a picture ), and substr() on NULL is
	 * deprecated from PHP 8.1, so it is read once as text. NULL, '' and a row without the column all mean no picture, as before.
	 *
	 * @return string
	 */
	public function get_image() {
		$image         = ( isset( $this->options->image ) ) ? (string) $this->options->image : '';
		$default_image = get_option( 'ec_option_product_image_default' );
		$test_src      = EC_PLUGIN_DATA_DIRECTORY . '/products/categories/' . $image;
		$test_src2     = EC_PLUGIN_DATA_DIRECTORY . '/design/theme/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg';
		if ( 'http://' === substr( $image, 0, 7 ) || 'https://' === substr( $image, 0, 8 ) ) {
			return $image;
		} elseif ( '' !== $image && file_exists( $test_src ) && ! is_dir( $test_src ) ) {
			return plugins_url( '/wp-easycart-data/products/categories/' . $image, EC_PLUGIN_DATA_DIRECTORY );
		} elseif ( $default_image ) {
			return $default_image;
		} elseif ( file_exists( $test_src2 ) ) {
			return plugins_url( '/wp-easycart-data/design/theme/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg', EC_PLUGIN_DATA_DIRECTORY );
		} else {
			return plugins_url( '/wp-easycart/design/theme/' . get_option( 'ec_option_latest_theme' ) . '/images/ec_image_not_found.jpg', EC_PLUGIN_DIRECTORY );
		}
	}

	public function get_category_link() {
		if ( ! get_option( 'ec_option_use_old_linking_style' ) && isset( $this->options ) && isset( $this->options->post_id ) && '0' != $this->options->post_id ) {
			return get_permalink( $this->options->post_id );
		} else {
			return $this->store_page . $this->permalink_divider . "group_id=" . $this->options->category_id;
		}
	}
}
