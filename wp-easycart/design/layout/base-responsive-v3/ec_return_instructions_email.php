<?php
/**
 * Return instructions ( Settings › Documents › Return instructions, 6.0.8 ): how a customer sends items back, from the store's
 * return policy ( Settings › Search & AI › Returns ): by when, how, where to, who pays the return shipping and what they get
 * back, with the items picked when it was sent and a note from the store. WP EasyCart PRO sends it from an order's Send Email.
 *
 * Rendered by wp_easycart_documents::render( 'return_instructions', ... ) with $document ( wp_easycart_document ): the order,
 * its lines ( or the ones picked ), the profile's switches ( $document->show() ) and $document->args['note']. Words are the
 * documents phrases return_* ( wp_easycart_return_instructions::text() ). Copy this file to your wp-easycart-data layout folder
 * to customise it; the file name must stay the same.
 *
 * @since 6.0.8
 * @package wp-easycart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! class_exists( 'wp_easycart_email_design' ) ) {
	require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-email-design.php';
}
if ( ! class_exists( 'wp_easycart_return_instructions' ) ) {
	return;
}
if ( ! isset( $document ) || ! ( $document instanceof wp_easycart_document ) ) {
	$document = new wp_easycart_document( 'return_instructions', isset( $order_id ) ? (int) $order_id : 0, wp_easycart_documents::resolve( 'return_instructions', '', array(), isset( $order_id ) ? (int) $order_id : 0 ) );
}
if ( ! $document->order ) {
	return;
}

$ed          = 'wp_easycart_email_design';
$ec_ri       = 'wp_easycart_return_instructions';
$ec_ri_lang  = wp_easycart_language();
$ec_ri_order = $document->order;
$ec_ri_id    = (int) $ec_ri_order->order_id;
$ec_ri_pol   = $ec_ri::policy();
$ec_ri_note  = isset( $document->args['note'] ) ? trim( (string) $document->args['note'] ) : '';
$ec_ri_name  = trim( (string) $ec_ri_order->billing_first_name );
$ec_ri_mail  = in_array( 'mail', $ec_ri_pol['methods'], true );

$ed::open(
	wp_easycart_documents::open_args(
		'return_instructions',
		$document->fields,
		array(
			'title'     => $ec_ri::subject( $ec_ri_id ),
			'preheader' => $ec_ri::plain( 'return_heading' ),
		)
	)
);

/* Heading and first line */
$ed::section_start( array( 'top' => 20 ) );
$ed::heading( $ec_ri::text( 'return_heading' ) );
$ed::paragraph( '' !== $ec_ri_name ? $ec_ri::text( 'return_intro', array( 'name' => $ec_ri_name, 'order_id' => (string) $ec_ri_id ) ) : $ec_ri::text( 'return_intro_no_name', array( 'order_id' => (string) $ec_ri_id ) ) );

/* Order number and the last day to send it */
$ec_ri_by = '';
if ( $document->show( 'deadline' ) ) {
	$ec_ri_deadline = $ec_ri::deadline( $ec_ri_order );
	if ( $ec_ri_deadline > 0 ) {
		$ec_ri_by = esc_html( wp_date( (string) get_option( 'date_format' ), $ec_ri_deadline ) );
	} elseif ( 'finite' === $ec_ri_pol['policy'] ) {
		$ec_ri_by = $ec_ri::text( 'return_window_days', array( 'days' => (string) $ec_ri_pol['days'] ) );
	} elseif ( 'unlimited' === $ec_ri_pol['policy'] ) {
		$ec_ri_by = $ec_ri::text( 'return_window_any' );
	}
}
$ed::key_values(
	array(
		array(
			'label' => wp_easycart_documents::text( 'order_number', __( 'Order', 'wp-easycart' ) ),
			'value' => $document->show( 'order_number' ) ? esc_html( '#' . $ec_ri_id ) : '',
			'mono'  => true,
		),
		array(
			'label' => wp_easycart_documents::text( 'order_date', __( 'Date', 'wp-easycart' ) ),
			'value' => $document->show( 'order_number' ) ? esc_html( $document->date() ) : '',
		),
		array(
			'label' => $ec_ri::text( 'return_by_label' ),
			'value' => $ec_ri_by,
		),
	)
);
$ed::section_end();

