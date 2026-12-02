<?php
/**
 * Refund email ( customer copy and store copy ).
 *
 * 6.0.8: about one refund, a document of its own on Settings › Documents ( type refund ): what this refund covered, how much
 * went back and where, the store's note, a returns line; the whole order only when the profile asks for it ( switch whole_order ),
 * as the email looked before. Included by ec_orderdisplay::render_refund_email() twice ( $is_admin false, then true ), running
 * as $this ( ec_orderdisplay, built with order details ).
 *
 * Variables from the sender: $is_admin, $refund_entry ( wp_easycart_refund_email::entry(): id, full, amount, items, shipping,
 * tax, fees, reason, note ( the store's own, store copy only ), by, to ( destinations ) ), $refund_note ( the store's words to
 * the customer ), $document_fields ( the refund profile ); and, as before, $tax_struct ( ec_tax ), $total, $subtotal, $tip, $tax,
 * $has_duty, $duty, $vat, $shipping, $vat_rate, $gst, $gst_rate, $pst, $pst_rate, $hst, $hst_rate, $discount, $refund ( the
 * order's refund total so far ), $email_logo_url, $store_page, $permalink_divider.
 *
 * On the shared email design ( wp_easycart_email_design ). Words: language section documents, refund_* ( Settings › Documents ›
 * Refund email › Edit wording ). Copy this file to your theme / wp-easycart-data layout folder to customise it; the file name must
 * stay the same. A copy made before 6.0.8 keeps working: it never reads the new variables.
 *
 * Hooks kept: wp_easycart_email_receipt_top, wp_easycart_email_receipt_pre_items, wpeasycart_email_receipt_line_item,
 *   wp_easycart_email_receipt_optionitems, wp_easycart_cart_item_unit_price_display, wpeasycart_email_receipt_order_notes_after,
 *   wp_easycart_account_page_id, wp_easycart_email_receipt_image_width. New: wp_easycart_refund_email_rows ( after the refund's
 *   own parts, before the buttons; whole rows ).
 *
 * @package wp-easycart
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! class_exists( 'wp_easycart_email_design' ) ) {
	require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-email-design.php';
}

$ed              = 'wp_easycart_email_design';
$is_admin        = ! empty( $is_admin );
$ec_refund_lang  = wp_easycart_language();
$ec_refund_cur   = $GLOBALS['currency'];
$ec_refund_items = ( isset( $this->cart->cart ) && is_array( $this->cart->cart ) ) ? $this->cart->cart : array();
$ec_refund_order = (int) $this->order_id;
global $wpdb;

$has_shipping = false;
$has_billing  = false;
if ( get_option( 'ec_option_use_shipping' ) ) {
	foreach ( $ec_refund_items as $cart_item ) {
		if ( ! empty( $cart_item->is_shippable ) ) {
			$has_shipping = true;
		}
	}
}
$ec_refund_billing = $ed::address( $this, 'billing' );
$has_billing       = $ec_refund_billing['has'];
$ec_refund_ship    = $has_shipping ? $ed::address( $this, 'shipping' ) : array(
	'lines' => array(),
	'phone' => '',
	'has'   => false,
);

/* Offers v2: line-level flags keyed by orderdetail_id and the order-level applied-offers snapshot. */
$ec_refund_offer_flags   = array();
$ec_refund_offer_summary = array();
if ( function_exists( 'wp_easycart_offers_active' ) && wp_easycart_offers_active() && $ec_refund_order > 0 ) {
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT orderdetail_id, product_id, is_free_gift, bundle_group_key, bundle_product_id, applied_offers FROM ec_orderdetail WHERE order_id = %d', $ec_refund_order ) ) as $ec_refund_flag_row ) {
		$ec_refund_offer_flags[ (int) $ec_refund_flag_row->orderdetail_id ] = $ec_refund_flag_row;
	}
	$ec_refund_offer_json    = $wpdb->get_var( $wpdb->prepare( 'SELECT applied_offers FROM ec_order WHERE order_id = %d', $ec_refund_order ) );
	$ec_refund_offer_decoded = ( $ec_refund_offer_json ) ? json_decode( (string) $ec_refund_offer_json, true ) : false;
	if ( is_array( $ec_refund_offer_decoded ) && isset( $ec_refund_offer_decoded['applied_offers'] ) && is_array( $ec_refund_offer_decoded['applied_offers'] ) ) {
		$ec_refund_offer_summary = $ec_refund_offer_decoded['applied_offers'];
	}
}
/* The persisted order snapshot renders regardless of PRO state ( same as the receipt ). */
if ( ! $ec_refund_offer_summary && isset( $this->applied_offers ) && '' !== (string) $this->applied_offers ) {
	$ec_refund_offer_decoded = json_decode( (string) $this->applied_offers, true );
	if ( is_array( $ec_refund_offer_decoded ) && isset( $ec_refund_offer_decoded['applied_offers'] ) && is_array( $ec_refund_offer_decoded['applied_offers'] ) ) {
		$ec_refund_offer_summary = $ec_refund_offer_decoded['applied_offers'];
	}
}

