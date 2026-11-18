<?php
if ( function_exists( 'wp_easycart_meta_purchase' ) ) {
	// 6.0.2: Meta Purchase with eventID order_{order_id} ( WP EasyCart PRO sends the server Purchase with the same ID when
	// the order is paid ), catalog content IDs and the store currency; once per order in this browser
	// ( cookie ec_cart_facebook_order_id_tracked_{order_id} ).
	wp_easycart_meta_purchase( $order );
}
?>

<?php if ( get_option( 'ec_option_googleanalyticsid' ) != "UA-XXXXXXX-X" && get_option( 'ec_option_googleanalyticsid' ) != "" ) { ?>
<script>
	(function(i,s,o,g,r,a,m){i['GoogleAnalyticsObject']=r;i[r]=i[r]||function(){
		(i[r].q=i[r].q||[]).push(arguments)},i[r].l=1*new Date();a=s.createElement(o),
		m=s.getElementsByTagName(o)[0];a.async=1;a.src=g;m.parentNode.insertBefore(a,m)
	})(window,document,'script','//www.google-analytics.com/analytics.js','ga');
	ga('create', '<?php echo esc_attr( $google_urchin_code ); ?>', '<?php echo esc_attr( $google_wp_url ); ?>');
	ga('send', 'pageview');
	ga('require', 'ecommerce', 'ecommerce.js');
	<?php $this->print_google_transaction( ); ?>
	ga('ecommerce:send');
</script>
<?php } ?>

<?php if ( '' != get_option( 'ec_option_google_ga4_property_id' ) ) { ?>
<?php if ( get_option( 'ec_option_google_ga4_tag_manager' ) ) { ?>
<script>
	jQuery( document ).ready( function() {
		dataLayer.push( { ecommerce: null } );
		dataLayer.push( {
			event: "purchase",
			ecommerce: {
				transaction_id: "<?php echo esc_attr( $order->order_id ); ?>",
				value: <?php echo esc_attr( number_format( $order->grand_total, 2, '.', '' ) ); ?>,
				tax: <?php echo esc_attr( number_format( $order->tax_total + $order->vat_total + $order->hst_total + $order->gst_total + $order->pst_total + $order->duty_total, 2, '.', '' ) ); ?>,
				shipping: <?php echo esc_attr( number_format( $order->shipping_total, 2, '.', '' ) ); ?>,
				currency: "<?php echo esc_attr( wp_easycart_base_currency_code() ); ?>",
				coupon: "<?php echo esc_attr( $order->promo_code ); ?>",
				items: [
				<?php for( $i=0; $i<count( $order->orderdetails ); $i++ ){ ?>
					{
						item_id: "<?php echo esc_attr( $order->orderdetails[$i]->model_number ); ?>",
						item_name: "<?php echo esc_attr( $order->orderdetails[$i]->title ); ?>",
						index: <?php echo esc_attr( (int) $i ); ?>,
						price: <?php echo esc_attr( number_format( $order->orderdetails[$i]->unit_price, 2, '.', '' ) ); ?>,
						item_brand: "<?php echo esc_attr( $order->orderdetails[$i]->manufacturer_name ); ?>",
						quantity: <?php echo esc_attr( number_format( $order->orderdetails[$i]->quantity, 2, '.', '' ) ); ?>
					},
				<?php } ?>
				]
			}
		} );
	} );
</script>
<?php } else { ?>
<script>
	jQuery( document ).ready( function() {
		gtag( "event", "purchase", {
			transaction_id: "<?php echo esc_attr( $order->order_id ); ?>",
			value: <?php echo esc_attr( number_format( $order->grand_total, 2, '.', '' ) ); ?>,
			tax: <?php echo esc_attr( number_format( $order->tax_total + $order->vat_total + $order->hst_total + $order->gst_total + $order->pst_total + $order->duty_total, 2, '.', '' ) ); ?>,
			shipping: <?php echo esc_attr( number_format( $order->shipping_total, 2, '.', '' ) ); ?>,
			currency: "<?php echo esc_attr( wp_easycart_base_currency_code() ); ?>",
			coupon: "<?php echo esc_attr( $order->promo_code ); ?>",
			items: [
			<?php for( $i=0; $i<count( $order->orderdetails ); $i++ ){ ?>
				{
					item_id: "<?php echo esc_attr( $order->orderdetails[$i]->model_number ); ?>",
					item_name: "<?php echo esc_attr( $order->orderdetails[$i]->title ); ?>",
					index: <?php echo esc_attr( (int) $i ); ?>,
					price: <?php echo esc_attr( number_format( $order->orderdetails[$i]->unit_price, 2, '.', '' ) ); ?>,
					item_brand: "<?php echo esc_attr( $order->orderdetails[$i]->manufacturer_name ); ?>",
					quantity: <?php echo esc_attr( number_format( $order->orderdetails[$i]->quantity, 2, '.', '' ) ); ?>
				},
			<?php } ?>
			]
		} );
	} );
</script>
<?php } ?>
<?php } ?>

