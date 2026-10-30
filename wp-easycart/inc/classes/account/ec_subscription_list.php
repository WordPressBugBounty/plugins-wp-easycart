<?php

class ec_subscription_list{
	
	private $mysqli;
	private $user;
	
	public $subscription_list;
	
	private $account_page;						// VARCHAR
	private $permalink_divider;					// CHAR
	
	function __construct( $user ){
		$this->mysqli = new ec_db( );
		$this->user = $user;
		
		$this->set_subscription_list( );
		
		$accountpageid = apply_filters( 'wp_easycart_account_page_id', get_option( 'ec_option_accountpage' ) );
		
		if( function_exists( 'icl_object_id' ) ){
			$accountpageid = icl_object_id( $accountpageid, 'page', true, ICL_LANGUAGE_CODE );
		}
		
		$this->account_page = get_permalink( $accountpageid );
		
		if( class_exists( "WordPressHTTPS" ) && isset( $_SERVER['HTTPS'] ) ){
			$https_class = new WordPressHTTPS( );
			$this->account_page = $https_class->makeUrlHttps( $this->account_page );
		}
		
		if( substr_count( $this->account_page, '?' ) )				$this->permalink_divider = "&";
		else														$this->permalink_divider = "?";
	}
	
	private function set_subscription_list( ){
		// Initial VARS
		$this->subscription_list = array( );
		$data = $this->mysqli->get_subscriptions( $this->user->user_id );
		
		foreach( $data as $subscription_row ){
			$this->subscription_list[] = new ec_subscription( $subscription_row );
		}
	}
	
	/**
	 * Subscriptions still running ( active, trial, past due, paused, cancels at period end ).
	 *
	 * @since 6.0.0
	 * @return int
	 */
	public function get_active_count() {
		$count = 0;
		foreach ( $this->subscription_list as $subscription ) {
			if ( ! $subscription->is_canceled() ) {
				$count++;
			}
		}
		return $count;
	}

	/**
	 * Subscriptions that have ended ( canceled, expired ).
	 *
	 * @since 6.0.0
	 * @return int
	 */
	public function get_ended_count() {
		return count( $this->subscription_list ) - $this->get_active_count();
	}

	/**
	 * A page of one part of the list ( 6.0.6: My Account's Active / Canceled pills, ten a page ).
	 *
	 * @since 6.0.6
	 * @param string $part     active ( still running ) | ended ( canceled, expired ).
	 * @param int    $page     Page asked for.
	 * @param int    $per_page Subscriptions a page.
	 * @return object wp_easycart_account_lists::slice() keys, plus part and items ( this page's ec_subscription ).
	 */
	public function view( $part, $page, $per_page ) {
		$part  = ( 'ended' === $part ) ? 'ended' : 'active';
		$items = array();
		foreach ( $this->subscription_list as $subscription ) {
			if ( ( 'ended' === $part ) === (bool) $subscription->is_canceled() ) {
				$items[] = $subscription;
			}
		}
		$slice = wp_easycart_account_lists::slice( count( $items ), $page, $per_page );
		return (object) array_merge(
			$slice,
			array(
				'part'  => $part,
				'items' => array_slice( $items, $slice['offset'], $slice['per_page'] ),
			)
		);
	}

	/**
	 * Prints ec_account_subscription_line.php ( a store's copy first ) for each subscription given.
	 *
	 * @since 6.0.6
	 * @param array $items ec_subscription ( view()'s items ).
	 */
	public function display_subscriptions( $items ) {
		$i = 0;
		foreach ( (array) $items as $subscription ) {
			if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_account_subscription_line.php' ) ) {
				include EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_account_subscription_line.php';
			} else {
				include EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option( 'ec_option_latest_layout' ) . '/ec_account_subscription_line.php';
			}
			$i++;
		}
	}

	///////////////////////////////////////////////////
	// Display Functions
	///////////////////////////////////////////////////

	public function display_subscription_list( ){

		$i=0;
		if( count( $this->subscription_list ) > 0 ){

			foreach( $this->subscription_list as $subscription ){

				if( !$subscription->is_canceled( ) ){

					if( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_account_subscription_line.php' ) )
						include( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option('ec_option_base_layout') . '/ec_account_subscription_line.php' );
					else if( file_exists( EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option('ec_option_latest_layout') . '/ec_account_subscription_line.php' ) )
						include( EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option('ec_option_latest_layout') . '/ec_account_subscription_line.php' );

					$i++;

				}
			}

			/* 6.0.0: every subscription has ended, so the active list would otherwise print nothing. */
			if ( $i <= 0 ) {
				echo "<div class=\"ec_subscription_none_found\">" . wp_easycart_escape_html( wp_easycart_language( )->get_text( 'account_subscriptions', 'account_subscriptions_none_found' ) ) . "</div>";
			}

		}else{
			
			echo "<div class=\"ec_subscription_none_found\">" . wp_easycart_escape_html( wp_easycart_language( )->get_text( 'account_subscriptions', 'account_subscriptions_none_found' ) ) . "</div>";
			
		}
		
	}
	
	public function display_canceled_subscription_list( ){
		
		$i=0;
		if( count( $this->subscription_list ) > 0 ){
			
			foreach( $this->subscription_list as $subscription ){
				
				if( $subscription->is_canceled( ) ){
				
					if( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_account_subscription_line.php' ) )	
						include( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option('ec_option_base_layout') . '/ec_account_subscription_line.php' );
					else if( file_exists( EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option('ec_option_latest_layout') . '/ec_account_subscription_line.php' ) )
						include( EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option('ec_option_latest_layout') . '/ec_account_subscription_line.php' );
				
					$i++;
					
				}
			}
			
		}
        
        if( $i <= 0 ){
			
			echo "<div class=\"ec_subscription_none_found\">" . wp_easycart_escape_html( wp_easycart_language( )->get_text( 'account_subscriptions', 'account_subscriptions_none_found' ) ) . "</div>";
			
		}
		
	}
	
}

?>