/* 6.0.8: what this email shows comes from the refund document's profile ( $document_fields from the sender ). */
$ec_refund_doc  = ( isset( $document_fields ) && is_array( $document_fields ) ) ? $document_fields : ( ( class_exists( 'wp_easycart_documents' ) && wp_easycart_documents::is_type( 'refund' ) ) ? wp_easycart_documents::resolve( 'refund', '', array(), $ec_refund_order ) : null );
$ec_refund_show = function ( $key ) use ( $ec_refund_doc ) {
	return ( is_array( $ec_refund_doc ) && class_exists( 'wp_easycart_documents' ) ) ? wp_easycart_documents::show( $ec_refund_doc, $key, 'refund' ) : ! in_array( $key, array( 'whole_order', 'billing', 'shipping', 'reason', 'sku' ), true );
};
$ec_refund_entry = ( isset( $refund_entry ) && is_array( $refund_entry ) ) ? $refund_entry : ( class_exists( 'wp_easycart_refund_email' ) ? wp_easycart_refund_email::resolve( $ec_refund_order ) : null );
if ( ! $ec_refund_entry ) {
	$ec_refund_entry = array(
		'id'       => 0,
		'full'     => 16 === (int) $this->orderstatus_id,
		'amount'   => (float) $this->refund_total,
		'items'    => array(),
		'shipping' => 0,
		'tax'      => 0,
		'fees'     => 0,
		'reason'   => '',
		'note'     => '',
		'by'       => '',
		'to'       => array(),
	);
}
$ec_refund_note  = isset( $refund_note ) ? trim( (string) $refund_note ) : '';
$ec_refund_t     = function ( $key, $replace = array() ) {
	return class_exists( 'wp_easycart_refund_email' ) ? wp_easycart_refund_email::text( $key, $replace ) : esc_html( $key );
};
$ec_refund_full  = ! empty( $ec_refund_entry['full'] );
$ec_refund_img_w = (int) apply_filters( 'wp_easycart_email_receipt_image_width', 70 );
$ec_refund_open  = array(
	'title'     => class_exists( 'wp_easycart_refund_email' ) ? wp_easycart_refund_email::subject( $ec_refund_entry, $ec_refund_order ) : wp_strip_all_tags( $ec_refund_lang->get_text( 'cart_success', 'cart_refund_email_title' ) ),
	'preheader' => wp_strip_all_tags( $ec_refund_t( $ec_refund_full ? 'refund_email_heading_full' : 'refund_email_heading_partial' ) ) . ': ' . html_entity_decode( wp_strip_all_tags( $ed::money( (float) $ec_refund_entry['amount'] ) ), ENT_QUOTES, 'UTF-8' ),
	'logo_url'  => (string) $email_logo_url,
	'store_url' => (string) $store_page,
	'eyebrow'   => $is_admin ? __( 'Store notification', 'wp-easycart' ) : '',
);
$ed::open( class_exists( 'wp_easycart_documents' ) && is_array( $ec_refund_doc ) ? wp_easycart_documents::open_args( 'refund', $ec_refund_doc, $ec_refund_open ) : $ec_refund_open );
$ec_refund_ctx   = $ed::ctx();
$ec_refund_badge = 'display:inline-block;margin-' . $ec_refund_ctx['start'] . ':6px;padding:1px 8px;font-size:11px;font-weight:bold;border-radius:3px;text-transform:uppercase;vertical-align:middle;';

/* Hooks here print whole rows ( <tr> ) into the email container. */
do_action( 'wp_easycart_email_receipt_top', $this->order_id, $is_admin );

/* Heading and first line */
$ed::section_start( array( 'top' => 20 ) );
$ed::heading( $ec_refund_t( $ec_refund_full ? 'refund_email_heading_full' : 'refund_email_heading_partial' ) );
$ec_refund_name = trim( (string) $this->billing_first_name );
$ed::paragraph( '' !== $ec_refund_name ? $ec_refund_t( 'refund_email_intro', array( 'name' => $ec_refund_name, 'order_id' => (string) $ec_refund_order ) ) : $ec_refund_t( 'refund_email_intro_no_name', array( 'order_id' => (string) $ec_refund_order ) ) );