<?php
if ( function_exists( 'wp_easycart_google_ads_purchase' ) ) {
	// 6.0.7: Google Ads purchases through the Google tag ( tag ID and conversion label ); none while the older conversion tag below is saved.
	wp_easycart_google_ads_purchase( $order );
}
?>

<?php if( get_option( 'ec_option_google_adwords_conversion_id' ) != "" ){ ?>
<!-- Google Code for WP EasyCart Sale Conversion Page -->
<script type="text/javascript">
	/* <![CDATA[ */
	var google_conversion_id = <?php echo esc_attr( get_option( 'ec_option_google_adwords_conversion_id' ) ); ?>;
	var google_transaction_id = "<?php echo esc_attr( $order->order_id ); ?>";
	var google_conversion_language = "<?php echo esc_attr( get_option( 'ec_option_google_adwords_language' ) ); ?>";
	var google_conversion_format = "<?php echo esc_attr( get_option( 'ec_option_google_adwords_format' ) ); ?>";
	var google_conversion_color = "<?php echo esc_attr( get_option( 'ec_option_google_adwords_color' ) ); ?>";
	var google_conversion_label = "<?php echo esc_attr( get_option( 'ec_option_google_adwords_label' ) ); ?>";
	var google_conversion_value = <?php echo esc_attr( number_format( $order->grand_total, 2, '.', '' ) ); ?>;
	var google_conversion_currency = "<?php echo esc_attr( get_option( 'ec_option_google_adwords_currency' ) ); ?>";
	var google_remarketing_only = <?php echo esc_attr( get_option( 'ec_option_google_adwords_remarketing_only' ) ); ?>;
	/* ]]> */
</script>
<script type="text/javascript" src="//www.googleadservices.com/pagead/conversion.js"></script>
<noscript>
	<div style="display:inline;">
	<img height="1" width="1" style="border-style:none;" alt="" src="//www.googleadservices.com/pagead/conversion/<?php echo esc_attr( get_option( 'ec_option_google_adwords_conversion_id' ) ); ?>/?value=<?php echo esc_attr( number_format( $order->grand_total, 2, '.', '' ) ); ?>&amp;currency_code=<?php echo esc_attr( get_option( 'ec_option_google_adwords_currency' ) ); ?>&amp;label=<?php echo esc_attr( get_option( 'ec_option_google_adwords_label' ) ); ?>&amp;guid=ON&amp;script=0"/>
	</div>
</noscript>
<?php } ?>

<?php
/* 6.0.4: the confirmation page's look ( Matt: "much more modern" ). The thank-you card leads, with Print receipt in its corner, then
   the order itself: the items and totals beside the order's details, addresses and how to pay ( wp_easycart_order_confirmation ),
   with what other parts add to the page ( a gift order, checkout answers, the withdrawal button ) under the details. Every id, class
   and action of the page before stays ( the Elementor Order Confirmation widget styles the card through them, and turns the order
   summary off: it draws its own ). */