/* The items to send back, without prices */
if ( $document->show( 'items' ) && $document->lines ) {
	$ed::section_start( array( 'top' => 4 ) );
	$ed::label( $ec_ri::text( 'return_items_title' ) );
	$ed::section_end();
	$ed::items_start(
		array(
			'product' => wp_kses_post( $ec_ri_lang->get_text( 'cart_success', 'cart_payment_complete_details_header_1' ) ),
			'qty'     => wp_kses_post( $ec_ri_lang->get_text( 'cart_success', 'cart_payment_complete_details_header_2' ) ),
		)
	);
	foreach ( $document->lines as $ec_ri_line ) {
		$ed::item_start(
			array(
				'image_url'   => $document->show( 'image' ) ? $document->image_url( $ec_ri_line ) : '',
				'image_alt'   => $ec_ri_lang->convert_text( $ec_ri_line->title ),
				'image_width' => 64,
				'title_html'  => wp_easycart_escape_html( $ec_ri_lang->convert_text( $ec_ri_line->title ) ),
			)
		);
		if ( $document->show( 'sku' ) && '' !== (string) $ec_ri_line->model_number ) {
			$ed::detail( esc_html( $ec_ri_line->model_number ), array( 'nolink' => true ) );
		}
		if ( $document->show( 'options' ) ) {
			foreach ( $document->options( $ec_ri_line ) as $ec_ri_option ) {
				$ed::option_detail( esc_html( $ec_ri_option['label'] ), esc_html( $ec_ri_option['value'] ) );
			}
		}
		do_action( 'wp_easycart_return_instructions_line_item', $ec_ri_line, $document );
		$ed::item_end( array( 'qty' => $ec_ri_line->quantity ) );
	}
	$ed::items_end();
}

/* How to send it back, where to and who pays the postage */
$ed::section_start( array( 'top' => 16 ) );
if ( $document->show( 'methods' ) ) {
	$ed::label( $ec_ri::text( 'return_how_title' ) );
	if ( $ec_ri_mail ) {
		$ed::paragraph( $ec_ri::text( 'return_how_mail' ) );
	}
	if ( in_array( 'store', $ec_ri_pol['methods'], true ) ) {
		$ed::paragraph( $ec_ri::text( 'return_how_store' ) );
	}
}
$ec_ri_address = ( $ec_ri_mail && $document->show( 'address' ) ) ? $ec_ri::address_lines() : array();
if ( $ec_ri_address ) {
	$ed::label( $ec_ri::text( 'return_address_title' ) );
	$ed::card_start( array( 'padding' => '12px 16px' ) );
	echo implode( '<br />', array_map( 'esc_html', $ec_ri_address ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each line escaped.
	$ed::card_end();
}
if ( $ec_ri_mail && $document->show( 'fees' ) ) {
	if ( 'flat' === $ec_ri_pol['fees'] && $ec_ri_pol['fee_amount'] > 0 ) {
		$ed::paragraph( $ec_ri::text( 'return_fees_flat', array( 'amount' => array( 'html' => $ed::money( (float) $ec_ri_pol['fee_amount'] ) ) ) ), array( 'margin' => '12px 0 0 0' ) );
	} elseif ( 'customer' === $ec_ri_pol['fees'] ) {
		$ed::paragraph( $ec_ri::text( 'return_fees_customer' ), array( 'margin' => '12px 0 0 0' ) );
	} elseif ( 'free' === $ec_ri_pol['fees'] ) {
		$ed::paragraph( $ec_ri::text( 'return_fees_free' ), array( 'margin' => '12px 0 0 0' ) );
	}
}
$ed::section_end();

/* What they get back */
if ( $document->show( 'outcome' ) && $ec_ri_pol['outcomes'] ) {
	$ed::section_start( array( 'top' => 12 ) );
	$ed::label( $ec_ri::text( 'return_outcome_title' ) );
	$ec_ri_out = array();
	foreach ( $ec_ri_pol['outcomes'] as $ec_ri_outcome ) {
		$ec_ri_out[] = '&bull; ' . $ec_ri::text( 'return_outcome_' . $ec_ri_outcome );
	}
	$ed::paragraph( implode( '<br />', $ec_ri_out ) );
	$ed::section_end();
}

/* The store's note, the policy link, closing */
$ed::section_start(
	array(
		'top'    => 12,
		'bottom' => 8,
	)
);
if ( $document->show( 'note' ) && '' !== $ec_ri_note ) {
	$ed::label( $ec_ri::text( 'refund_note_title', array( 'store' => class_exists( 'wp_easycart_refund_email' ) ? wp_easycart_refund_email::store_name() : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) ) ) );
	$ed::card_start(
		array(
			'padding'    => '12px 14px',
			'background' => '#f1f8f7',
		)
	);
	echo nl2br( esc_html( $ec_ri_note ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped, then line breaks.
	$ed::card_end();
}
if ( $document->show( 'policy_link' ) && '' !== $ec_ri_pol['url'] ) {
	$ed::paragraph( '<a href="' . esc_url( $ec_ri_pol['url'] ) . '" target="_blank" style="' . esc_attr( $ed::css( 'link' ) ) . '">' . $ec_ri::text( 'refund_returns_link' ) . '</a>', array( 'margin' => '12px 0 0 0' ) );
}
$ed::paragraph( $ec_ri::text( 'return_closing' ), array( 'margin' => '12px 0 0 0' ) );
$ed::section_end();

do_action( 'wp_easycart_return_instructions_after', $document );

$ed::close( wp_easycart_documents::close_args( 'return_instructions', $document->fields, array( 'signature_text' => false ) ) );
