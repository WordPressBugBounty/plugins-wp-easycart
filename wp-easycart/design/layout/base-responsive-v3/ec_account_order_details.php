<?php
	$has_shipping = false;
	$has_billing = false;
	if ( get_option( 'ec_option_use_shipping' ) ) {
		foreach ( $this->order->cart->cart as $cart_item ) {
			if ( $cart_item->is_shippable ) {
				$has_shipping = true;
			}
		}
	}
	if ( isset( $this->order->billing_address_line_1 ) && '' != $this->order->billing_address_line_1 ) {
		$has_billing = true;
	}
	if ( isset( $this->order->billing_address_city ) && '' != $this->order->billing_address_city ) {
		$has_billing = true;
	}
	if ( isset( $this->order->billing_address_state ) && '' != $this->order->billing_address_state ) {
		$has_billing = true;
	}
	if ( isset( $this->order->billing_address_zip ) && '' != $this->order->billing_address_zip ) {
		$has_billing = true;
	}
	if ( isset( $this->order->billing_address_country ) && '' != $this->order->billing_address_country ) {
		$has_billing = true;
	}
?>
<?php /* 6.0.4: ec_account_order_details_v2 and the row classes below give the order the order confirmation page's look ( ec-store.css ); a store's copy of this template without them keeps the look it had. */ ?>
<?php
/* 6.0.4: a signed-in customer sees the order across the page's width under breadcrumbs back to the orders and the account ( Matt: the
   breadcrumbs are enough on a details page, so the account menu is left out here: .ec_account_details_v2 ); a guest's order link shows
   the order alone under its number ( there is no account to go back to ). An Elementor account widget keeps the older markup. */