$wpec_confirmation = class_exists( 'wp_easycart_order_confirmation' ) && wp_easycart_order_confirmation::enabled( $order );
?>
<div class="ec_order_success_page<?php echo ( $wpec_confirmation ) ? ' ec_order_success_page_v3' : ''; ?>">
<?php do_action( 'wpeasycart_success_page_content_top', $order_id, $order ); ?>

<?php if( isset( $error_code ) && $error_code == 'ideal-pending' ){ ?>
<div class="ec_cart_error_row2" style="margin-bottom:20px;">
    <?php echo wp_easycart_language( )->get_text( 'ec_errors', 'ideal_processing' )?> 
</div>
<?php } else if ( ! $order->is_approved && ( 7 == $order->orderstatus_id || 9 == $order->orderstatus_id || 19 == $order->orderstatus_id )  ) { ?>
<div class="ec_cart_error_row2" style="margin-bottom:20px;">
    <?php echo wp_easycart_language( )->get_text( 'ec_errors', 'delayed_payment_failed' )?> 
</div>
<?php } else if ( ! $order->is_approved && 16 == $order->orderstatus_id ) { ?>
<div class="ec_cart_error_row2" style="margin-bottom:20px;">
    <?php echo wp_easycart_language( )->get_text( 'ec_errors', 'order_refunded' )?> 
</div>
<?php } else if ( ! $order->is_approved && wp_easycart_show_payment_pending_notice( $order ) ) { /* 6.0.3: the store can switch it off */ ?>
<div class="ec_cart_notice_row" style="margin-bottom:20px;">
    <?php echo wp_easycart_language( )->get_text( 'ec_errors', 'payment_processing' )?> 
</div>
<?php }?>
<?php
/* 6.0.8: where the pickup order stands ( being made when the location accepts orders by itself; see ec_account_order_details.php ). */
$wpec_pickup_stage = ( class_exists( 'wp_easycart_order_pickup' ) && method_exists( 'wp_easycart_order_pickup', 'customer_stage' ) ) ? wp_easycart_order_pickup::customer_stage( (int) $order->order_id ) : '';
echo ( '' !== $wpec_pickup_stage ) ? wp_easycart_order_pickup::stage_notice_html( $wpec_pickup_stage ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped.
$wpec_pickup_time_shown = ( '' === $wpec_pickup_stage || ! wp_easycart_order_pickup::stage_replaces_time( $wpec_pickup_stage ) );
?>
<?php if ( $wpec_pickup_time_shown && $order->includes_preorder_items ) { ?>
	<?php if ( '' !== wp_easycart_pickup::text( $order->pickup_date, 'Y' ) ) { /* 6.0.7: an order with no pickup day ( 1969 before ) says nothing; the location still shows */ ?>
	<div class="ec_cart_notice_row" style="margin-bottom:20px;">
		<?php
		$ec_pickup_open  = wp_easycart_pickup::text( $order->pickup_date, apply_filters( 'wp_easycart_pickup_date_placeholder_format', 'F d, Y g:i A' ) );
		$ec_pickup_close = wp_easycart_pickup::text( $order->pickup_date, apply_filters( 'wp_easycart_pickup_time_close_placeholder_format', 'g:i A' ), ' +1 hour' );
		echo esc_html(
			str_replace(
				'[pickup_date]',
				$ec_pickup_open . ' - ' . $ec_pickup_close,
				wp_easycart_language()->get_text( 'ec_errors', 'preorder_message' )
			)
		);
		?> 
	</div>
	<?php } ?>
<?php } ?>
<?php if ( $wpec_pickup_time_shown && $order->includes_restaurant_type && '' !== wp_easycart_pickup::text( $order->pickup_time, 'Y' ) ) { /* 6.0.7 */ ?>
<div class="ec_cart_notice_row" style="margin-bottom:20px;">
	<?php
	$ec_pickup_time = wp_easycart_order_pickup::time_text( $order, apply_filters( 'wp_easycart_pickup_time_placeholder_format', 'g:i A F d, Y' ) ); /* 6.0.8: ( ASAP ) when the customer asked for it */
	echo esc_html(
		str_replace(
			'[pickup_time]',
			$ec_pickup_time,
			wp_easycart_language()->get_text( 'ec_errors', 'restaurant_message' )
		)
	);
	?>
</div>
<?php }?>
<?php if ( $order->location_id && class_exists( 'wp_easycart_order_pickup' ) && '' !== wp_easycart_order_pickup::kind( $order ) ) { /* 6.0.8: restaurant and Local Pickup orders show where too ( preorder orders alone did ) */ ?>
	<?php $location = $order->get_location(); ?>
	<?php if ( is_object( $location ) ) { ?>
		<?php
			$location_address_format = ( ( '' != $location->address_line_1 ) ? $location->address_line_1 : '' ) . ( ( '' != $location->address_line_2 ) ? ' ' . $location->address_line_2 : '' ) . ', ' . $location->city . ( ( '' != $location->state ) ? ' ' . $location->state : '' ) . ( ( '' != $location->zip ) ? ', ' . $location->zip : '' ) . ( ( '' != $location->country ) ? ', ' . $location->country : '' );
			$location_address_format =apply_filters( 'wp_easycart_location_address', $location_address_format, $location );
		?>
		<div class="ec_cart_pickup_location_box">
			<h2><?php echo wp_easycart_language( )->get_text( 'cart_payment_information', 'preorder_location' ); ?></h2>
			<?php if ( get_option( 'ec_option_pickup_location_select_enabled' ) && is_string( get_option( 'ec_option_pickup_location_google_site_key' ) ) && '' != get_option( 'ec_option_pickup_location_google_site_key' ) ) { ?>
			<div class="ec_cart_pickup_location_map" id="pickup_location_map"></div>
			<script>
			(g=>{var h,a,k,p="The Google Maps JavaScript API",c="google",l="importLibrary",q="__ib__",m=document,b=window;b=b[c]||(b[c]={});var d=b.maps||(b.maps={}),r=new Set,e=new URLSearchParams,u=()=>h||(h=new Promise(async(f,n)=>{await (a=m.createElement("script"));e.set("libraries",[...r]+"");for(k in g)e.set(k.replace(/[A-Z]/g,t=>"_"+t[0].toLowerCase()),g[k]);e.set("callback",c+".maps."+q);a.src=`https://maps.${c}apis.com/maps/api/js?`+e;d[q]=f;a.onerror=()=>h=n(Error(p+" could not load."));a.nonce=m.querySelector("script[nonce]")?.nonce||"";m.head.append(a)}));d[l]?console.warn(p+" only loads once. Ignoring:",g):d[l]=(f,...n)=>r.add(f)&&u().then(()=>d[l](f,...n))})({
				key: "<?php echo esc_attr( get_option( 'ec_option_pickup_location_google_site_key' ) ); ?>",
				v: "weekly",
			});
			</script>
			<script>
				let map;
				async function initMap() {
					const position = { lat: <?php echo esc_attr( $location->latitude ); ?>, lng: <?php echo esc_attr( $location->longitude ); ?> };
					const { Map } = await google.maps.importLibrary("maps");
					const { AdvancedMarkerElement } = await google.maps.importLibrary("marker");
					map = new Map(
						document.getElementById( 'pickup_location_map' ),
						{
							zoom: 15,
							center: position,
							mapId: 'mapid'
						}
					);
					const marker = new google.maps.marker.AdvancedMarkerElement({
						map: map,
						position: position,
						title: '<?php echo esc_attr( $location->location_label ); ?>'
					} );
				}
				initMap();
			</script>
			<?php }?>
			<div class="ec_cart_pickup_location_details">
				<h3><?php echo esc_attr( $location->location_label ); ?></h3>
				<p class="ec_cart_pickup_location_address"><?php echo esc_attr( $location_address_format ); ?></p>
				<?php if ( isset( $location->hours_note ) && is_string( $location->hours_note ) && '' != trim( $location->hours_note ) ) { ?>
					<p class="ec_cart_pickup_location_note"><?php echo esc_attr( $location->hours_note ); ?></p>
				<?php } ?>
				<?php if ( ( isset( $location->phone ) && '' != $location->phone ) || ( isset( $location->email ) && '' != $location->email ) ) { ?>
				<div class="ec_cart_pickup_location_note_button_row">
				<?php if ( isset( $location->phone ) && '' != $location->phone ) { ?>
					<a href="tel:<?php echo esc_attr( $location->phone ); ?>" title="<?php echo esc_attr( $location->phone ); ?>" class="ec_cart_pickup_location_note_button_phone"><span class="dashicons dashicons-phone"></span> <?php echo esc_attr( $location->phone ); ?></a>
				<?php } ?>
				<?php if ( isset( $location->email ) && '' != $location->email ) { ?>
					<a href="mailto:<?php echo esc_attr( $location->email ); ?>" title="<?php echo esc_attr( $location->email ); ?>" class="ec_cart_pickup_location_note_button_email"><span class="dashicons dashicons-email-alt"></span> <?php echo esc_attr( $location->email ); ?></a>
				<?php } ?>
				</div>
				<?php }?>
			</div>
		</div>
	<?php }?>
<?php }?>

<div class="ec_order_success_row">
	<div class="ec_order_success_loader ec_order_success_loader_v2">
		<div class="ec_order_success_loader_loaded">
			<svg version="1.1" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" x="0px" y="0px" viewBox="0 0 161.2 161.2" enable-background="new 0 0 161.2 161.2" xml:space="preserve">
				<circle class="ec_order_success_loader_loaded_path" fill="none" stroke="<?php echo esc_attr( get_option( 'ec_option_details_main_color' ) ); ?>" stroke-width="4" stroke-miterlimit="10" cx="80.6" cy="80.6" r="62.1"/>
				<polyline class="ec_order_success_loader_loaded_path" fill="none" stroke="<?php echo esc_attr( get_option( 'ec_option_details_main_color' ) ); ?>" stroke-width="6" stroke-linecap="round" stroke-miterlimit="10" points="113,52.8 74.1,108.4 48.2,86.4 "/>
			</svg>
		</div>
	</div>
	<div class="ec_order_success_column2">
		<?php if ( $order->subscription_id > 0 ) { ?>
		<p class="ec_cart_success_order_number ec_cart_success_order_number_v2"><?php echo wp_easycart_language( )->get_text( 'cart_success', 'subscription_success_thank_you_title' ); ?></p>
		<h2 class="ec_cart_success_title ec_cart_success_title_v2"><?php echo wp_easycart_language( )->get_text( 'cart_success', 'subscription_success_thank_you_info' ); ?></h2>
		<?php } else { ?>
		<p class="ec_cart_success_order_number ec_cart_success_order_number_v2"><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_order_number' )?> #<?php echo esc_attr( $order_id ); ?></p>
		<h2 class="ec_cart_success_title ec_cart_success_title_v2"><?php echo wp_easycart_language( )->get_text( 'cart_success', 'cart_success_thank_you_title' ); ?></h2>
		<p class="ec_cart_success_subtitle ec_cart_success_subtitle_v2"><?php echo wp_easycart_language( )->get_text( 'cart_success', 'cart_success_will_receive_email' ); ?> <?php echo esc_attr( htmlspecialchars( $order->user_email, ENT_QUOTES ) ); ?><?php echo ( ( isset( $order->email_other ) && '' != $order->email_other ) ? ', ' . esc_attr( htmlspecialchars( $order->email_other, ENT_QUOTES ) ) : '' ); ?></p>
		<?php }?>

		<p class="ec_cart_success_continue_shopping_button ec_cart_success_continue_shopping_button_v2">
			<?php if( $order->has_downloads( ) && $order->is_approved ){ ?>
			<?php $order->display_order_link( wp_easycart_language( )->get_text( 'cart_success', 'cart_success_view_downloads' ) ); ?>

			<?php }else if( $order->has_downloads( ) ){ ?>
			<?php $order->display_order_link( wp_easycart_language( )->get_text( 'cart_success', 'cart_success_view_downloads' ) ); ?>

			<?php }?>

			<?php if( $order->has_membership_page( ) ){ ?>
				<a href="<?php echo esc_attr( $order->get_membership_page_link( ) ); ?>"><?php echo wp_easycart_language( )->get_text( "cart_success", "cart_payment_complete_line_5" ); ?></a>
			<?php }?>

			<?php if ( $order->subscription_id > 0 ) {
				echo "<a href=\"" . esc_attr( wpeasycart_links()->get_account_page( 'subscription_details', array( 'subscription_id' => (int) $order->subscription_id ) ) ) . "\">" . wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_view_subscription' ) . "</a>";
			} else {
				if ( $GLOBALS['ec_cart_data']->cart_data->is_guest == "" ) {
					echo "<a href=\"" . esc_attr( wpeasycart_links()->get_account_page( 'order_details', array( 'order_id' => (int) $order_id ) ) ) . "\"> " . wp_easycart_language( )->get_text( 'cart_success', 'cart_payment_receipt_order_details_link' ) . "</a>";
				} else {
					echo "<a href=\"" . esc_attr( wpeasycart_links()->get_account_page( 'order_details', array( 'order_id' => (int) $order_id, 'ec_guest_key' => $GLOBALS['ec_cart_data']->cart_data->guest_key ) ) ) . "\">" . wp_easycart_language( )->get_text( 'cart_success', 'cart_payment_receipt_order_details_link' ) . "</a>";
				}
			} ?>

			<a href="<?php echo esc_attr( $this->return_to_store_page( $this->store_page ) ); ?>"><?php echo wp_easycart_language( )->get_text( 'cart', 'cart_continue_shopping' ); ?></a>
		</p>
	</div>
	<?php if ( class_exists( 'wp_easycart_documents' ) && method_exists( 'wp_easycart_documents', 'customer_download' ) ? wp_easycart_documents::customer_download( 'success_print_receipt', (int) $order_id ) : get_option( 'ec_option_success_print_receipt', 1 ) ) { /* 6.0.2: Settings › Documents › Customer downloads, or a document rule */ ?>
	<div class="ec_cart_success_print_button_v2">
		<?php $this->display_print_receipt_link( '<span class="dashicons dashicons-printer"></span>' . wp_easycart_language( )->get_text( 'cart_success', 'cart_success_print_receipt_text' ), $order_id ); ?>
	</div>
	<?php }?>
</div>

<?php if ( $wpec_confirmation ) { ?>
<div class="ec_order_success_details">
	<?php wp_easycart_order_confirmation::print_summary( $order ); ?>
	<div class="ec_order_success_main">
		<?php wp_easycart_order_confirmation::print_payment( $order ); ?>
		<?php wp_easycart_order_confirmation::print_info( $order ); ?>
		<?php do_action( 'wpeasycart_success_page_content_middle', $order_id, $order ); ?>
		<?php $order->display_order_customer_notes( ); ?>
	</div>
</div>
<?php } else { ?>
<?php do_action( 'wpeasycart_success_page_content_middle', $order_id, $order ); ?>

<?php $order->display_order_customer_notes( ); ?>
<?php } ?>

<?php do_action( 'wpeasycart_success_page_content_bottom', $order_id, $order ); ?>

</div>
<div style="clear:both;"></div>
<div id="ec_current_media_size"></div>