/* The amount, where it went and when it shows */
$ec_refund_dests = ( $ec_refund_show( 'refund_to' ) && ! empty( $ec_refund_entry['to'] ) ) ? (array) $ec_refund_entry['to'] : array();
$ed::card_start( array( 'padding' => '16px 20px' ) );
echo '<div style="font-family:' . esc_attr( $ec_refund_ctx['font'] ) . ';font-size:28px;line-height:1.2;font-weight:700;color:#111827;">' . $ed::money( (float) $ec_refund_entry['amount'] ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- money() escapes it.
foreach ( $ec_refund_dests as $ec_refund_dest ) {
	$ec_refund_where = class_exists( 'wp_easycart_refund_email' ) ? wp_easycart_refund_email::where( $ec_refund_dest ) : '';
	$ec_refund_when  = class_exists( 'wp_easycart_refund_email' ) ? wp_easycart_refund_email::when( $ec_refund_dest ) : '';
	if ( '' === $ec_refund_where ) {
		continue;
	}
	$ec_refund_split = ( count( $ec_refund_dests ) > 1 ) ? $ed::money( (float) $ec_refund_dest['amount'] ) . ' &middot; ' : '';
	echo '<div style="' . esc_attr( $ed::css( 'text' ) ) . 'margin-top:6px;color:#111827;">' . $ec_refund_split . $ec_refund_where . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- phrases are safe HTML from wp_easycart_refund_email.
	if ( '' !== $ec_refund_when ) {
		echo '<div style="' . esc_attr( $ed::css( 'small' ) ) . '">' . $ec_refund_when . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe HTML.
	}
}
$ed::card_end();
$ed::section_end();

/* What this refund covered */
if ( $ec_refund_show( 'refund_items' ) && ( ! empty( $ec_refund_entry['items'] ) || (float) $ec_refund_entry['shipping'] > 0 || (float) $ec_refund_entry['tax'] > 0 || (float) $ec_refund_entry['fees'] > 0 ) ) {
	$ec_refund_by_line = array();
	foreach ( $ec_refund_items as $ec_refund_cart_item ) {
		if ( isset( $ec_refund_cart_item->orderdetail_id ) ) {
			$ec_refund_by_line[ (int) $ec_refund_cart_item->orderdetail_id ] = $ec_refund_cart_item;
		}
	}
	$ed::section_start( array( 'top' => 12 ) );
	$ed::label( $ec_refund_t( 'refund_items_title' ) );
	$ed::section_end();
	$ec_refund_items_total = 0.0;
	if ( ! empty( $ec_refund_entry['items'] ) ) {
		$ed::items_start(
			array(
				'product' => wp_kses_post( $ec_refund_lang->get_text( 'cart_success', 'cart_payment_complete_details_header_1' ) ),
				'qty'     => wp_kses_post( $ec_refund_lang->get_text( 'cart_success', 'cart_payment_complete_details_header_2' ) ),
				'total'   => wp_kses_post( $ec_refund_lang->get_text( 'cart_success', 'cart_payment_complete_details_header_4' ) ),
			)
		);
		foreach ( (array) $ec_refund_entry['items'] as $ec_refund_row ) {
			$ec_refund_items_total += (float) $ec_refund_row['amount'];
			$ec_refund_line         = isset( $ec_refund_by_line[ (int) $ec_refund_row['id'] ] ) ? $ec_refund_by_line[ (int) $ec_refund_row['id'] ] : null;
			$ec_refund_row_title    = $ec_refund_line ? $ec_refund_lang->convert_text( $ec_refund_line->title ) : (string) $ec_refund_row['title'];
			$ec_refund_row_image    = '';
			if ( $ec_refund_line && $ec_refund_show( 'image' ) ) {
				$ec_refund_row_image = $ed::product_image_url(
					( isset( $ec_refund_line->image1_optionitem ) && '' !== (string) $ec_refund_line->image1_optionitem ) ? $ec_refund_line->image1_optionitem : ( isset( $ec_refund_line->image1 ) ? $ec_refund_line->image1 : '' ),
					! empty( $ec_refund_line->is_deconetwork ),
					isset( $ec_refund_line->deconetwork_image_link ) ? $ec_refund_line->deconetwork_image_link : ''
				);
			}
			$ed::item_start(
				array(
					'image_url'   => $ec_refund_row_image,
					'image_alt'   => $ec_refund_row_title,
					'image_width' => $ec_refund_img_w,
					'title_html'  => esc_html( $ec_refund_row_title ),
				)
			);
			if ( $ec_refund_line && $ec_refund_show( 'sku' ) && isset( $ec_refund_line->orderdetails_model_number ) && '' !== (string) $ec_refund_line->orderdetails_model_number ) {
				$ed::detail( esc_html( $ec_refund_line->orderdetails_model_number ), array( 'nolink' => true ) );
			}
			if ( $ec_refund_line && $ec_refund_show( 'options' ) ) {
				for ( $ec_refund_n = 1; $ec_refund_n <= 5; $ec_refund_n++ ) {
					$ec_refund_opt_name = isset( $ec_refund_line->{'optionitem' . $ec_refund_n . '_name'} ) ? (string) $ec_refund_line->{'optionitem' . $ec_refund_n . '_name'} : '';
					if ( '' !== $ec_refund_opt_name ) {
						$ed::option_detail( esc_html( wp_easycart_option_names::order_label( $ec_refund_line, $ec_refund_n ) ), wp_kses_post( $ec_refund_opt_name ) );
					}
				}
			}
			$ed::item_end(
				array(
					'qty'        => (int) $ec_refund_row['qty'],
					'total_html' => $ed::money( (float) $ec_refund_row['amount'] ),
				)
			);
		}
		$ed::items_end();
	}
	$ec_refund_rows = array();
	if ( $ec_refund_items_total > 0 ) {
		$ec_refund_rows[] = array( $ec_refund_t( 'refund_line_items' ), $ed::money( $ec_refund_items_total ) );
	}
	foreach ( array(
		'shipping' => 'refund_line_shipping',
		'fees'     => 'refund_line_fees',
		'tax'      => 'refund_line_tax',
	) as $ec_refund_part => $ec_refund_phrase ) {
		if ( (float) $ec_refund_entry[ $ec_refund_part ] > 0 ) {
			$ec_refund_rows[] = array( $ec_refund_t( $ec_refund_phrase ), $ed::money( (float) $ec_refund_entry[ $ec_refund_part ] ) );
		}
	}
	$ed::totals( $ec_refund_rows, array( $ec_refund_t( 'refund_total_label' ), $ed::money( (float) $ec_refund_entry['amount'] ) ) );
}

/* The order's refunds so far, when this is not the first */
if ( $ec_refund_show( 'so_far' ) && (float) $this->refund_total > (float) $ec_refund_entry['amount'] + 0.004 ) {
	$ed::section_start( array( 'top' => 4 ) );
	$ed::paragraph( $ec_refund_t( 'refund_so_far', array( 'amount' => array( 'html' => $ed::ltr( $refund ) ) ) ), array( 'tone' => 'small' ) );
	$ed::section_end();
}

/* Reason, the store's note, the returns line, closing */
$ed::section_start(
	array(
		'top'    => 12,
		'bottom' => 4,
	)
);
if ( $ec_refund_show( 'reason' ) && '' !== trim( (string) $ec_refund_entry['reason'] ) ) {
	$ed::paragraph( '<strong>' . $ec_refund_t( 'refund_reason_label' ) . ':</strong> ' . esc_html( $ec_refund_entry['reason'] ) );
}
if ( $ec_refund_show( 'note' ) && '' !== $ec_refund_note ) {
	$ed::label( $ec_refund_t( 'refund_note_title', array( 'store' => class_exists( 'wp_easycart_refund_email' ) ? wp_easycart_refund_email::store_name() : '' ) ) );
	$ed::card_start(
		array(
			'padding'    => '12px 14px',
			'background' => '#f1f8f7',
		)
	);
	echo nl2br( esc_html( $ec_refund_note ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped, then line breaks.
	$ed::card_end();
}
$ec_refund_returns = ( $ec_refund_show( 'returns' ) && class_exists( 'wp_easycart_refund_email' ) ) ? wp_easycart_refund_email::returns_line() : null;
if ( $ec_refund_returns ) {
	$ec_refund_returns_html = (string) $ec_refund_returns['text'];
	if ( '' !== $ec_refund_returns['url'] ) {
		$ec_refund_returns_html .= ( '' !== $ec_refund_returns_html ? ' ' : '' ) . '<a href="' . esc_url( $ec_refund_returns['url'] ) . '" target="_blank" style="' . esc_attr( $ed::css( 'link' ) ) . '">' . $ec_refund_returns['link'] . '</a>';
	}
	if ( '' !== $ec_refund_returns_html ) {
		$ed::paragraph( $ec_refund_returns_html, array( 'margin' => '12px 0 0 0' ) );
	}
}
if ( $ec_refund_show( 'closing' ) ) {
	$ed::paragraph( $ec_refund_t( 'refund_closing' ), array( 'margin' => '12px 0 0 0' ) );
}
$ed::section_end();

/* 6.0.8: rows an extension adds after the refund's own parts ( whole rows ). */
do_action( 'wp_easycart_refund_email_rows', $this->order_id, $ec_refund_entry, $is_admin );

/* View order ( customer ) and open in admin ( store copy ) */
$ed::section_start(
	array(
		'top'    => 8,
		'bottom' => 8,
	)
);
$ed::button(
	wpeasycart_links()->get_account_page(
		'order_details',
		array(
			'order_id'     => (int) $this->order_id,
			'ec_guest_key' => ( ( '' != $this->guest_key ) ? esc_attr( $this->guest_key ) : null ), // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- link code kept as is.
		)
	),
	wp_strip_all_tags( $ec_refund_t( 'refund_view_order' ) ),
	array( 'arrow' => true )
);
if ( $is_admin && $ec_refund_order > 0 ) {
	$ed::button(
		admin_url( 'admin.php?page=wp-easycart-orders&subpage=orders&ec_admin_form_action=edit&order_id=' . (int) $ec_refund_order ),
		__( 'Open the order in your store admin', 'wp-easycart' ),
		array(
			'variant' => 'secondary',
			'margin'  => '10px 0 0 0',
		)
	);
}
$ed::section_end();

/* Store copy: who refunded it, the store's own note, what went back in stock */
if ( $is_admin ) {
	$ec_refund_facts = array();
	if ( '' !== trim( (string) $ec_refund_entry['by'] ) ) {
		$ec_refund_facts[] = array(
			'label' => esc_html__( 'Refunded by', 'wp-easycart' ),
			'value' => esc_html( $ec_refund_entry['by'] ),
		);
	}
	if ( '' !== trim( (string) $ec_refund_entry['reason'] ) ) {
		$ec_refund_facts[] = array(
			'label' => esc_html__( 'Reason', 'wp-easycart' ),
			'value' => esc_html( $ec_refund_entry['reason'] ),
		);
	}
	$ec_refund_restocked = array();
	foreach ( (array) $ec_refund_entry['items'] as $ec_refund_row ) {
		if ( ! empty( $ec_refund_row['restocked'] ) ) {
			$ec_refund_restocked[] = $ec_refund_row['qty'] . ' × ' . $ec_refund_row['title'];
		}
	}
	if ( $ec_refund_restocked ) {
		$ec_refund_facts[] = array(
			'label' => esc_html__( 'Put back in stock', 'wp-easycart' ),
			'value' => esc_html( implode( ', ', $ec_refund_restocked ) ),
		);
	}
	if ( $ec_refund_facts || '' !== trim( (string) $ec_refund_entry['note'] ) ) {
		$ed::section_start( array( 'bottom' => 8 ) );
		$ed::card_start( array( 'padding' => '12px 14px' ) );
		echo $ed::get_key_values( $ec_refund_facts, array( 'per_row' => 2 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		if ( '' !== trim( (string) $ec_refund_entry['note'] ) ) {
			echo '<div style="' . esc_attr( $ed::css( 'small' ) ) . 'margin-top:8px;"><strong>' . esc_html__( 'Internal note', 'wp-easycart' ) . ':</strong> ' . esc_html( $ec_refund_entry['note'] ) . '</div>';
		}
		$ed::card_end();
		$ed::section_end();
	}
}

/* Addresses, when the profile shows them */
if ( $ec_refund_show( 'billing' ) || $ec_refund_show( 'shipping' ) ) {
	if ( ! $ec_refund_show( 'billing' ) ) {
		$has_billing = false;
	}
	if ( ! $ec_refund_show( 'shipping' ) ) {
		$ec_refund_ship = array(
			'lines' => array(),
			'phone' => '',
			'has'   => false,
		);
	}
	/* Addresses */
	$ed::address_cards(
		array(
			array(
				'label'   => wp_kses_post( $ec_refund_lang->get_text( 'cart_success', 'cart_payment_complete_billing_label' ) ),
				'address' => $has_billing ? $ec_refund_billing : array( 'has' => false ),
			),
			array(
				'label'   => wp_kses_post( $ec_refund_lang->get_text( 'cart_success', 'cart_payment_complete_shipping_label' ) ),
				'address' => $ec_refund_ship,
			),
		),
		( $has_billing && '' !== (string) $this->vat_registration_number ) ? '<strong>' . wp_kses_post( $ec_refund_lang->get_text( 'cart_billing_information', 'cart_billing_information_vat_registration_number' ) ) . ':</strong> ' . esc_html( $this->vat_registration_number ) : ''
	);

}

/* The whole order, for reference ( as the refund email looked before 6.0.8 ) */
if ( $ec_refund_show( 'whole_order' ) ) {
	$ed::section_start( array( 'top' => 16 ) );
	$ed::label( $ec_refund_t( 'refund_order_title' ) );
	$promo_val = wp_easycart_order_discounts::coupon_text( $this->promo_code, $this->promo_code_message, 'refund' ); // 6.0.5: no line while codes are hidden and the coupon has no message.
	if ( '' !== $promo_val ) {
		$ed::paragraph( wp_kses_post( $ec_refund_lang->get_text( 'cart_coupons', 'cart_coupon_title' ) ) . ': ' . esc_html( $promo_val ), array( 'tone' => 'strong' ) );
	}
	$ed::section_end();

	/* Hooks here print whole rows ( <tr> ) into the email container. */
	do_action( 'wp_easycart_email_receipt_pre_items', $this->order_id, $is_admin );

	/* Items */
	$ed::items_start(
		array(
			'product' => wp_kses_post( $ec_refund_lang->get_text( 'cart_success', 'cart_payment_complete_details_header_1' ) ),
			'qty'     => wp_kses_post( $ec_refund_lang->get_text( 'cart_success', 'cart_payment_complete_details_header_2' ) ),
			'unit'    => wp_kses_post( $ec_refund_lang->get_text( 'cart_success', 'cart_payment_complete_details_header_3' ) ),
			'total'   => wp_kses_post( $ec_refund_lang->get_text( 'cart_success', 'cart_payment_complete_details_header_4' ) ),
		)
	);
	foreach ( $ec_refund_items as $ec_refund_item ) {
		$unit_price           = $ec_refund_cur->get_currency_display( $ec_refund_item->unit_price );
		$total_price          = $ec_refund_cur->get_currency_display( $ec_refund_item->total_price );
		$ec_refund_line_flags = ( isset( $ec_refund_item->orderdetail_id ) && isset( $ec_refund_offer_flags[ (int) $ec_refund_item->orderdetail_id ] ) ) ? $ec_refund_offer_flags[ (int) $ec_refund_item->orderdetail_id ] : false;

		/* Title with offers v2 badges ( free gift, bundle item, per-line offer amounts ). */
		$ec_refund_title   = wp_kses_post( $ec_refund_lang->convert_text( $ec_refund_item->title ) );
		$ec_refund_is_gift = $ec_refund_line_flags ? ! empty( $ec_refund_line_flags->is_free_gift ) : ! empty( $ec_refund_item->is_free_gift );
		$ec_refund_bundle  = $ec_refund_line_flags ? $ec_refund_line_flags : $ec_refund_item;
		if ( $ec_refund_is_gift && function_exists( 'wp_easycart_offers_text' ) ) {
			$ec_refund_title .= ' <span style="' . esc_attr( $ec_refund_badge ) . 'background:#fce7f0;color:#c2185b;">' . wp_kses_post( wp_easycart_offers_text( 'cart_offers', 'gift_line_label' ) ) . '</span>';
		}
		if ( function_exists( 'wp_easycart_offers_text' ) && isset( $ec_refund_bundle->bundle_group_key ) && '' !== (string) $ec_refund_bundle->bundle_group_key && isset( $ec_refund_bundle->bundle_product_id ) && (int) $ec_refund_bundle->bundle_product_id !== (int) $ec_refund_bundle->product_id ) {
			$ec_refund_title .= ' <span style="' . esc_attr( $ec_refund_badge ) . 'background:#eef1f4;color:#4a5560;">' . wp_kses_post( wp_easycart_offers_text( 'cart_offers', 'bundle_line_label' ) ) . '</span>';
		}
		if ( $ec_refund_line_flags && isset( $ec_refund_line_flags->applied_offers ) && '' !== (string) $ec_refund_line_flags->applied_offers ) {
			$ec_refund_line_offers = json_decode( (string) $ec_refund_line_flags->applied_offers, true );
			if ( is_array( $ec_refund_line_offers ) && count( $ec_refund_line_offers ) > 0 ) {
				$ec_refund_title .= '<div style="margin-top:4px;">';
				foreach ( $ec_refund_line_offers as $ec_refund_line_offer ) {
					if ( ! isset( $ec_refund_line_offer['label'] ) || ! isset( $ec_refund_line_offer['amount'] ) || (float) $ec_refund_line_offer['amount'] <= 0 ) {
						continue;
					}
					$ec_refund_title .= '<span style="display:inline-block;margin:2px 4px 0 0;padding:1px 8px;background:#e7f5ec;color:#1f7a3d;font-size:11px;font-weight:normal;border-radius:3px;">' . esc_html( $ec_refund_line_offer['label'] ) . ' &minus;' . esc_html( $ec_refund_cur->get_currency_display( (float) $ec_refund_line_offer['amount'] ) ) . '</span>';
				}
				$ec_refund_title .= '</div>';
			}
		}

		$ec_refund_image = '';
		if ( $ec_refund_show( 'image' ) ) {
			$ec_refund_image = $ed::product_image_url(
				( isset( $ec_refund_item->image1_optionitem ) && '' !== (string) $ec_refund_item->image1_optionitem ) ? $ec_refund_item->image1_optionitem : ( isset( $ec_refund_item->image1 ) ? $ec_refund_item->image1 : '' ),
				! empty( $ec_refund_item->is_deconetwork ),
				isset( $ec_refund_item->deconetwork_image_link ) ? $ec_refund_item->deconetwork_image_link : ''
			);
		}
		$ed::item_start(
			array(
				'image_url'   => $ec_refund_image,
				'image_alt'   => $ec_refund_lang->convert_text( $ec_refund_item->title ),
				'image_width' => $ec_refund_img_w,
				'title_html'  => $ec_refund_title,
			)
		);
		if ( isset( $ec_refund_item->orderdetails_model_number ) && '' !== (string) $ec_refund_item->orderdetails_model_number ) {
			$ed::detail(
				esc_html( $ec_refund_item->orderdetails_model_number ),
				array(
					'nolink' => true,
					'style'  => 'padding:0 0 4px 0;',
				)
			);
		}
		if ( ! empty( $ec_refund_item->gift_card_message ) ) {
			$ed::detail( wp_kses_post( $ec_refund_lang->get_text( 'account_order_details', 'account_orders_details_gift_message' ) ) . esc_html( $ec_refund_item->gift_card_message ) );
		}
		if ( ! empty( $ec_refund_item->gift_card_from_name ) ) {
			$ed::detail( wp_kses_post( $ec_refund_lang->get_text( 'account_order_details', 'account_orders_details_gift_from' ) ) . esc_html( $ec_refund_item->gift_card_from_name ) );
		}
		if ( ! empty( $ec_refund_item->gift_card_to_name ) ) {
			$ed::detail( wp_kses_post( $ec_refund_lang->get_text( 'account_order_details', 'account_orders_details_gift_to' ) ) . esc_html( $ec_refund_item->gift_card_to_name ) );
		}

		do_action( 'wpeasycart_email_receipt_line_item', $ec_refund_item->model_number, $ec_refund_item->orderdetail_id );
		$advanced_option_allow_download = true;

		/* Basic options */
		if ( empty( $ec_refund_item->use_advanced_optionset ) || ! empty( $ec_refund_item->use_both_option_types ) ) {
			for ( $ec_refund_n = 1; $ec_refund_n <= 5; $ec_refund_n++ ) {
				$ec_refund_opt_name  = isset( $ec_refund_item->{'optionitem' . $ec_refund_n . '_name'} ) ? (string) $ec_refund_item->{'optionitem' . $ec_refund_n . '_name'} : '';
				$ec_refund_opt_price = isset( $ec_refund_item->{'optionitem' . $ec_refund_n . '_price'} ) ? (float) $ec_refund_item->{'optionitem' . $ec_refund_n . '_price'} : 0;
				if ( '' === $ec_refund_opt_name ) {
					continue;
				}
				$ec_refund_opt_text = '';
				if ( $ec_refund_opt_price < 0 ) {
					$ec_refund_opt_text = ' (' . $ec_refund_cur->get_currency_display( $ec_refund_opt_price ) . ')';
				} elseif ( $ec_refund_opt_price > 0 ) {
					$ec_refund_opt_text = ' (+' . $ec_refund_cur->get_currency_display( $ec_refund_opt_price ) . ')';
				}
				$ed::option_detail( esc_html( wp_easycart_option_names::order_label( $ec_refund_item, $ec_refund_n ) ), wp_kses_post( $ec_refund_opt_name ) . esc_html( $ec_refund_opt_text ) ); /* 6.0.6: the option's name with the choice */
			}
		}

		/* Advanced options ( customer uploads link to the gated download on the store copy ) */
		if ( ! empty( $ec_refund_item->use_advanced_optionset ) || ! empty( $ec_refund_item->use_both_option_types ) ) {
			$advanced_options = $this->mysqli->get_order_options( $ec_refund_item->orderdetail_id );
			foreach ( (array) $advanced_options as $advanced_option ) {
				if ( isset( $advanced_option->optionitem_allow_download ) && ! $advanced_option->optionitem_allow_download ) {
					$advanced_option_allow_download = false;
				}
				$ec_refund_adv_price = '';
				if ( ! empty( $advanced_option->optionitem_enable_custom_price_label ) && ( ( isset( $advanced_option->optionitem_price ) && 0 != $advanced_option->optionitem_price ) || ( isset( $advanced_option->optionitem_price_onetime ) && 0 != $advanced_option->optionitem_price_onetime ) ) ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- numeric strings from the database.
					$ec_refund_adv_price = ' ' . $advanced_option->optionitem_custom_price_label;
				} elseif ( isset( $advanced_option->optionitem_price ) && $advanced_option->optionitem_price > 0 ) {
					$ec_refund_adv_price = ' (+' . $ec_refund_cur->get_currency_display( $advanced_option->optionitem_price ) . ' ' . wp_strip_all_tags( $ec_refund_lang->get_text( 'cart', 'cart_item_adjustment' ) ) . ')';
				} elseif ( isset( $advanced_option->optionitem_price ) && $advanced_option->optionitem_price < 0 ) {
					$ec_refund_adv_price = ' (' . $ec_refund_cur->get_currency_display( $advanced_option->optionitem_price ) . ' ' . wp_strip_all_tags( $ec_refund_lang->get_text( 'cart', 'cart_item_adjustment' ) ) . ')';
				} elseif ( isset( $advanced_option->optionitem_price_onetime ) && $advanced_option->optionitem_price_onetime > 0 ) {
					$ec_refund_adv_price = ' (+' . $ec_refund_cur->get_currency_display( $advanced_option->optionitem_price_onetime ) . ' ' . wp_strip_all_tags( $ec_refund_lang->get_text( 'cart', 'cart_order_adjustment' ) ) . ')';
				} elseif ( isset( $advanced_option->optionitem_price_onetime ) && $advanced_option->optionitem_price_onetime < 0 ) {
					$ec_refund_adv_price = ' (' . $ec_refund_cur->get_currency_display( $advanced_option->optionitem_price_onetime ) . ' ' . wp_strip_all_tags( $ec_refund_lang->get_text( 'cart', 'cart_order_adjustment' ) ) . ')';
				} elseif ( isset( $advanced_option->optionitem_price_override ) && $advanced_option->optionitem_price_override > -1 ) {
					$ec_refund_adv_price = ' (' . wp_strip_all_tags( $ec_refund_lang->get_text( 'cart', 'cart_item_new_price_option' ) ) . ' ' . $ec_refund_cur->get_currency_display( $advanced_option->optionitem_price_override ) . ')';
				}

				if ( 'file' === $advanced_option->option_type ) {
					$file_split     = explode( '/', (string) $advanced_option->option_value );
					$ec_upload_name = ( count( $file_split ) > 1 ) ? $file_split[ count( $file_split ) - 1 ] : $advanced_option->option_value;
					if ( $is_admin && class_exists( 'wp_easycart_admin_order_uploads' ) && ! wp_easycart_admin_order_uploads::file_available( $advanced_option->option_value ) ) {
						/* 6.0.0: the upload was not kept; say so rather than link to a missing file. */
						$ec_refund_adv_value = esc_html( $ec_upload_name ) . ' <em>(' . esc_html__( 'file not received', 'wp-easycart' ) . ')</em>';
					} elseif ( $is_admin && class_exists( 'wp_easycart_admin_order_uploads' ) ) {
						/* Admin copy: link the filename to the gated download ( login + order capability required; durable token so the link outlives a nonce ). */
						$ec_refund_adv_value = '<a href="' . esc_url( wp_easycart_admin_order_uploads::url( $ec_refund_item->orderdetail_id, $advanced_option->option_value, true ) ) . '" style="' . esc_attr( $ed::css( 'link' ) ) . '">' . esc_html( $ec_upload_name ) . '</a>';
					} else {
						$ec_refund_adv_value = esc_html( $ec_upload_name );
					}
					$ec_refund_adv_value .= esc_html( $ec_refund_adv_price );
				} elseif ( 'grid' === $advanced_option->option_type ) {
					$ec_refund_adv_value = esc_html( $advanced_option->optionitem_name . ' (' . $advanced_option->option_value . ')' . $ec_refund_adv_price );
				} else {
					$ec_refund_adv_value = esc_html( $advanced_option->option_value . $ec_refund_adv_price );
				}
				$ed::option_detail( wp_kses_post( $advanced_option->option_label ), $ec_refund_adv_value );
			}
		}

		/* Gift card print link / download link */
		if ( ! empty( $ec_refund_item->is_giftcard ) || ( ! empty( $ec_refund_item->is_download ) && $advanced_option_allow_download ) ) {
			$account_page_id = apply_filters( 'wp_easycart_account_page_id', get_option( 'ec_option_accountpage' ) );
			$account_page    = get_permalink( $account_page_id );
			if ( substr_count( $account_page, '?' ) ) {
				$permalink_divider = '&';
			} else {
				$permalink_divider = '?';
			}
			if ( ! empty( $ec_refund_item->is_giftcard ) && '' !== trim( (string) $ec_refund_item->giftcard_id ) && $this->is_approved ) { /* 6.0.4: no number yet = a Square gift card still being made */
				$ed::detail( '<a href="' . esc_url( get_site_url() . '?wpeasycarthook=print-giftcard&order_id=' . $this->order_id . '&orderdetail_id=' . $ec_refund_item->orderdetail_id . '&giftcard_id=' . $ec_refund_item->giftcard_id . ( ( '' != $this->guest_key ) ? '&ec_guest_key=' . $this->guest_key : '' ) ) . '" target="_blank" style="' . esc_attr( $ed::css( 'link' ) ) . '">' . wp_kses_post( $ec_refund_lang->get_text( 'account_order_details', 'account_orders_details_print_online' ) ) . '</a>', array( 'style' => 'padding-top:4px;' ) ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- link code kept as is.
			} elseif ( ! empty( $ec_refund_item->is_download ) ) {
				$ed::detail( '<a href="' . esc_url( wpeasycart_links()->get_account_page( 'order_details', array( 'order_id' => (int) $this->order_id ) ) ) . '" target="_blank" style="' . esc_attr( $ed::css( 'link' ) ) . '">' . wp_kses_post( $ec_refund_lang->get_text( 'account_order_details', 'account_orders_details_download' ) ) . '</a>', array( 'style' => 'padding-top:4px;' ) );
			}
		}

		/* Codes ( approved orders only ) */
		if ( ! empty( $ec_refund_item->include_code ) && $this->is_approved ) {
			$codes     = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_code WHERE ec_code.orderdetail_id = %d', $ec_refund_item->orderdetail_id ) );
			$code_list = array();
			foreach ( (array) $codes as $ec_refund_code ) {
				$code_list[] = $ec_refund_code->code_val;
			}
			$code_list = implode( ', ', $code_list );
			$ed::detail( wp_kses_post( $ec_refund_lang->get_text( 'account_order_details', 'account_orders_details_your_codes' ) ) . ' ' . esc_html( $code_list ) );
		}

		do_action( 'wp_easycart_email_receipt_optionitems', $ec_refund_item );

		$ed::item_end(
			array(
				'qty'        => $ec_refund_item->quantity,
				'unit_html'  => $ed::ltr( wp_strip_all_tags( (string) apply_filters( 'wp_easycart_cart_item_unit_price_display', $unit_price, $ec_refund_item->product_id ) ) ),
				'total_html' => $ed::ltr( $total_price ),
			)
		);
	}
	$ed::items_end();

	/* Totals */
	$ec_refund_canada   = get_option( 'ec_option_enable_easy_canada_tax' );
	$ec_refund_totals   = array();
	$ec_refund_totals[] = array( wp_kses_post( $ec_refund_lang->get_text( 'cart_success', 'cart_payment_complete_order_totals_subtotal' ) ), $ed::ltr( $subtotal ) );
	if ( $this->tip_total > 0 ) {
		$ec_refund_totals[] = array( wp_kses_post( $ec_refund_lang->get_text( 'cart_totals', 'cart_totals_tip' ) ), $ed::ltr( $tip ) );
	}
	if ( ( is_object( $tax_struct ) && $tax_struct->is_tax_enabled() && ! $ec_refund_canada ) || ( $ec_refund_canada && $this->tax_total > 0 ) ) {
		$ec_refund_totals[] = array( wp_kses_post( $ec_refund_lang->get_text( 'cart_success', 'cart_payment_complete_order_totals_tax' ) ), $ed::ltr( $tax ) );
	}
	if ( $has_shipping ) {
		$ec_refund_totals[] = array( wp_kses_post( $ec_refund_lang->get_text( 'cart_success', 'cart_payment_complete_order_totals_shipping' ) ), $ed::ltr( $shipping ) );
	}
	foreach ( $ec_refund_offer_summary as $ec_refund_offer_row ) {
		if ( ! isset( $ec_refund_offer_row['label'] ) || ! isset( $ec_refund_offer_row['amount'] ) || (float) $ec_refund_offer_row['amount'] <= 0 ) {
			continue;
		}
		$ec_refund_totals[] = array( esc_html( wp_easycart_order_discounts::display_label( $ec_refund_offer_row, 'refund' ) ), $ed::ltr( '-' . $ec_refund_cur->get_currency_display( (float) $ec_refund_offer_row['amount'] ) ) );
	}
	if ( 0 != $this->discount_total ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- numeric string from the database.
		$ec_refund_totals[] = array( wp_kses_post( $ec_refund_lang->get_text( 'cart_success', 'cart_payment_complete_order_totals_discount' ) ), $ed::ltr( '-' . $discount ) );
	}
	if ( $has_duty ) {
		$ec_refund_totals[] = array( wp_kses_post( $ec_refund_lang->get_text( 'cart_success', 'cart_payment_complete_order_totals_duty' ) ), $ed::ltr( $duty ) );
	}
	if ( ( is_object( $tax_struct ) && $tax_struct->is_vat_enabled() ) || ( isset( $this->vat_total ) && 0 != (float) $this->vat_total ) ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- a float compare; 6.0.9: VAT from a tax service with the store's own VAT off.
		$ec_refund_totals[] = array( wp_kses_post( $ec_refund_lang->get_text( 'cart_success', 'cart_payment_complete_order_totals_vat' ) ) . esc_html( $vat_rate ) . '%', $ed::ltr( $vat ) );
	}
	foreach ( array(
		'gst' => array( $gst, $gst_rate ),
		'pst' => array( $pst, $pst_rate ),
		'hst' => array( $hst, $hst_rate ),
	) as $ec_refund_ca_key => $ec_refund_ca ) {
		if ( $ec_refund_ca[0] > 0 ) {
			$ec_refund_ca_label = function_exists( 'wp_easycart_canada_tax_label' ) ? wp_easycart_canada_tax_label( $ec_refund_ca_key, $this->shipping_state ) : strtoupper( $ec_refund_ca_key );
			$ec_refund_totals[] = array( esc_html( $ec_refund_ca_label . ' (' . $ec_refund_ca[1] . '%)' ), $ed::money( $ec_refund_ca[0] ) );
		}
	}
	if ( isset( $this->order_fees ) && is_array( $this->order_fees ) ) {
		foreach ( $this->order_fees as $order_fee ) {
			$ec_refund_totals[] = array( esc_html( $order_fee->fee_label ), $ed::money( $order_fee->fee_total ) );
		}
	}
	$ed::totals( $ec_refund_totals, array( wp_kses_post( $ec_refund_lang->get_text( 'cart_success', 'cart_payment_complete_order_totals_grand_total' ) ), $ed::ltr( $total ) ) );

	/* Balance and refund */
	$ec_refund_after = array();
	if ( 14 == $this->orderstatus_id ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- numeric string from the database.
		$ec_refund_after[] = array(
			'label' => wp_kses_post( $ec_refund_lang->get_text( 'cart_success', 'cart_payment_complete_order_totals_balance_left' ) ),
			'value' => $ed::ltr( $total ),
			'tone'  => 'strong',
		);
	} elseif ( 15 == $this->orderstatus_id ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- numeric string from the database.
		$ec_refund_after[] = array(
			'label' => wp_kses_post( $ec_refund_lang->get_text( 'cart_success', 'cart_payment_complete_order_totals_balance_left' ) ),
			'value' => $ed::money( 0.00 ),
			'tone'  => 'strong',
		);
	}
	if ( $this->refund_total > 0 ) {
		$ec_refund_after[] = array(
			'label' => wp_kses_post( $ec_refund_lang->get_text( 'account_order_details', 'account_orders_details_refund_total_short' ) ),
			'value' => '<strong>' . $ed::ltr( '-' . $refund ) . '</strong>',
			'tone'  => 'danger',
		);
	}
	if ( $ec_refund_after ) {
		$ed::totals( $ec_refund_after );
	}

	/* Notes */
	$ed::section_start(
		array(
			'top'    => 12,
			'bottom' => 8,
		)
	);
	if ( $ec_refund_show( 'order_notes' ) && get_option( 'ec_option_user_order_notes' ) && '' !== trim( (string) $this->order_customer_notes ) ) {
		$ed::label( wp_kses_post( $ec_refund_lang->get_text( 'cart_payment_information', 'cart_payment_information_order_notes_title' ) ) );
		$ed::card_start( array( 'padding' => '12px 14px' ) );
		echo nl2br( esc_html( wp_unslash( $this->order_customer_notes ) ) );
		$ed::card_end();
	}
	do_action( 'wpeasycart_email_receipt_order_notes_after', $this->order_id );
	$this->display_order_customer_email_notes();
	$ed::section_end();
}

$ed::close( ( class_exists( 'wp_easycart_documents' ) && is_array( $ec_refund_doc ) ) ? wp_easycart_documents::close_args( 'refund', $ec_refund_doc ) : array() );