$ec_account_modern = $this->account_modern();
$ec_account_nav    = $ec_account_modern && $this->account_signed_in();
?>
<section class="ec_account_page ec_account_order_details_v2<?php echo ( $ec_account_modern ) ? ' ec_account_v2' : ''; ?><?php echo ( $ec_account_nav ) ? ' ec_account_details_v2' : ''; ?><?php echo ( $ec_account_modern && ! $ec_account_nav ) ? ' ec_account_order_details_guest' : ''; ?>" id="ec_account_order_details">
	<?php if ( $ec_account_nav ) { ?>
	<div class="ec_account_left ec_account_main_v2">
	<?php } ?>
	<?php if ( $this->order ) { ?>
	<?php
	/* 6.0.2: an unpaid order can be paid from its pay link ( asked once: the notice below says so too ). */
	$ec_order_can_pay = class_exists( 'wp_easycart_order_pay' ) && method_exists( 'wp_easycart_order_pay', 'can_pay' ) && wp_easycart_order_pay::can_pay( $this->order );
	?>
	<?php if ( $ec_account_modern ) { ?>
	<div class="ec_account_page_head_v2">
		<?php if ( $ec_account_nav ) { ?>
		<?php $this->display_account_crumbs( $this->account_crumb_trail( 'order_details', (int) $this->order->order_id ) ); ?>
		<?php } else { ?>
		<div class="ec_account_order_title_v2"><?php echo esc_html( str_replace( '[order_id]', (string) (int) $this->order->order_id, ec_accountpage::account_phrase( 'account_navigation', 'account_navigation_order_number', 'Order #[order_id]' ) ) ); ?></div>
		<?php } ?>
	<?php } ?>
	<?php /* 6.0.2: a row of its own above the order ( ec-store.css ), styled from the store's main colour. */ ?>
	<div class="right ec_account_order_details_actions">
		<?php do_action( 'wp_easycart_order_details_header_right', $this->order ); ?>
		<?php if ( $ec_order_can_pay ) { ?>
		<a class="ec_account_order_pay_now" href="<?php echo esc_url( wp_easycart_order_pay::url( (int) $this->order->order_id ) ); ?>"><?php echo wp_easycart_order_pay::text( 'account_pay_now', __( 'Pay now', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text() escapes. ?></a>
		<?php } ?>
		<?php /* 6.0.2: Settings › Documents › Customer downloads can turn the print link off, and a document rule can for some orders. */ ?>
		<?php if ( class_exists( 'wp_easycart_documents' ) && method_exists( 'wp_easycart_documents', 'customer_download' ) ? wp_easycart_documents::customer_download( 'print_receipt', (int) $this->order->order_id ) : get_option( 'ec_option_account_print_receipt', 1 ) ) { ?>
		<?php if ( $ec_account_modern ) { /* 6.0.4: a button with words, as on the order confirmation page */ ?>
		<a class="ec_account_order_print_v2" href="<?php echo esc_attr( wpeasycart_links()->get_account_page( 'print_receipt', array( 'order_id' => (int) $this->order->order_id, 'ec_guest_key' => ( ( '' != $this->order->guest_key ) ? $this->order->guest_key : null ) ) ) ); ?>" target="_blank"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M7 9V3h10v6M7 17H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2M7 14h10v7H7z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg><span><?php echo esc_html( ec_accountpage::account_phrase( 'cart_success', 'cart_success_print_receipt_text', 'Print Receipt' ) ); ?></span></a>
		<?php } else { ?>
		<a href="<?php echo esc_attr( wpeasycart_links()->get_account_page( 'print_receipt', array( 'order_id' => (int) $this->order->order_id, 'ec_guest_key' => ( ( '' != $this->order->guest_key ) ? $this->order->guest_key : null ) ) ) ); ?>" target="_blank"><img src="<?php echo esc_attr( $this->get_print_order_icon_url( ) ); ?>" alt="<?php echo esc_attr__( 'Print', 'wp-easycart' ); ?>" /></a>
		<?php } ?>
		<?php } ?>
	</div>
	<?php if ( $ec_account_modern ) { ?>
	</div>
	<?php } ?>

	<div class="ec_account_order_details_main_holder">
		<?php $ec_order_deposit = ( ! $this->order->is_approved && class_exists( 'wp_easycart_order_payments' ) && class_exists( 'wp_easycart_order_pay' ) ) ? wp_easycart_order_payments::summary( (int) $this->order->order_id ) : null; /* 6.0.7: a deposit on an order not paid yet */ ?>
		<?php if ( ! $this->order->is_approved && ( 7 == $this->order->orderstatus_id || 9 == $this->order->orderstatus_id || 19 == $this->order->orderstatus_id ) ) { ?>
		<div class="ec_cart_error_row2" style="margin-bottom:20px;">
			<?php echo wp_easycart_language( )->get_text( 'ec_errors', 'delayed_payment_failed' )?> 
		</div>
		<?php } else if ( ! $this->order->is_approved && 16 == $this->order->orderstatus_id ) { ?>
		<div class="ec_cart_error_row2" style="margin-bottom:20px;">
			<?php echo wp_easycart_language( )->get_text( 'ec_errors', 'order_refunded' )?>
		</div>
		<?php } else if ( $ec_order_deposit && ! empty( $ec_order_deposit['deposit'] ) ) { /* 6.0.7: the deposit is in; Pay now above ( when the store uses pay links ) takes the rest */ ?>
		<div class="ec_cart_notice_row" style="margin-bottom:20px;">
			<?php echo wp_easycart_order_pay::text( 'account_pay_deposit', __( 'We received your deposit. Balance due:', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text() escapes. ?> <strong><?php echo esc_html( $GLOBALS['currency']->get_currency_display( $ec_order_deposit['due'] ) ); ?></strong>
		</div>
		<?php } else if ( ! $this->order->is_approved && $ec_order_can_pay ) { /* 6.0.2: nothing is processing: the order waits for the customer to pay it */ ?>
		<div class="ec_cart_notice_row" style="margin-bottom:20px;">
			<?php echo wp_easycart_order_pay::text( 'account_pay_waiting', __( 'This order is waiting for payment.', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text() escapes. ?>
		</div>
		<?php } else if ( ! $this->order->is_approved && wp_easycart_show_payment_pending_notice( $this->order ) ) { /* 6.0.3: the store can switch it off */ ?>
		<div class="ec_cart_notice_row" style="margin-bottom:20px;">
			<?php echo wp_easycart_language( )->get_text( 'ec_errors', 'payment_processing' )?>
		</div>
		<?php } else if ( $ec_order_can_pay && class_exists( 'wp_easycart_order_payments' ) ) { /* 6.0.2: changed after it was paid; Pay now above takes the balance */ ?>
		<?php $ec_order_balance = wp_easycart_order_payments::summary( (int) $this->order->order_id ); ?>
		<?php if ( $ec_order_balance['due'] >= 0.005 ) { ?>
		<div class="ec_cart_notice_row" style="margin-bottom:20px;">
			<?php echo wp_easycart_order_pay::text( 'account_pay_balance', __( 'This order changed after it was paid. Balance due:', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text() escapes. ?> <strong><?php echo esc_html( $GLOBALS['currency']->get_currency_display( $ec_order_balance['due'] ) ); ?></strong>
		</div>
		<?php } ?>
		<?php }?>
		<?php
		/* 6.0.8 ( Matt: "you may pick it up at" still showed once the order was picked up ): where the pickup order stands. Picked up, ready,
		   refunded or cancelled take the place of the pickup time; being made comes before it. */
		$wpec_pickup_stage = ( class_exists( 'wp_easycart_order_pickup' ) && method_exists( 'wp_easycart_order_pickup', 'customer_stage' ) ) ? wp_easycart_order_pickup::customer_stage( (int) $this->order->order_id ) : '';
		echo ( '' !== $wpec_pickup_stage ) ? wp_easycart_order_pickup::stage_notice_html( $wpec_pickup_stage ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped.
		$wpec_pickup_time_shown = ( '' === $wpec_pickup_stage || ! wp_easycart_order_pickup::stage_replaces_time( $wpec_pickup_stage ) );
		?>
		<?php if ( $wpec_pickup_time_shown && $this->order->includes_preorder_items ) { ?>
			<?php if ( '' !== wp_easycart_pickup::text( $this->order->pickup_date, 'Y' ) ) { /* 6.0.7: an order with no pickup day ( 1969 before ) says nothing; the location still shows */ ?>
			<div class="ec_cart_notice_row" style="margin-bottom:20px;">
				<?php
				$ec_pickup_open  = wp_easycart_pickup::text( $this->order->pickup_date, apply_filters( 'wp_easycart_pickup_date_placeholder_format', 'F d, Y g:i A' ) );
				$ec_pickup_close = wp_easycart_pickup::text( $this->order->pickup_date, apply_filters( 'wp_easycart_pickup_time_close_placeholder_format', 'g:i A' ), ' +1 hour' );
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
		<?php }?>
		<?php if ( $wpec_pickup_time_shown && $this->order->includes_restaurant_type && '' !== wp_easycart_pickup::text( $this->order->pickup_time, 'Y' ) ) { /* 6.0.7 */ ?>
		<div class="ec_cart_notice_row" style="margin-bottom:20px;">
			<?php
			$ec_pickup_time = wp_easycart_order_pickup::time_text( $this->order, apply_filters( 'wp_easycart_pickup_time_placeholder_format', 'g:i A F d, Y' ) ); /* 6.0.8: ( ASAP ) when the customer asked for it */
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
		<?php if ( $this->order->location_id && class_exists( 'wp_easycart_order_pickup' ) && '' !== wp_easycart_order_pickup::kind( $this->order ) ) { /* 6.0.8: restaurant and Local Pickup orders show where too ( preorder orders alone did ) */ ?>
			<?php $location = $this->order->get_location(); ?>
			<?php if ( is_object( $location ) ) { ?>
				<?php
					$location_address_format = ( ( '' != $location->address_line_1 ) ? $location->address_line_1 : '' ) . ( ( '' != $location->address_line_2 ) ? ' ' . $location->address_line_2 : '' ) . ', ' . $location->city . ( ( '' != $location->state ) ? ' ' . $location->state : '' ) . ( ( '' != $location->zip ) ? ', ' . $location->zip : '' ) . ( ( '' != $location->country ) ? ', ' . $location->country : '' );
					$location_address_format =apply_filters( 'wp_easycart_location_address', $location_address_format, $location );
				?>
				<div class="ec_cart_pickup_location_box_details">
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

		<div class="ec_account_order_details_left">
			<div class="ec_cart_header ec_top ec_account_order_details_heading"><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_order_info_title' )?></div>
			<div class="ec_cart_input_row ec_account_order_details_info"><strong><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_order_number' )?></strong> <?php $this->order->display_order_id( ); ?></div>
			<div class="ec_cart_input_row ec_account_order_details_info"><strong><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_order_date' )?></strong> <?php $this->order->display_order_date( ); ?></div>
			<div class="ec_cart_input_row ec_account_order_details_info"><strong><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_order_status' )?></strong> <?php $this->order->display_order_status( ); ?></div>

			<?php if( $has_shipping ){
				if( $this->order->shipping_method ){ ?>
				<div class="ec_cart_input_row ec_account_order_details_info"><strong><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_shipping_method' )?></strong> <?php $this->order->display_order_shipping_method( ); ?></div>
				<?php }
			} ?>

			<div class="ec_cart_input_row ec_account_order_details_info"><strong><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_email' )?></strong> <?php $this->order->display_order_email( ); ?></div>
			<?php if ( '' != $this->order->email_other ) { ?>
			<div class="ec_cart_input_row ec_account_order_details_info"><strong><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_email_other' )?></strong> <?php $this->order->display_order_email_other( ); ?></div>
			<?php } ?>

			<?php if ( '' !== $this->order->promocode_text( 'account' ) && apply_filters( 'wp_easycart_order_details_promo_code_display', true, $this->order ) ) { /* 6.0.5: none while codes are hidden and the coupon has no message */ ?>
			<div class="ec_cart_input_row ec_account_order_details_info"><strong><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_coupon_code' )?></strong> <?php $this->order->display_order_promocode( ); ?></div>
			<?php } ?>

			<?php if ( $this->order->giftcard_id ) { ?>
			<div class="ec_cart_input_row ec_account_order_details_info"><strong><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_gift_card' )?></strong> <?php $this->order->display_order_giftcard( ); ?></div>
			<?php } ?>

			<?php if ( $this->order->has_tracking_number() ) { ?>
			<div class="ec_cart_input_row ec_account_order_details_info"><strong><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_order_tracking' )?></strong> <?php $this->order->display_order_tracking_number(); ?></div>
			<?php } ?>

			<?php if ( $this->order->subscription_id ) {?>
			<?php /* 6.0.6: the link alone ( it printed the tracking number a second time beside it ). */ ?>
			<div class="ec_cart_input_row ec_account_order_details_info ec_account_order_details_subscription"><strong><?php $this->order->display_subscription_link( wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_view_subscription' ) ); ?></strong></div>
			<?php } ?>

			<?php if ( $this->order->has_membership_page() ) { ?>
			<div class="ec_cart_input_row ec_account_order_details_info"><strong><a href="<?php echo esc_attr( $this->order->get_membership_page_link( ) ); ?>"><?php echo wp_easycart_language( )->get_text( "cart_success", "cart_payment_complete_line_5" ); ?></a></strong></div>
			<?php } ?>

			<?php if ( $this->order->vat_registration_number != "" ) { ?>
			<div class="ec_cart_input_row ec_account_order_details_info"><strong><?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_vat_registration_number' ); ?>:</strong> <?php echo esc_attr( htmlspecialchars( stripslashes( $this->order->vat_registration_number ), ENT_QUOTES ) ); ?><?php echo ( class_exists( 'wp_easycart_vat' ) && '' !== wp_easycart_vat::reverse_charge_text( $this->order ) ? ' · ' . esc_html( wp_easycart_vat::reverse_charge_text( $this->order ) ) : '' ); /* 6.0.5: "Reverse charge" */ ?></div>
			<?php } ?>

			<?php do_action( 'wpeasycart_order_details_after_basic_info', $this->order ); ?>

			<div class="ec_cart_input_row ec_account_order_details_spacer">&nbsp;&nbsp;&nbsp;</div>

			<?php if ( $has_shipping && ( ! $this->order->subscription_id || get_option( 'ec_option_collect_shipping_for_subscriptions' ) ) ) { ?>
			<div class="ec_cart_input_row ec_account_order_details_address_title"><strong><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_shipping_label' )?></strong></div>
			<div class="ec_cart_input_row ec_account_order_details_address_line"><?php $this->order->display_order_shipping_first_name( ); ?> <?php $this->order->display_order_shipping_last_name( ); ?></div>
			<?php if ( '' != $this->order->shipping_company_name ) { ?>
			<div class="ec_cart_input_row ec_account_order_details_address_line"><?php echo esc_attr( $this->order->shipping_company_name ); ?></div>
			<?php } ?>
			<div class="ec_cart_input_row ec_account_order_details_address_line"><?php $this->order->display_order_shipping_address_line_1(); ?></div>
			<?php if( '' != $this->order->shipping_address_line_2 ) { ?>
			<div class="ec_cart_input_row ec_account_order_details_address_line"><?php echo esc_attr( $this->order->shipping_address_line_2 ); ?></div>
			<?php }?>
			<?php foreach ( wp_easycart_address::place_lines( $this->order, 'shipping' ) as $ec_place_line ) { /* 6.0.5: in the country's order */ ?><div class="ec_cart_input_row ec_account_order_details_address_line"><?php echo esc_html( $ec_place_line ); ?></div><?php } ?>
			<div class="ec_cart_input_row ec_account_order_details_address_line"><?php $this->order->display_order_shipping_country(); ?></div>
			<div class="ec_cart_input_row ec_account_order_details_address_line"><?php $this->order->display_order_shipping_phone(); ?></div>
			<div class="ec_cart_input_row ec_account_order_details_spacer">&nbsp;&nbsp;&nbsp;</div>
			<?php }?>

			<?php do_action( 'wpeasycart_order_details_after_shipping', $this->order ); ?>

			<?php if ( $has_billing ) { ?>
				<div class="ec_cart_input_row ec_account_order_details_address_title"><strong><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_billing_label' )?></strong></div>
				<div class="ec_cart_input_row ec_account_order_details_address_line"><?php $this->order->display_order_billing_first_name( ); ?> <?php $this->order->display_order_billing_last_name( ); ?></div>
				<?php if ( '' != $this->order->billing_company_name ){ ?>
				<div class="ec_cart_input_row ec_account_order_details_address_line"><?php echo esc_attr( htmlspecialchars( $this->order->billing_company_name, ENT_QUOTES ) ); ?></div>
				<?php }?>
				<div class="ec_cart_input_row ec_account_order_details_address_line"><?php $this->order->display_order_billing_address_line_1(); ?></div>
				<?php if ( '' != $this->order->billing_address_line_2 ) { ?>
				<div class="ec_cart_input_row ec_account_order_details_address_line"><?php echo esc_attr( htmlspecialchars( $this->order->billing_address_line_2, ENT_QUOTES ) ); ?></div>
				<?php }?>
				<?php foreach ( wp_easycart_address::place_lines( $this->order, 'billing' ) as $ec_place_line ) { /* 6.0.5: in the country's order */ ?><div class="ec_cart_input_row ec_account_order_details_address_line"><?php echo esc_html( $ec_place_line ); ?></div><?php } ?>
				<div class="ec_cart_input_row ec_account_order_details_address_line"><?php $this->order->display_order_billing_country(); ?></div>
				<div class="ec_cart_input_row ec_account_order_details_address_line"><?php $this->order->display_order_billing_phone(); ?></div>

				<?php do_action( 'wpeasycart_order_details_after_billing', $this->order ); ?>
				<div class="ec_cart_input_row ec_account_order_details_spacer">&nbsp;&nbsp;&nbsp;</div>
			<?php }?>

			<?php if ( '' != $this->order->creditcard_digits ) { ?>
				<?php if ( '' != $this->order->card_holder_name ) { ?>
					<div class="ec_cart_input_row ec_account_order_details_payment"><strong><?php echo esc_attr( $this->order->card_holder_name ); ?></strong></div>
				<?php } ?>
				<div class="ec_cart_input_row ec_account_order_details_payment"><?php $this->order->display_payment_method( ); ?>: ************<?php echo esc_attr( $this->order->creditcard_digits ); ?></div>
			<?php } else { ?>
				<div class="ec_cart_input_row ec_account_order_details_payment"><strong><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_payment_method' )?></strong> <?php $this->order->display_payment_method( ); ?></div>
			<?php } ?>
			<div class="ec_cart_input_row ec_account_order_details_spacer">&nbsp;&nbsp;&nbsp;</div>

			<div class="ec_cart_input_row ec_account_order_details_total"><strong><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_subtotal' )?></strong> <?php $this->order->display_sub_total( ); ?></div>
			<?php if ( $this->order->tip_total > 0 ) { ?>
			<div class="ec_cart_input_row ec_account_order_details_total"><strong><?php echo wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_tip' ); ?></strong> <?php $this->order->display_tip_total( ); ?></div>
			<?php } ?>
			<?php if ( get_option( 'ec_option_use_shipping' ) && ( $this->order->shipping_method || $this->order->shipping_total > 0 ) ) { ?>
			<div class="ec_cart_input_row ec_account_order_details_total"><strong><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_shipping_total' )?></strong> <?php $this->order->display_shipping_total( ); ?></div>
			<?php }?>
			<?php if ( $this->order->tax_total > 0 ) {?>
			<div class="ec_cart_input_row ec_account_order_details_total"><strong><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_tax_total' )?></strong> <?php $this->order->display_tax_total( ); ?></div>
			<?php } ?>
			<?php
			$ec_account_offers = ( isset( $this->order->applied_offers ) && '' != $this->order->applied_offers ) ? json_decode( (string) $this->order->applied_offers, true ) : false;
			if ( is_array( $ec_account_offers ) && isset( $ec_account_offers['applied_offers'] ) ) {
				foreach ( $ec_account_offers['applied_offers'] as $ec_account_offer ) {
					if ( $ec_account_offer['amount'] <= 0 ) { continue; }
			?>
			<div class="ec_cart_input_row ec_offer_totals_row ec_account_order_details_total"><strong><span class="dashicons dashicons-tag"></span> <?php echo esc_html( wp_easycart_order_discounts::display_label( $ec_account_offer, 'account' ) ); ?></strong> -<?php echo esc_attr( $GLOBALS['currency']->get_currency_display( $ec_account_offer['amount'] ) ); ?></div>
			<?php } } ?>
			<?php if ( $this->order->discount_total != 0 && apply_filters( 'wp_easycart_order_details_discount_display', true, $this->order ) ) { ?>
			<div class="ec_cart_input_row ec_account_order_details_total ec_account_order_details_total_discount"><strong><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_discount_total' )?></strong> -<?php $this->order->display_discount_total(); ?></div>
			<?php } ?>
			<?php if ( $this->order->has_duty() ) { ?>
			<div class="ec_cart_input_row ec_account_order_details_total"><strong><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_duty_total' )?></strong> <?php $this->order->display_duty_total( ); ?></div>
			<?php } ?>
			<?php $ec_vat_rows = ( $this->order->has_vat() && class_exists( 'wp_easycart_tax_classes' ) ) ? wp_easycart_tax_classes::rows( $this->order, wp_strip_all_tags( wp_easycart_language()->get_text( 'account_order_details', 'account_orders_details_vat_total' ) ) ) : array(); /* 6.0.5: one row per rate ( tax classes ) */ ?>
			<?php foreach ( $ec_vat_rows as $ec_vat_row ) { ?>
			<div class="ec_cart_input_row ec_account_order_details_total"><strong><?php echo esc_html( $ec_vat_row[0] ); ?></strong> <?php echo esc_html( $GLOBALS['currency']->get_currency_display( $ec_vat_row[1] ) ); ?></div>
			<?php } ?>
			<?php if ( ! $ec_vat_rows && $this->order->has_vat() ) { ?>
			<div class="ec_cart_input_row ec_account_order_details_total"><strong><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_vat_total' )?></strong> <?php $this->order->display_vat_total( ); ?></div>
			<?php } ?>
			<?php if ( $this->order->gst_total > 0 ) {?>
			<div class="ec_cart_input_row ec_account_order_details_total"><strong><?php echo esc_html( wp_easycart_canada_tax_label( 'gst', $this->order->shipping_state ) ); ?> (<?php echo esc_attr( $this->order->gst_rate ); ?>%)</strong> <?php $this->order->display_gst_total( ); ?></div>
			<?php } ?>
			<?php if ( $this->order->pst_total > 0 ) { ?>
			<div class="ec_cart_input_row ec_account_order_details_total"><strong><?php echo esc_html( wp_easycart_canada_tax_label( 'pst', $this->order->shipping_state ) ); ?> (<?php echo esc_attr( $this->order->pst_rate ); ?>%)</strong> <?php $this->order->display_pst_total( ); ?></div>
			<?php } ?>
			<?php if ( $this->order->hst_total > 0 ) { ?>
			<div class="ec_cart_input_row ec_account_order_details_total"><strong><?php echo esc_html( wp_easycart_canada_tax_label( 'hst', $this->order->shipping_state ) ); ?> (<?php echo esc_attr( $this->order->hst_rate ); ?>%)</strong> <?php $this->order->display_hst_total( ); ?></div>
			<?php } ?>
			<?php if ( count( $this->order->order_fees ) > 0 ) { ?>
				<?php foreach ( $this->order->order_fees as $order_fee ) { ?>
				<div class="ec_cart_input_row ec_account_order_details_total"><strong><?php echo esc_attr( $order_fee->fee_label ); ?></strong> <?php echo esc_attr( $GLOBALS['currency']->get_currency_display( $order_fee->fee_total ) ); ?></div>
				<?php } ?>
			<?php } ?>
			<?php if ( $this->order->has_refund() ) { ?>
			<div class="ec_cart_input_row ec_account_order_details_total"><strong><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_refund_total' )?></strong> <?php $this->order->display_refund_total( ); ?></div>
			<?php } ?>
			<div class="ec_cart_input_row ec_account_order_details_total ec_account_order_details_grand_total"><strong><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_grand_total' )?></strong> <?php $this->order->display_grand_total( ); ?></div>
			<?php if ( class_exists( 'wp_easycart_tax_providers' ) && method_exists( 'wp_easycart_tax_providers', 'order_notes_html' ) ) { echo wp_easycart_tax_providers::order_notes_html( $this->order, 'account', 'margin:12px 0 0;font-size:14px;line-height:1.5;' ); /* 6.0.9: a tax service's invoice messages */ } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by order_notes_html(). ?>
			<?php do_action( 'wpeasycart_order_details_after_totals', $this->order ); ?>
		</div>

		<div class="ec_account_order_details_right">
			<?php do_action( 'wpeasycart_account_order_details_right_top', $this->order->order_id, $this->order ); ?>
			<div class="ec_cart_header ec_top ec_account_order_details_heading"><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_your_order_title' )?></div>
			<?php if ( class_exists( 'wp_easycart_store_notes' ) ) { wp_easycart_store_notes::print_account( $this->order ); /* 6.0.7: Settings › Documents › Notes for buyers */ } ?>
			<?php $this->order->display_order_customer_details_notes( ); ?>
			<table class="ec_account_order_details_table">
				<thead>
					<tr>
						<th class="ec_account_orderitem_head_name" colspan="2"><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_header_1' )?></th>
						<th class="ec_account_orderitem_head_price"><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_header_3' )?></th>
						<th class="ec_account_orderitem_head_quantity"><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_header_4' )?></th>
						<th class="ec_account_orderitem_head_total"><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'account_orders_details_header_5' )?></th>
					</tr>
				</thead>
				<tbody>
				<?php $this->display_order_detail_product_list( ); ?>
				</tbody>
			</table>
			<?php if ( get_option( 'ec_option_user_order_notes' ) && strlen( trim( (string) $this->order->order_customer_notes ) ) > 0 ) { ?>
			<div class="ec_account_order_notes">
				<hr />
				<h4><?php echo wp_easycart_language( )->get_text( 'cart_payment_information', 'cart_payment_information_order_notes_title' ); ?></h4>
				<p><?php echo nl2br( esc_attr( $this->order->order_customer_notes ) ); ?></p>
				<br>
			</div>
			<?php } ?>
			<?php do_action( 'wpeasycart_order_detials_order_notes_after', $this->order ); ?>
		</div>
	</div>
	<?php } else { ?>
	<div class="ec_account_no_order_found"><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'no_order_found' )?></div>
	<div class="ec_account_return_to_dashboard_button"><a href="<?php echo esc_attr( $this->account_page ); ?>"><?php echo wp_easycart_language( )->get_text( 'account_order_details', 'return_to_dashboard' )?></a></div>
	<?php } ?>
	<?php if ( $ec_account_nav ) { ?>
	</div>
	<?php } ?>

	<div style="clear:both;"></div>
	<div id="ec_current_media_size"></div>
</section>
