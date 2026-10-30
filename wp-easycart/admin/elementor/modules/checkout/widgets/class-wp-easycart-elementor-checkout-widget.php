<?php
/**
 * Checkout ( wp_easycart_checkout, 6.0.2 ): EasyCart's checkout on the cart page ( the classic checkout in steps, or the
 * one-page checkout when wp_easycart_onepage_active() ), drawn by load_ec_cart() with every gateway, 3-D Secure and
 * redirect return as always, and styled here: section headings, fields, choices, buttons, the order summary, gift options
 * and messages. The editor shows a sample checkout.
 *
 * WP EasyCart PRO ( WP_EasyCart_Elementor_Checkout_Widget_Pro, same name ) fills the two locked sections: the layout
 * ( order summary position; coupon, gift card, gift options, order notes and express buttons shown or hidden; text between
 * sections ) and the totals lines. It never moves or splits the checkout: one form, one Place order.
 *
 * @package  Wp_Easycart_Elementor
 * @since    6.0.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-wp-easycart-elementor-checkout-controls.php';

if ( ! class_exists( 'WP_EasyCart_Elementor_Checkout_Widget' ) && class_exists( 'WP_EasyCart_Elementor_Widget_Base' ) ) :

	/**
	 * Checkout widget.
	 */
	class WP_EasyCart_Elementor_Checkout_Widget extends WP_EasyCart_Elementor_Widget_Base {

		use WP_EasyCart_Elementor_Checkout_Controls;

		/**
		 * Panel category.
		 *
		 * @var string
		 */
		protected static $ec_category = 'checkout';

		/**
		 * Help page.
		 *
		 * @var string
		 */
		protected static $ec_help = 'checkout';

		/**
		 * Widget name ( stored in saved pages ).
		 *
		 * @return string
		 */
		public function get_name() {
			return 'wp_easycart_checkout';
		}

		/**
		 * Widget title.
		 *
		 * @return string
		 */
		public function get_title() {
			return __( 'Checkout', 'wp-easycart' );
		}

		/**
		 * Panel icon.
		 *
		 * @return string
		 */
		public function get_icon() {
			return 'eicon-checkout';
		}

		/**
		 * Search keywords.
		 *
		 * @return array
		 */
		protected function ec_keywords() {
			return array( 'checkout', 'payment', 'one page checkout', 'place order', 'woocommerce checkout' );
		}

		/**
		 * Styles this widget loads.
		 *
		 * @return array
		 */
		public function get_style_depends() {
			return array_merge( parent::get_style_depends(), array( WP_EasyCart_Elementor_Checkout_Module::STYLE ) );
		}

		/**
		 * Scripts this widget loads.
		 *
		 * @return array
		 */
		public function get_script_depends() {
			return array_merge( parent::get_script_depends(), array( WP_EasyCart_Elementor_Checkout_Module::SCRIPT ) );
		}

		/**
		 * Saved into post_content: EasyCart loads its payment scripts for pages that carry [ec_cart] ( once per document,
		 * shared with the Cart widget ).
		 *
		 * @return string
		 */
		protected function plain_content_shortcode() {
			return WP_EasyCart_Elementor_Checkout_Module::plain_cart_shortcode();
		}

		/** Controls. */
		protected function register_controls() {
			$onepage = function_exists( 'wp_easycart_onepage_active' ) && wp_easycart_onepage_active();
			$this->start_controls_section(
				'ec_checkout_section',
				array(
					'label' => __( 'Checkout', 'wp-easycart' ),
					'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
				)
			);
			$this->add_control(
				'ec_checkout_note',
				array(
					'type'            => \Elementor\Controls_Manager::RAW_HTML,
					'raw'             => esc_html( $onepage ? __( 'Shows your one-page checkout on your cart page.', 'wp-easycart' ) : __( 'Shows your checkout in steps ( details, shipping, payment ) on your cart page.', 'wp-easycart' ) )
						. ' <a href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=checkout' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Checkout settings', 'wp-easycart' ) . '</a>',
					'content_classes' => 'elementor-descriptor',
				)
			);
			$this->add_control(
				'ec_show_steps',
				array(
					'label'        => __( 'Checkout steps', 'wp-easycart' ),
					'type'         => \Elementor\Controls_Manager::SWITCHER,
					'label_on'     => __( 'Show', 'wp-easycart' ),
					'label_off'    => __( 'Hide', 'wp-easycart' ),
					'return_value' => 'yes',
					'default'      => 'yes',
					'description'  => __( 'The line of steps above the checkout.', 'wp-easycart' ),
				)
			);
			/* 6.0.6: the classic checkout's sample shows one step at a time, as shoppers see it ( ec_render_classic_sample() ). */
			if ( $onepage ) {
				$preview = array(
					'checkout' => __( 'A sample checkout', 'wp-easycart' ),
					'empty'    => __( 'The empty cart', 'wp-easycart' ),
				);
			} else {
				$preview = array( 'checkout' => __( 'The checkout details step', 'wp-easycart' ) );
				if ( $this->ec_sample_ships() ) {
					$preview['shipping'] = __( 'The shipping step', 'wp-easycart' );
				}
				$preview['payment'] = __( 'The payment step', 'wp-easycart' );
				$preview['empty']   = __( 'The empty cart', 'wp-easycart' );
			}
			$this->add_control(
				'ec_preview',
				array(
					'label'       => __( 'Show in the editor', 'wp-easycart' ),
					'type'        => \Elementor\Controls_Manager::SELECT,
					'default'     => 'checkout',
					'options'     => $preview,
					'separator'   => 'before',
					'description' => __( 'Only while you edit. Shoppers see their own checkout.', 'wp-easycart' ),
				)
			);
			$this->end_controls_section();

			$this->ec_empty_cart_controls();
			$this->ec_register_pro_controls();
			$this->ec_text_override_section(
				'ec_texts_section',
				__( 'Texts', 'wp-easycart' ),
				array( 'contact', 'cart_login_title', 'cart_shipping_information_title', 'cart_billing_information_title', 'billing_address', 'cart_shipping_method_title', 'cart_payment_information_payment_method', 'cart_payment_information_order_notes_title', 'cart_payment_information_review_title', 'order_summary', 'your_cart_title', 'cart_totals_title', 'cart_enter_coupon', 'cart_simple_apply', 'cart_apply_coupon', 'cart_enter_gift_code', 'cart_redeem_gift_card', 'cart_payment_information_submit_order_button', 'cart_title', 'cart_checkout_details_title', 'cart_submit_payment_title', 'cart_header_column3', 'cart_header_column4', 'cart_header_column5', 'cart_checkout', 'cart_continue_shopping', 'checkout_note', 'remove' )
			);
			$this->ec_register_style_controls();
		}

		/**
		 * The layout and totals sections ( WP EasyCart PRO ): locked here.
		 */
		protected function ec_register_pro_controls() {
			$this->ec_locked_section(
				'ec_sections_section',
				__( 'Layout and sections', 'wp-easycart' ),
				'checkout_sections',
				__( 'Place the order summary beside, above or below the checkout, choose which extras show ( coupon, gift card, gift options, order notes, express buttons ) and add your own text, HTML or saved templates between the checkout\'s sections.', 'wp-easycart' ),
				array( __( 'Order summary position', 'wp-easycart' ), __( 'Coupon, gift card and gift options', 'wp-easycart' ), __( 'Order notes and express buttons', 'wp-easycart' ), __( 'Text between sections', 'wp-easycart' ) )
			);
			$this->ec_locked_section(
				'ec_totals_section',
				__( 'Totals lines', 'wp-easycart' ),
				'checkout_sections',
				__( 'Choose which lines the order totals show: hide the shipping or tax line. The grand total always shows at checkout.', 'wp-easycart' ),
				array( __( 'Shipping line', 'wp-easycart' ), __( 'Tax line', 'wp-easycart' ) )
			);
		}

		/** Style tab. */
		protected function ec_register_style_controls() {
			$this->start_controls_section(
				'layout_style',
				array(
					'label' => __( 'Layout', 'wp-easycart' ),
					'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
				)
			);
			$this->add_responsive_control(
				'layout_summary_width',
				array(
					'label'       => __( 'Order summary width', 'wp-easycart' ),
					'type'        => \Elementor\Controls_Manager::SLIDER,
					'size_units'  => array( '%' ),
					'range'       => array(
						'%' => array(
							'min' => 20,
							'max' => 100,
						),
					),
					'description' => __( '100% puts the summary under the checkout.', 'wp-easycart' ),
					/* 6.0.6: also the summary box of a classic-checkout cart page in the Modern look ( WP_EasyCart_Elementor_Checkout_Module::cart_page_look() ). */
					'selectors'   => array(
						'{{WRAPPER}} .ec_cart_right' => 'width: {{SIZE}}%;',
						'{{WRAPPER}} .ec_cart_left:not(.ec_cart_full)' => 'width: calc( 100% - {{SIZE}}% );',
						'{{WRAPPER}} .ec_cart_modern_summary' => 'flex-basis: {{SIZE}}%; max-width: {{SIZE}}%;',
					),
				)
			);
			/* --wpec-el-col-gap and --wpec-el-col-divider: WP EasyCart PRO's summary on the left reads them ( round 11 ). */
			$this->add_responsive_control(
				'layout_gap',
				array(
					'label'      => __( 'Space between columns', 'wp-easycart' ),
					'type'       => \Elementor\Controls_Manager::SLIDER,
					'size_units' => array( 'px' ),
					'range'      => array(
						'px' => array(
							'min' => 0,
							'max' => 80,
						),
					),
					'selectors'  => array(
						'{{WRAPPER}}'                => '--wpec-el-col-gap: {{SIZE}}{{UNIT}};',
						'{{WRAPPER}} .ec_cart_left'  => 'padding-right: {{SIZE}}{{UNIT}};',
						'{{WRAPPER}} .ec_cart_right' => 'padding-left: {{SIZE}}{{UNIT}};',
						'{{WRAPPER}} .ec_cart_modern_bottom' => 'column-gap: {{SIZE}}{{UNIT}};',
					),
				)
			);
			$this->ec_divider_control( 'layout_divider_color', '.ec_cart_left', 'right', array( '' => '--wpec-el-col-divider: {{VALUE}};' ) );
			$this->end_controls_section();

			$this->ec_box_section( 'form_box', __( 'Checkout column', 'wp-easycart' ), '.ec_cart_left:not(.ec_cart_full)' );

			$this->start_controls_section(
				'steps_style',
				array(
					'label'     => __( 'Checkout steps', 'wp-easycart' ),
					'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
					'condition' => array( 'ec_show_steps' => 'yes' ),
				)
			);
			/* Round 11: EasyCart sets the one-page steps' size with !important. */
			$this->ec_text_controls(
				'steps',
				'.ec_cart_breadcrumb, .ec_cart_breadcrumb_item_v2',
				array(
					'font_var'  => true,
					'color_var' => 'wpec-el-steps-color',
					'hover'     => true,
					'important' => array( 'font_size' ),
				)
			);
			$this->ec_steps_extra_controls();
			$this->end_controls_section();

			$this->ec_text_section(
				'headings',
				__( 'Section headings', 'wp-easycart' ),
				'.ec_cart_header',
				array(
					'typography' => \Elementor\Core\Kits\Documents\Tabs\Global_Typography::TYPOGRAPHY_PRIMARY,
					'color'      => \Elementor\Core\Kits\Documents\Tabs\Global_Colors::COLOR_PRIMARY,
					'font_var'   => true,
					'spacing'    => true,
					'align'      => true,
				)
			);
			$this->start_controls_section(
				'headings_line_style',
				array(
					'label' => __( 'Heading lines', 'wp-easycart' ),
					'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
				)
			);
			$this->ec_divider_control( 'headings_divider', '.ec_cart_header:not(.ec_cart_header_no_border)', 'bottom' );
			$this->add_responsive_control(
				'headings_divider_width',
				array(
					'label'      => __( 'Line thickness', 'wp-easycart' ),
					'type'       => \Elementor\Controls_Manager::SLIDER,
					'size_units' => array( 'px' ),
					'range'      => array(
						'px' => array(
							'min' => 0,
							'max' => 10,
						),
					),
					'selectors'  => array( '{{WRAPPER}} .ec_cart_header:not(.ec_cart_header_no_border)' => 'border-bottom-width: {{SIZE}}{{UNIT}};' ),
				)
			);
			$this->add_control(
				'headings_divider_style',
				array(
					'label'     => __( 'Line style', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::SELECT,
					'default'   => '',
					'options'   => array(
						''       => __( 'Default', 'wp-easycart' ),
						'solid'  => __( 'Solid', 'wp-easycart' ),
						'dashed' => __( 'Dashed', 'wp-easycart' ),
						'dotted' => __( 'Dotted', 'wp-easycart' ),
						'none'   => __( 'None', 'wp-easycart' ),
					),
					'selectors' => array( '{{WRAPPER}} .ec_cart_header:not(.ec_cart_header_no_border)' => 'border-bottom-style: {{VALUE}};' ),
				)
			);
			$this->end_controls_section();

			$this->ec_fields_section(
				'fields',
				__( 'Fields', 'wp-easycart' ),
				'.ec_cart_input_row label:not(.ec_cart_full_radio):not(.ec_cart_check_label)', /* 6.0.4: the terms / newsletter words keep their own look */
				'.ec_cart_input_row input:not([type="checkbox"]):not([type="radio"]):not([type="button"]):not([type="submit"]), .ec_cart_input_row select, .ec_cart_input_row textarea, .ec_cart_box_section input[type="text"], #ec_order_notes',
				array(),
				array(
					'rows'      => '.ec_cart_input_row, .ec_cart_input_row_flex',
					'columns'   => '.ec_cart_input_row > .ec_cart_input_right_half',
					'flex_rows' => '.ec_cart_input_row_flex',
					'choices'   => 'input[type="checkbox"], input[type="radio"]',
				)
			);

			// Round 11: the chosen shipping method's grey is EasyCart's own ( .ec_method_selected ), and billing rows join in.
			// 6.0.6: and the classic payment step's choices ( .ec_cart_option_row ), which the editor sample now draws as the page does.
			$rows = '.ec_cart_shipping_method_row, .ec_cart_payment_table_row, .ec_cart_billing_table_row, .ec_cart_review_row, .ec_cart_option_row';
			$this->start_controls_section(
				'options_style',
				array(
					'label' => __( 'Shipping and payment choices', 'wp-easycart' ),
					'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
				)
			);
			$this->ec_text_controls( 'options', $rows, array( 'font_var' => true ) );
			$this->add_control(
				'options_background',
				array(
					'label'     => __( 'Background color', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .ec_cart_shipping_method_row, {{WRAPPER}} .ec_cart_payment_table_row, {{WRAPPER}} .ec_cart_billing_table_row, {{WRAPPER}} .ec_cart_review_box, {{WRAPPER}} .ec_cart_option_row' => 'background-color: {{VALUE}};' ),
				)
			);
			$this->add_control(
				'options_selected_background',
				array(
					'label'     => __( 'Chosen background color', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .ec_cart_payment_table_row.ec_payment_row_selected, {{WRAPPER}} .ec_cart_option_row.ec_payment_row_selected, {{WRAPPER}} .ec_cart_shipping_table .ec_cart_shipping_method_row.ec_method_selected, {{WRAPPER}} .ec_cart_billing_table .ec_cart_billing_table_row.ec_billing_row_selected, {{WRAPPER}} .ec_cart_billing_table .ec_cart_billing_table_address' => 'background-color: {{VALUE}};' ),
				)
			);
			$this->add_control(
				'options_selected_color',
				array(
					'label'     => __( 'Chosen text colour', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .ec_cart_payment_table_row.ec_payment_row_selected, {{WRAPPER}} .ec_cart_option_row.ec_payment_row_selected, {{WRAPPER}} .ec_cart_shipping_table .ec_cart_shipping_method_row.ec_method_selected, {{WRAPPER}} .ec_cart_billing_table .ec_cart_billing_table_row.ec_billing_row_selected' => 'color: {{VALUE}};' ),
				)
			);
			$this->ec_divider_control( 'options_border', '.ec_cart_shipping_method_row, .ec_cart_payment_table_row, .ec_cart_billing_table_row, .ec_cart_review_box, .ec_cart_review_row, .ec_cart_shipping_table, .ec_cart_payment_table, .ec_cart_billing_table, .ec_cart_option_row', '' );
			$this->add_responsive_control(
				'options_radius',
				array(
					'label'      => __( 'Box border radius', 'wp-easycart' ),
					'type'       => \Elementor\Controls_Manager::SLIDER,
					'size_units' => array( 'px' ),
					'range'      => array(
						'px' => array(
							'min' => 0,
							'max' => 30,
						),
					),
					'selectors'  => array( '{{WRAPPER}} .ec_cart_shipping_table, {{WRAPPER}} .ec_cart_payment_table, {{WRAPPER}} .ec_cart_billing_table, {{WRAPPER}} .ec_cart_review_box' => 'border-radius: {{SIZE}}{{UNIT}}; overflow: hidden;' ),
				)
			);
			$this->add_responsive_control(
				'options_padding',
				array(
					'label'      => __( 'Row padding', 'wp-easycart' ),
					'type'       => \Elementor\Controls_Manager::DIMENSIONS,
					'size_units' => array( 'px', 'em' ),
					/* 6.0.6: a classic payment choice's label fills its row ( ec-store.css: its margins undo the row's padding ), so it follows. */
					'selectors'  => array(
						'{{WRAPPER}} .ec_cart_shipping_table .ec_cart_shipping_method_row, {{WRAPPER}} .ec_cart_payment_table_row, {{WRAPPER}} .ec_cart_billing_table_row, {{WRAPPER}} .ec_cart_option_row' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
						'{{WRAPPER}} .ec_cart_option_row > .ec_cart_option_label' => 'margin: -{{TOP}}{{UNIT}} -{{RIGHT}}{{UNIT}} -{{BOTTOM}}{{UNIT}} -{{LEFT}}{{UNIT}}; padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					),
				)
			);
			$this->end_controls_section();

			$this->ec_button_section(
				'buttons',
				__( 'Buttons', 'wp-easycart' ),
				'.ec_cart_button, .ec_cart_button_row input[type="submit"], .ec_cart_button_row input[type="button"]',
				array(
					'vars'     => 'btn',
					'font_var' => true,
					'working'  => '.ec_cart_button_working',
				)
			);
			$this->ec_place_order_section();

			$this->ec_text_section(
				'links',
				__( 'Links', 'wp-easycart' ),
				'.ec_cart_bottom_nav_back, .ec_cart_show_cart a, .ec_cart_login_header_link a, a.ec_cart_login_header_link, .ec_cart_review_button > a, .ec_cart_create_account_row_v2 > a, .ec_cart_address_change a, .ec_cart_button_row a.ec_account_login_link, .ec_cart_button_row a.ec_account_login_cancel_link',
				array(
					'font_var'  => true,
					'hover'     => true,
					'important' => array( 'font_size' ),
					'color'     => '',
				)
			);

			$this->start_controls_section(
				'summary_box_style',
				array(
					'label' => __( 'Order summary', 'wp-easycart' ),
					'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
				)
			);
			$this->ec_box_controls( 'summary_box', '.ec_cart_right, .ec_cart_modern_summary' ); /* 6.0.6: the cart page's summary box in the Modern look too */
			$this->add_responsive_control(
				'summary_image_width',
				array(
					'label'      => __( 'Image width', 'wp-easycart' ),
					'type'       => \Elementor\Controls_Manager::SLIDER,
					'size_units' => array( 'px' ),
					'range'      => array(
						'px' => array(
							'min' => 20,
							'max' => 160,
						),
					),
					'separator'  => 'before',
					'selectors'  => array( '{{WRAPPER}} .ec_cart_image_row_v2, {{WRAPPER}} .ec_cart_image_row_v2 img' => 'width: {{SIZE}}{{UNIT}}; min-width: {{SIZE}}{{UNIT}};' ),
				)
			);
			$this->add_responsive_control(
				'summary_image_radius',
				array(
					'label'      => __( 'Image border radius', 'wp-easycart' ),
					'type'       => \Elementor\Controls_Manager::SLIDER,
					'size_units' => array( 'px', '%' ),
					'selectors'  => array( '{{WRAPPER}} .ec_cart_image_row_v2 img' => 'border-radius: {{SIZE}}{{UNIT}};' ),
				)
			);
			$this->add_control(
				'summary_items_heading',
				array(
					'label'     => __( 'Products', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::HEADING,
					'separator' => 'before',
				)
			);
			$this->ec_text_controls( 'summary_items', '.ec_cart_price_row_label_v2, .ec_cart_price_row_total_v2, .ec_cart_right .ec_cart_price_row[class*="ec_cart_price_row_cartitem_"] .ec_cart_price_row_label', array( 'font_var' => true ) );
			$this->add_responsive_control(
				'summary_items_gap',
				array(
					'label'      => __( 'Space between products', 'wp-easycart' ),
					'type'       => \Elementor\Controls_Manager::SLIDER,
					'size_units' => array( 'px' ),
					'range'      => array(
						'px' => array(
							'min' => 0,
							'max' => 40,
						),
					),
					'selectors'  => array( '{{WRAPPER}} .ec_cart_price_row_v2' => 'padding-top: {{SIZE}}{{UNIT}}; padding-bottom: {{SIZE}}{{UNIT}};' ),
				)
			);
			$this->add_control(
				'summary_lines_heading',
				array(
					'label'     => __( 'Totals lines', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::HEADING,
					'separator' => 'before',
				)
			);
			$this->ec_text_controls( 'summary_lines', '.ec_cart_price_row_label, .ec_cart_price_row_total', array( 'font_var' => true ) );
			$this->ec_divider_control( 'summary_lines_divider', '.ec_cart_price_row, .ec_cart_price_row_v2', 'bottom' );
			$this->ec_totals_split_controls( 'summary_lines', '.ec_cart_price_row_label', '.ec_cart_price_row_total' );
			$this->add_control(
				'summary_total_heading',
				array(
					'label'     => __( 'Grand total', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::HEADING,
					'separator' => 'before',
				)
			);
			/* Round 11: #ec_cart_total ( EasyCart's bold weight by id ) is named too, so the weight applies. */
			$this->ec_text_controls(
				'summary_total',
				'.ec_cart_price_row.ec_order_total .ec_cart_price_row_label, .ec_cart_price_row.ec_order_total .ec_cart_price_row_total, #ec_cart_total',
				array(
					'typography' => \Elementor\Core\Kits\Documents\Tabs\Global_Typography::TYPOGRAPHY_PRIMARY,
					'font_var'   => true,
				)
			);
			$this->add_control(
				'summary_edit_heading',
				array(
					'label'     => __( '"Edit cart" link', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::HEADING,
					'separator' => 'before',
				)
			);
			$this->add_control(
				'summary_hide_edit',
				array(
					'label'        => __( 'Hide the link', 'wp-easycart' ),
					'type'         => \Elementor\Controls_Manager::SWITCHER,
					'return_value' => 'yes',
					'default'      => '',
					/* 6.0.6: and the classic checkout's, beside the summary's heading ( ec_checkout_summary.php ). */
					'selectors'    => array( '{{WRAPPER}} .ec_cart_right .ec_cart_show_cart, {{WRAPPER}} .ec_cart_mobile_summary .ec_cart_show_cart, {{WRAPPER}} .ec_checkout_summary .ec_checkout_summary_edit' => 'display: none !important;' ),
					'description'  => __( 'The link back to the cart in the checkout\'s order summary.', 'wp-easycart' ),
				)
			);
			$this->ec_text_controls(
				'summary_edit',
				'.ec_cart_show_cart a, .ec_checkout_summary .ec_checkout_summary_edit',
				array(
					'font_var'  => true,
					'hover'     => true,
					'important' => array( 'font_size' ),
					'color'     => '',
				)
			);
			$this->add_control(
				'summary_mobile_heading',
				array(
					'label'     => __( 'Summary bar on phones', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::HEADING,
					'separator' => 'before',
				)
			);
			/* 6.0.6: and the classic checkout's bar ( "Order Summary · 3 items · $57.00" ), which EasyCart draws as a button at 0,3,1. */
			$this->add_control(
				'summary_mobile_background',
				array(
					'label'     => __( 'Background colour', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .ec_cart_mobile_summary, {{WRAPPER}} .ec_cart_page .ec_checkout_summary > button.ec_checkout_summary_bar' => 'background-color: {{VALUE}};' ),
				)
			);
			$this->add_control(
				'summary_mobile_color',
				array(
					'label'     => __( 'Text colour', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .ec_cart_mobile_summary, {{WRAPPER}} .ec_cart_mobile_summary_header_label, {{WRAPPER}} .ec_cart_mobile_summary_header_total, {{WRAPPER}} .ec_cart_page .ec_checkout_summary > button.ec_checkout_summary_bar, {{WRAPPER}} .ec_checkout_summary_bar > span' => 'color: {{VALUE}};' ),
				)
			);
			$this->end_controls_section();

			$this->ec_checkout_cart_section();
			$this->ec_express_section();

			$this->start_controls_section(
				'gift_style',
				array(
					'label' => __( 'Gift options', 'wp-easycart' ),
					'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
				)
			);
			$this->add_control(
				'gift_note',
				array(
					'type'            => \Elementor\Controls_Manager::RAW_HTML,
					'raw'             => esc_html__( 'The "Send this order as a gift" box and the gift summary, when gift orders are on ( Settings › Documents ).', 'wp-easycart' ),
					'content_classes' => 'elementor-descriptor',
				)
			);
			$gift = array(
				'gift_background' => array( __( 'Background color', 'wp-easycart' ), '--wpec-gift-bg' ),
				'gift_border'     => array( __( 'Border color', 'wp-easycart' ), '--wpec-gift-border' ),
				'gift_accent'     => array( __( 'Accent color', 'wp-easycart' ), '--wpec-gift-accent' ),
				'gift_text'       => array( __( 'Title color', 'wp-easycart' ), '--wpec-gift-ink' ),
				'gift_icon'       => array( __( 'Icon background color', 'wp-easycart' ), '--wpec-gift-icon' ),
			);
			foreach ( $gift as $key => $control ) {
				$this->add_control(
					$key,
					array(
						'label'     => $control[0],
						'type'      => \Elementor\Controls_Manager::COLOR,
						'selectors' => array( '{{WRAPPER}} .wpec-gift, {{WRAPPER}} .wpec-gift-summary' => $control[1] . ': {{VALUE}};' ),
					)
				);
			}
			$this->ec_typography( 'gift_typography', '.wpec-gift .wpec-gift-title, .wpec-gift-summary .wpec-gift-summary-title' );
			$this->end_controls_section();

			$this->ec_notices_section( '.ec_cart_error > div, .ec_cart_error_row, .ec_cart_error_message, #ec_onepage_order_errors, .ec_cart_locked_panel', '.ec_cart_success > div, .ec_cart_success_message, .ec_cart_notice_row' );
			$this->ec_empty_style_sections();
		}

		/**
		 * Place order ( round 11 ): EasyCart's #ec_cart_submit_order ( one-page and classic payment step ) and its "Please wait"
		 * copy, styled apart from the other buttons ( whose section still applies until these are set ). Colours go through
		 * --wpec-el-place-* ( checkout.css applies them over EasyCart's !important ones ).
		 */
		protected function ec_place_order_section() {
			$button  = '#ec_cart_submit_order, #ec_cart_submit_order_working, .wpec-el-place-order';
			$section = array(
				'label' => __( 'Place order button', 'wp-easycart' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			);
			$this->start_controls_section( 'place_order_style', $section );
			$this->ec_typography( 'place_order_typography', $button, \Elementor\Core\Kits\Documents\Tabs\Global_Typography::TYPOGRAPHY_ACCENT, true );
			$this->start_controls_tabs( 'place_order_tabs' );
			$states = array(
				'normal'   => array( __( 'Normal', 'wp-easycart' ), '' ),
				'hover'    => array( __( 'Hover', 'wp-easycart' ), '-hover' ),
				'disabled' => array( __( 'Disabled', 'wp-easycart' ), '-disabled' ),
				'working'  => array( __( 'Please wait', 'wp-easycart' ), '-working' ),
			);
			foreach ( $states as $state => $state_args ) {
				$this->start_controls_tab( 'place_order_tab_' . $state, array( 'label' => $state_args[0] ) );
				$properties = array(
					'text_color' => array( __( 'Text color', 'wp-easycart' ), 'color' ),
					'background' => array( __( 'Background color', 'wp-easycart' ), 'bg' ),
				);
				if ( 'working' !== $state ) {
					$properties['border_color'] = array( __( 'Border color', 'wp-easycart' ), 'border' );
				}
				foreach ( $properties as $key => $property ) {
					$selectors = array( '{{WRAPPER}}' => '--wpec-el-place' . $state_args[1] . '-' . $property[1] . ': {{VALUE}};' );
					if ( 'hover' === $state && 'border_color' === $key ) {
						$selectors = array( '{{WRAPPER}} #ec_cart_submit_order:hover, {{WRAPPER}} #ec_cart_submit_order:focus-visible, {{WRAPPER}} .wpec-el-place-order:hover' => 'border-color: {{VALUE}} !important;' );
					}
					if ( 'disabled' === $state && 'border_color' === $key ) {
						$selectors = array( '{{WRAPPER}} #ec_cart_submit_order:disabled, {{WRAPPER}} #ec_cart_submit_order.wpec-protect-blocked' => 'border-color: {{VALUE}} !important;' );
					}
					$this->add_control(
						'place_order_' . ( 'normal' === $state ? '' : $state . '_' ) . $key,
						array(
							'label'     => $property[0],
							'type'      => \Elementor\Controls_Manager::COLOR,
							'selectors' => $selectors,
						)
					);
				}
				if ( 'disabled' === $state ) {
					$this->add_control(
						'place_order_disabled_opacity',
						array(
							'label'     => __( 'Opacity', 'wp-easycart' ),
							'type'      => \Elementor\Controls_Manager::SLIDER,
							'range'     => array(
								'px' => array(
									'min'  => 0.1,
									'max'  => 1,
									'step' => 0.05,
								),
							),
							'selectors' => array( '{{WRAPPER}} #ec_cart_submit_order:disabled, {{WRAPPER}} #ec_cart_submit_order.wpec-protect-blocked' => 'opacity: {{SIZE}};' ),
						)
					);
				}
				$this->end_controls_tab();
			}
			$this->end_controls_tabs();
			/* No colour field: the Normal tab's place_order_border_color is the name it would take ( see ec_button_section() ). */
			$this->add_group_control(
				\Elementor\Group_Control_Border::get_type(),
				array(
					'name'           => 'place_order_border',
					'selector'       => $this->ec_sel( '#ec_cart_submit_order, .wpec-el-place-order' ),
					'separator'      => 'before',
					'exclude'        => array( 'color' ),
					'fields_options' => array(
						'border' => $this->ec_group_field( 'border-style: {{VALUE}} !important; border-color: var(--wpec-el-place-border, currentColor) !important;' ),
						'width'  => $this->ec_group_field( 'border-width: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;' ),
					),
				)
			);
			$this->add_responsive_control(
				'place_order_radius',
				array(
					'label'      => __( 'Border radius', 'wp-easycart' ),
					'type'       => \Elementor\Controls_Manager::DIMENSIONS,
					'size_units' => array( 'px', '%', 'em' ),
					'selectors'  => array( $this->ec_sel( $button ) => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;' ),
				)
			);
			$this->add_responsive_control(
				'place_order_padding',
				array(
					'label'      => __( 'Padding', 'wp-easycart' ),
					'type'       => \Elementor\Controls_Manager::DIMENSIONS,
					'size_units' => array( 'px', 'em' ),
					'selectors'  => array( $this->ec_sel( $button ) => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important; height: auto !important;' ),
				)
			);
			/* The one-page checkout sizes the button's column ( a quarter of the row on computers, the whole row on phones ). */
			$width_targets = '{{WRAPPER}} #wpeasycart_submit_order_row > .ec_cart_bottom_nav_right, {{WRAPPER}} .wpec-el-place-order-row > .ec_cart_bottom_nav_right, {{WRAPPER}} .ec_cart_button_row#wpeasycart_submit_order_row > #ec_cart_submit_order, {{WRAPPER}} .ec_cart_button_row#wpeasycart_submit_order_row > #ec_cart_submit_order_working, {{WRAPPER}} .ec_cart_button_row.wpec-el-place-order-row > .wpec-el-place-order';
			$this->add_control(
				'place_order_full_width',
				array(
					'label'        => __( 'Full width', 'wp-easycart' ),
					'type'         => \Elementor\Controls_Manager::SWITCHER,
					'return_value' => 'yes',
					'separator'    => 'before',
					'selectors'    => array(
						$width_targets => 'width: 100% !important;',
						'{{WRAPPER}} #wpeasycart_submit_order_row' => 'flex-wrap: wrap; row-gap: 12px;',
					),
				)
			);
			$this->add_responsive_control(
				'place_order_width',
				array(
					'label'      => __( 'Width', 'wp-easycart' ),
					'type'       => \Elementor\Controls_Manager::SLIDER,
					'size_units' => array( '%', 'px' ),
					'range'      => array(
						'%'  => array(
							'min' => 10,
							'max' => 100,
						),
						'px' => array(
							'min' => 80,
							'max' => 600,
						),
					),
					'selectors'  => array( $width_targets => 'width: {{SIZE}}{{UNIT}} !important; max-width: 100%;' ),
					'condition'  => array( 'place_order_full_width!' => 'yes' ),
				)
			);
			$this->add_responsive_control(
				'place_order_align',
				array(
					'label'                => __( 'Alignment', 'wp-easycart' ),
					'type'                 => \Elementor\Controls_Manager::CHOOSE,
					'options'              => $this->ec_align_options( 'text' ),
					'selectors_dictionary' => array(
						'left'   => 'margin-left: 0 !important; margin-right: auto !important; float: left !important;',
						'center' => 'margin-left: auto !important; margin-right: auto !important; float: none !important; display: block;',
						'right'  => 'margin-left: auto !important; margin-right: 0 !important; float: right !important;',
					),
					'selectors'            => array( $width_targets => '{{VALUE}}' ),
					'condition'            => array( 'place_order_full_width!' => 'yes' ),
				)
			);
			$this->add_group_control(
				\Elementor\Group_Control_Box_Shadow::get_type(),
				array(
					'name'     => 'place_order_shadow',
					'selector' => $this->ec_sel( '#ec_cart_submit_order, .wpec-el-place-order' ),
				)
			);
			$this->end_controls_section();
		}

		/**
		 * The cart as the Checkout widget draws it ( round 11 ): the one-page cart step, and the classic cart when no Cart widget
		 * is on the cart page. On a one-page store the Cart widget prints nothing beside this widget.
		 */
		protected function ec_checkout_cart_section() {
			$this->start_controls_section(
				'cart_style',
				array(
					'label' => __( 'Cart', 'wp-easycart' ),
					'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
				)
			);
			$this->add_control(
				'cart_note',
				array(
					'type'            => \Elementor\Controls_Manager::RAW_HTML,
					'raw'             => esc_html__( 'The cart this widget shows before the checkout: on a one-page store always, otherwise when no Cart widget is on your cart page, in the look chosen under Settings › Design › Cart page look. Preview it with the Cart widget\'s sample, or on your site.', 'wp-easycart' ),
					'content_classes' => 'elementor-descriptor',
				)
			);
			$this->ec_text_controls( 'cart_head', '.ec_cart_table_headers > div, .ec_cart > thead > tr > th', array( 'font_var' => true ) );
			$this->ec_divider_control( 'cart_head_divider', '.ec_cart_table_headers, .ec_cart > thead, .ec_cart_table_body', 'bottom' );
			$this->add_control(
				'cart_items_heading',
				array(
					'label'     => __( 'Products', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::HEADING,
					'separator' => 'before',
				)
			);
			$this->add_responsive_control(
				'cart_image_width',
				array(
					'label'      => __( 'Image width', 'wp-easycart' ),
					'type'       => \Elementor\Controls_Manager::SLIDER,
					'size_units' => array( 'px' ),
					'range'      => array(
						'px' => array(
							'min' => 30,
							'max' => 240,
						),
					),
					'selectors'  => array(
						'{{WRAPPER}} .ec_cart_table_image' => 'width: auto; min-width: {{SIZE}}{{UNIT}};',
						'{{WRAPPER}} .ec_cart_table_image > img, {{WRAPPER}} .ec_cartitem_image > img' => 'width: {{SIZE}}{{UNIT}}; min-width: {{SIZE}}{{UNIT}};',
						'{{WRAPPER}} td.ec_cartitem_image' => 'width: {{SIZE}}{{UNIT}};',
						'{{WRAPPER}} .ec_cart_table_details > .ec_cart_table_image' => 'flex-basis: {{SIZE}}{{UNIT}};',
						'{{WRAPPER}} .ec_cart_table_details > .ec_cart_table_image > img' => 'height: {{SIZE}}{{UNIT}};',
					),
				)
			);
			$this->add_responsive_control(
				'cart_image_radius',
				array(
					'label'      => __( 'Image border radius', 'wp-easycart' ),
					'type'       => \Elementor\Controls_Manager::SLIDER,
					'size_units' => array( 'px', '%' ),
					'selectors'  => array( '{{WRAPPER}} .ec_cart_table_image > img, {{WRAPPER}} .ec_cartitem_image > img' => 'border-radius: {{SIZE}}{{UNIT}};' ),
				)
			);
			$this->ec_text_controls(
				'cart_title',
				'.ec_cartitem_title',
				array(
					'typography' => \Elementor\Core\Kits\Documents\Tabs\Global_Typography::TYPOGRAPHY_PRIMARY,
					'color'      => '',
					'color_var'  => 'wpec-el-title-color',
					'font_var'   => true,
					'hover'      => true,
				)
			);
			$this->ec_text_controls( 'cart_price', '.ec_cart_table_price, .ec_cart_table_total, td.ec_cartitem_price, td.ec_cartitem_total, .ec_cart_table_details_content dl', array( 'font_var' => true ) );
			$this->add_control(
				'cart_row_background',
				array(
					'label'     => __( 'Row background colour', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .ec_cart_table_row, {{WRAPPER}} .ec_cart > tbody > tr.ec_cartitem_row > td' => 'background-color: {{VALUE}};' ),
				)
			);
			$this->ec_divider_control( 'cart_row_divider', '.ec_cart > tbody > tr.ec_cartitem_row', 'bottom', array( '.ec_cart_table_row ~ .ec_cart_table_row' => 'border-top: 1px solid {{VALUE}};' ) );
			$this->add_control(
				'cart_quantity_heading',
				array(
					'label'     => __( 'Quantity and remove', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::HEADING,
					'separator' => 'before',
				)
			);
			$this->ec_typography( 'cart_quantity_typography', '.ec_table_quantity_box, .ec_cartitem_quantity_table .ec_quantity', null, true, array( 'font_size' ) );
			$this->add_control(
				'cart_quantity_color',
				array(
					'label'     => __( 'Quantity text colour', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .ec_table_quantity_box, {{WRAPPER}} .ec_cartitem_quantity_table .ec_quantity' => 'color: {{VALUE}} !important;' ),
				)
			);
			$this->add_control(
				'cart_quantity_border',
				array(
					'label'     => __( 'Quantity border colour', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::COLOR,
					/* 6.0.6: the card list's − box + stepper holds the border ( .ec_cart_table_qty ). */
					'selectors' => array(
						'{{WRAPPER}} .ec_table_quantity_box, {{WRAPPER}} .ec_cartitem_quantity_table .ec_quantity' => 'border-color: {{VALUE}} !important;',
						'{{WRAPPER}} .ec_cart_table_qty' => 'border-color: {{VALUE}} !important;',
					),
				)
			);
			$this->ec_quantity_box_controls( 'cart_quantity', '.ec_table_quantity_box, .ec_cartitem_quantity_table .ec_quantity', '.ec_cart_table_qty' );
			$this->add_control(
				'cart_remove_color',
				array(
					'label'     => __( 'Remove colour', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::COLOR,
					/* 6.0.6: the word Remove at full strength once a colour is chosen ( ec-store.css shows it at 70% ). */
					'selectors' => array(
						'{{WRAPPER}}' => '--wpec-el-remove-color: {{VALUE}};',
						'{{WRAPPER}} .ec_cart_table .ec_cartitem_delete' => 'opacity: 1;',
					),
				)
			);
			$this->add_control(
				'cart_remove_hover_color',
				array(
					'label'     => __( 'Remove hover colour', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}}' => '--wpec-el-remove-hover-color: {{VALUE}};' ),
				)
			);
			$this->ec_typography( 'cart_remove_typography', '.ec_cart_table .ec_cartitem_delete', null, true );
			$this->add_control(
				'cart_subtotal_heading',
				array(
					'label'     => __( 'Subtotal', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::HEADING,
					'separator' => 'before',
				)
			);
			$this->ec_text_controls( 'cart_subtotal', '.ec_cart_table_subtotal, .ec_cart_table_message', array( 'font_var' => true ) );
			$this->ec_typography( 'cart_subtotal_amount_typography', '.ec_cart_table_subtotal_amount', null, true );
			$this->add_control(
				'cart_continue_heading',
				array(
					'label'     => __( 'Continue shopping link', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::HEADING,
					'separator' => 'before',
				)
			);
			$this->ec_text_controls(
				'cart_continue',
				'.ec_cart_table_continue_shopping',
				array(
					'font_var' => true,
					'hover'    => true,
					'color'    => '',
				)
			);
			$this->end_controls_section();

			$this->ec_button_section(
				'cart_checkout_button',
				__( 'Cart Checkout button', 'wp-easycart' ),
				'.ec_cart_table_checkout_button, .ec_cart_button_checkout',
				array(
					'vars'       => 'cta',
					'font_var'   => true,
					'width'      => true,
					'background' => '',
				)
			);
		}

		/**
		 * The one-page checkout's express area ( wallet and PayPal buttons at the top ) and its "or" divider.
		 */
		protected function ec_express_section() {
			$this->start_controls_section(
				'express_style',
				array(
					'label' => __( 'Express checkout', 'wp-easycart' ),
					'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
				)
			);
			$this->ec_text_controls(
				'express_header',
				'.ec_cart_express_checkout_header, .ec_cart_express_checkout_divider > div',
				array(
					'font_var' => true,
					'color'    => '',
				)
			);
			$this->add_control(
				'express_divider_color',
				array(
					'label'     => __( 'Divider colour', 'wp-easycart' ),
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .ec_cart_express_checkout_divider::before, {{WRAPPER}} .ec_cart_express_checkout_divider::after' => 'border-top-color: {{VALUE}};' ),
				)
			);
			$this->add_responsive_control(
				'express_gap',
				array(
					'label'      => __( 'Space between buttons', 'wp-easycart' ),
					'type'       => \Elementor\Controls_Manager::SLIDER,
					'size_units' => array( 'px' ),
					'range'      => array(
						'px' => array(
							'min' => 0,
							'max' => 40,
						),
					),
					'selectors'  => array( '{{WRAPPER}} .ec_cart_express_button_container' => '--wpec-express-gap: {{SIZE}}{{UNIT}};' ), /* 6.0.5: the strip's gap both ways ( a grid of buttons ) */
				)
			);
			$this->add_responsive_control(
				'express_spacing',
				array(
					'label'      => __( 'Space below', 'wp-easycart' ),
					'type'       => \Elementor\Controls_Manager::SLIDER,
					'size_units' => array( 'px' ),
					'range'      => array(
						'px' => array(
							'min' => 0,
							'max' => 80,
						),
					),
					'selectors'  => array( '{{WRAPPER}} .ec_cart_express_checkout' => 'margin-bottom: {{SIZE}}{{UNIT}};' ),
				)
			);
			$this->end_controls_section();
		}

		/**
		 * Classes on the widget's box.
		 *
		 * @param array $settings Settings.
		 * @return string[]
		 */
		protected function ec_wrapper_classes( $settings ) {
			$classes = array( 'wpec-el', 'wpec-el-cart-page', 'wpec-checkout' );
			if ( ! $this->ec_on( $settings, 'ec_show_steps' ) ) {
				$classes[] = 'wpec-hide-steps';
			}
			return array_merge( $classes, $this->ec_extra_classes( $settings ) );
		}

		/**
		 * More classes ( WP EasyCart PRO: summary position, hidden parts and totals lines ).
		 *
		 * @param array $settings Settings.
		 * @return string[]
		 */
		protected function ec_extra_classes( $settings ) {
			unset( $settings );
			return array();
		}

		/**
		 * Printed above the checkout ( WP EasyCart PRO: text blocks placed there ).
		 *
		 * @param array $settings Settings.
		 */
		protected function ec_before_checkout( $settings ) {
			unset( $settings );
		}

		/**
		 * Printed below the checkout ( WP EasyCart PRO: text blocks placed there ).
		 *
		 * @param array $settings Settings.
		 */
		protected function ec_after_checkout( $settings ) {
			unset( $settings );
		}

		/** Draw. */
		protected function render() {
			$settings = $this->get_settings_for_display();
			$classes  = $this->ec_wrapper_classes( $settings );

			if ( $this->ec_is_editor() ) {
				$empty = ( isset( $settings['ec_preview'] ) && 'empty' === $settings['ec_preview'] );
				if ( ! WP_EasyCart_Elementor_Checkout_Module::editing_cart_page() ) {
					$this->ec_editor_notice( __( 'Shoppers see the checkout on your cart page.', 'wp-easycart' ), __( 'Put this widget on the page chosen as the cart page ( Settings › Initial setup ), or choose this page there.', 'wp-easycart' ) );
				}
				$copies = WP_EasyCart_Elementor_Checkout_Module::template_copy_note( 'checkout' );
				if ( '' !== $copies ) {
					$this->ec_editor_notice( __( 'Some settings may do nothing.', 'wp-easycart' ), $copies );
				}
				if ( $empty ) {
					$classes[] = 'wpec-cart--empty';
				}
				echo '<div class="' . esc_attr( implode( ' ', $classes ) ) . '">';
				if ( $empty ) {
					$this->ec_render_empty( $settings );
				} else {
					$this->ec_before_checkout( $settings );
					WP_EasyCart_Elementor_Checkout_Module::push_texts( $settings );
					$this->ec_render_sample( $settings );
					WP_EasyCart_Elementor_Checkout_Module::pop_texts();
					$this->ec_after_checkout( $settings );
				}
				echo '</div>';
				return;
			}

			if ( ! WP_EasyCart_Elementor_Checkout_Module::is_cart_page() || ! WP_EasyCart_Elementor_Checkout_Module::owns( $this->get_name() ) ) {
				return;
			}
			echo '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" data-wpec-cart-flow="1"' . WP_EasyCart_Elementor_Checkout_Module::context_attributes( $this->get_id() ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- context_attributes() escapes.
			$this->ec_before_checkout( $settings );
			WP_EasyCart_Elementor_Checkout_Module::render_flow( $this->get_name(), $settings );
			$this->ec_after_checkout( $settings );
			$this->ec_render_empty( $settings, true );
			echo '</div>';
		}

		/**
		 * The editor sample's text blocks at a placement ( WP EasyCart PRO ).
		 *
		 * @param array  $settings Widget settings.
		 * @param string $position Placement.
		 */
		protected function ec_sample_slot( $settings, $position ) {
			unset( $settings, $position );
		}

		/**
		 * The editor's sample: EasyCart's checkout markup ( classes only, no ids or scripts ) with the store's first products.
		 * 6.0.6: the classic checkout's steps are drawn one at a time, as shoppers see them ( ec_render_classic_sample() ).
		 *
		 * @param array $settings Widget settings ( WP EasyCart PRO draws its text blocks in the sample ).
		 */
		protected function ec_render_sample( $settings = array() ) {
			if ( ! ( function_exists( 'wp_easycart_onepage_active' ) && wp_easycart_onepage_active() ) ) {
				$this->ec_render_classic_sample( $settings );
				return;
			}
			$lines    = WP_EasyCart_Elementor_Checkout_Module::sample_lines( 2 );
			$subtotal = 0;
			foreach ( $lines as $line ) {
				$subtotal += $line['amount'];
			}
			$shipping = 5;
			$tax      = round( $subtotal * 0.07, 2 );
			$t        = $this->ec_sample_text();
			$field    = $this->ec_sample_field();
			echo '<div class="ec_cart_page wpec-checkout-sample ec_cart_onepage_page">'; /* 6.0.4: the one-page checkout's wrapper, as the page has it */
			echo '<div class="ec_cart_breadcrumbs_v2"><span class="ec_cart_breadcrumb_item_v2">' . esc_html( $t( 'breadcrumb_cart', 'Cart', 'cart_onepage' ) ) . '</span> <span class="dashicons dashicons-arrow-right-alt2"></span> <span class="ec_cart_breadcrumb_item_v2">' . esc_html( $t( 'breadcrumb_information', 'Information', 'cart_onepage' ) ) . '</span> <span class="dashicons dashicons-arrow-right-alt2"></span> <span class="ec_cart_breadcrumb_item_v2">' . esc_html( $t( 'breadcrumb_shipping', 'Shipping', 'cart_onepage' ) ) . '</span> <span class="dashicons dashicons-arrow-right-alt2"></span> <span class="ec_cart_breadcrumb_item_v2">' . esc_html( $t( 'breadcrumb_payment', 'Payment', 'cart_onepage' ) ) . '</span></div>';
			echo '<div class="ec_cart_left">';
			echo '<div class="ec_cart_header ec_top">' . esc_html( $t( 'contact', 'Contact', 'cart_onepage' ) ) . '</div>';
			echo $field( $t( 'cart_contact_information_email', 'Email', 'cart_contact_information' ) . '*', 'shopper@example.com' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.
			$this->ec_sample_slot( $settings, 'contact' );
			echo '<div class="ec_cart_header">' . esc_html( $t( 'cart_shipping_information_title', 'Shipping Address', 'cart_shipping_information' ) ) . '</div>';
			echo '<div class="ec_cart_input_row">' . $field( $t( 'cart_shipping_information_first_name', 'First Name', 'cart_shipping_information' ) . '*', 'Anna', 'left' ) . $field( $t( 'cart_shipping_information_last_name', 'Last Name', 'cart_shipping_information' ), 'Smith', 'right' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.
			echo $field( $t( 'cart_shipping_information_address', 'Address', 'cart_shipping_information' ), '12 Market Street' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.
			echo '<div class="ec_cart_input_row">' . $field( $t( 'cart_shipping_information_city', 'City', 'cart_shipping_information' ), 'Springfield', 'left' ) . $field( $t( 'cart_shipping_information_zip', 'Zip Code', 'cart_shipping_information' ), '12345', 'right' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.
			$this->ec_sample_slot( $settings, 'shipping' );
			echo '<div class="ec_cart_header">' . esc_html( $t( 'cart_shipping_method_title', 'Shipping Method', 'cart_shipping_method' ) ) . '</div>';
			echo '<div class="ec_cart_shipping_table"><div class="ec_cart_shipping_method_row ec_method_selected"><input type="radio" checked tabindex="-1" /> <span class="label">' . esc_html__( 'Standard', 'wp-easycart' ) . '</span> <span class="price">' . esc_html( WP_EasyCart_Elementor_Checkout_Module::price( $shipping ) ) . '</span></div><div class="ec_cart_shipping_method_row"><input type="radio" tabindex="-1" /> <span class="label">' . esc_html__( 'Express', 'wp-easycart' ) . '</span> <span class="price">' . esc_html( WP_EasyCart_Elementor_Checkout_Module::price( 15 ) ) . '</span></div></div>';
			$this->ec_sample_slot( $settings, 'delivery' );
			/* 6.0.6: the payment step's own heading ( it said Payment Information, a phrase the checkout does not print ). */
			echo '<div class="ec_cart_header">' . esc_html( $t( 'cart_payment_information_payment_method', 'Payment Method', 'cart_payment_information' ) ) . '</div>';
			echo '<div class="ec_cart_payment_table"><div class="ec_cart_payment_table_row ec_payment_row_selected"><div class="ec_cart_payment_table_column"><input type="radio" checked tabindex="-1" /> ' . esc_html__( 'Credit card', 'wp-easycart' ) . '</div></div></div>';
			echo $field( $t( 'cart_payment_information_card_holder_name', 'Card Holder Name', 'cart_payment_information' ), 'Anna Smith' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.
			echo '<div class="ec_cart_error_row" style="display:block;">' . esc_html__( 'A message like this shows next to a field that needs attention.', 'wp-easycart' ) . '</div>';
			$this->ec_sample_slot( $settings, 'review' );
			$place = '<input type="submit" class="ec_cart_button wpec-el-place-order" value="' . esc_attr( $t( 'cart_payment_information_submit_order_button', 'Submit Order', 'cart_payment_information' ) ) . '" tabindex="-1" onclick="return false;" />';
			echo '<div class="ec_cart_bottom_nav_v2 wpec-el-place-order-row"><div class="ec_cart_bottom_nav_right ec_cart_button_column">' . $place . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			echo '</div>';
			echo '<div class="ec_cart_right ec_cart_right_v2">';
			echo '<div class="ec_cart_header ec_top">' . esc_html( $t( 'order_summary', 'Order Summary', 'cart_onepage' ) ) . '</div>';
			/* 6.0.4: the summary line's look ( ec_cart_summary_line_v2.php ): the stepper and bin when quantities can be changed, else the quantity on the picture. */
			$editable = (bool) get_option( 'ec_option_onepage_checkout_quantity_adjust_on' );
			foreach ( $lines as $line ) {
				$controls = '';
				if ( $editable ) {
					$controls = '<div class="ec_cart_summary_controls" aria-hidden="true"><div class="ec_cart_summary_qty"><button type="button" class="ec_cart_summary_qty_step ec_cart_summary_qty_minus" tabindex="-1"' . ( $line['quantity'] <= 1 ? ' aria-disabled="true"' : '' ) . '><svg viewBox="0 0 16 16" width="14" height="14"><path d="M3 8h10" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" /></svg></button><input type="number" class="ec_quantity_small_v2" value="' . esc_attr( (string) $line['quantity'] ) . '" readonly tabindex="-1" /><button type="button" class="ec_cart_summary_qty_step ec_cart_summary_qty_plus" tabindex="-1"><svg viewBox="0 0 16 16" width="14" height="14"><path d="M3 8h10M8 3v10" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" /></svg></button></div><button type="button" class="ec_cart_summary_remove" tabindex="-1"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16" /><path d="M10 11v6M14 11v6" /><path d="M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12" /><path d="M9 7V4.5A1.5 1.5 0 0 1 10.5 3h3A1.5 1.5 0 0 1 15 4.5V7" /></svg></button></div>';
				}
				echo '<div class="ec_cart_price_row_v2 ec_cart_summary_line' . ( $editable ? ' ec_cart_summary_line_editable ec_cart_summary_line_has_controls' : '' ) . '"><div class="ec_cart_image_row_v2">' . ( '' !== $line['image'] ? '<img src="' . esc_url( $line['image'] ) . '" alt="" />' : '' ) . ( ! $editable && $line['quantity'] > 1 ? '<span class="ec_cart_summary_badge">' . esc_html( (string) $line['quantity'] ) . '</span>' : '' ) . '</div><div class="ec_cart_price_row_label_v2"><span class="ec_cart_summary_title">' . esc_html( $line['title'] ) . '</span>' . $this->ec_sample_options( $line, true ) . '</div><div class="ec_cart_price_row_total_v2">' . esc_html( $line['total'] ) . '</div>' . $controls . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $controls is fixed markup with escaped values; ec_sample_options() escapes.
			}
			echo '<div class="ec_cart_input_row ec_cart_input_button_row ec_cart_coupon_part"><div class="ec_cart_input_column"><input type="text" placeholder="' . esc_attr( $t( 'cart_enter_coupon', 'Enter Coupon Code', 'cart_coupons' ) ) . '" tabindex="-1" /></div><div class="ec_cart_button_column"><div class="ec_cart_button">' . esc_html( $t( 'cart_simple_apply', 'Apply', 'cart_coupons' ) ) . '</div></div></div>';
			$this->ec_sample_totals( $subtotal, $shipping, $tax );
			$this->ec_sample_slot( $settings, 'summary' );
			echo '</div><div style="clear:both;"></div></div>';
		}

		/**
		 * 6.0.6: the classic checkout's sample, one step at a time ( "Show in the editor" ). The details and shipping steps as
		 * ec_checkout_details.php and ec_cart_shipping_method.php draw them: the steps line ( ec_cartpage::display_checkout_steps() ),
		 * the form and its order summary ( ec_checkout_summary.php ) in .ec_checkout_step, Continue at the end of the form. The payment
		 * step as ec_cart_payment.php draws it: the review ( contact, ship to, method, billing ), the payment choices, the summary, then
		 * the terms and Place order. Each text block of WP EasyCart PRO shows on the step the page prints it on.
		 *
		 * @param array $settings Widget settings.
		 */
		protected function ec_render_classic_sample( $settings ) {
			$ships = $this->ec_sample_ships();
			$step  = isset( $settings['ec_preview'] ) ? (string) $settings['ec_preview'] : '';
			if ( 'payment' !== $step && ( 'shipping' !== $step || ! $ships ) ) {
				$step = 'details';
			}
			$lines    = WP_EasyCart_Elementor_Checkout_Module::sample_lines( 2 );
			$subtotal = 0;
			foreach ( $lines as $line ) {
				$subtotal += $line['amount'];
			}
			$shipping = $ships ? 5 : null;
			$tax      = round( $subtotal * 0.07, 2 );
			$t        = $this->ec_sample_text();
			$field    = $this->ec_sample_field();
			echo '<div class="ec_cart_page wpec-checkout-sample">';
			$this->ec_sample_steps( $step, $ships );
			$one_column = ( class_exists( 'wp_easycart_cart_fit' ) && method_exists( 'wp_easycart_cart_fit', 'one_column_sizes' ) ) ? wp_easycart_cart_fit::one_column_sizes() : 'tablet_wide tablet smartphone';
			if ( 'payment' === $step ) {
				/* The payment step as ec_cart_payment.php draws it: the review, the payment choices, the summary, then the terms and Place order. */
				echo '<div class="ec_checkout_step ec_checkout_step_payment" data-wpec-one-column="' . esc_attr( $one_column ) . '">';
				echo '<div class="ec_cart_left ec_checkout_pay_main">';
				$address = 'Anna Smith, 12 Market Street, Springfield 12345';
				$review  = array( array( 'contact', $t( 'contact', 'Contact', 'cart_onepage' ), 'anna@example.com', '' ) );
				if ( $ships ) {
					$review[] = array( 'ship_to', $t( 'review_ship_to', 'Ship to', 'cart_onepage' ), $address, 'wpeasycart_edit_shipping_address_link' );
					$review[] = array( 'method', $t( 'review_method', 'Method', 'cart_onepage' ), __( 'Standard', 'wp-easycart' ) . ' ' . WP_EasyCart_Elementor_Checkout_Module::price( $shipping ), 'wpeasycart_edit_shipping_method_link' );
				}
				$review[] = array( 'billing', $t( 'review_billing', 'Billing', 'cart_onepage' ), $ships ? $t( 'billing_same', 'Same as shipping address', 'cart_onepage' ) : $address, 'wpeasycart_edit_billing_address_link' );
				echo '<div class="ec_cart_review_box ec_checkout_review">';
				foreach ( $review as $row ) {
					echo '<div class="ec_cart_review_row ec_checkout_review_' . esc_attr( $row[0] ) . '"><div class="ec_cart_review_label">' . esc_html( $row[1] ) . '</div><div class="ec_cart_review_info">' . esc_html( $row[2] ) . '</div><div class="ec_cart_review_button"><a href="#"' . ( '' !== $row[3] ? ' class="' . esc_attr( $row[3] ) . '"' : '' ) . ' onclick="return false;" tabindex="-1">' . esc_html( $t( 'change', 'Change', 'cart_onepage' ) ) . '</a></div></div>';
				}
				echo '</div>';
				echo '<div class="ec_cart_header ec_top">' . esc_html( $t( 'cart_payment_information_payment_method', 'Payment Method', 'cart_payment_information' ) ) . '</div>';
				echo '<div class="ec_cart_option_row"><label class="ec_cart_option_label"><input type="radio" class="no_wrap" tabindex="-1" /> <span class="ec_cart_option_text">' . esc_html( $t( 'cart_payment_information_manual_payment', 'Pay by bank transfer', 'cart_payment_information' ) ) . '</span></label></div>';
				echo '<div class="ec_cart_option_row ec_payment_row_selected"><label class="ec_cart_option_label"><input type="radio" class="no_wrap" checked tabindex="-1" /> <span class="ec_cart_option_text">' . esc_html( $t( 'cart_payment_information_credit_card', 'Pay by Credit Card', 'cart_payment_information' ) ) . '</span></label></div>';
				echo '<div><div class="ec_cart_box_section">' . $field( $t( 'cart_payment_information_card_holder_name', 'Card Holder Name', 'cart_payment_information' ), 'Anna Smith' ) . '<div class="ec_cart_error_row" style="display:block;">' . esc_html__( 'A message like this shows next to a field that needs attention.', 'wp-easycart' ) . '</div></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.
				echo '</div>';
				$this->ec_sample_summary( $settings, $lines, $subtotal, $shipping, $tax, $step );
				echo '<div class="ec_cart_left ec_checkout_pay_end">';
				$this->ec_sample_slot( $settings, 'review' );
				echo '<div class="ec_cart_input_row">' . esc_html( wp_strip_all_tags( $t( 'cart_payment_information_checkout_text', 'By placing your order, you are agreeing to the terms and conditions of our website.', 'cart_payment_information' ) ) ) . '</div>';
				if ( get_option( 'ec_option_require_terms_agreement' ) ) {
					echo '<div class="ec_cart_input_row ec_agreement_section"><label class="ec_cart_check_label ec_agree_box"><input type="checkbox" tabindex="-1" /> <span class="ec_cart_check_text">' . esc_html( $t( 'cart_payment_review_agree', 'I agree to the terms and conditions of this site.', 'cart_payment_information' ) ) . '</span></label></div>';
				}
				echo '<div class="ec_cart_button_row ec_checkout_continue_row ec_checkout_place_row wpec-el-place-order-row"><input type="submit" class="ec_cart_button wpec-el-place-order" value="' . esc_attr( $t( 'cart_payment_information_submit_order_button', 'Submit Order', 'cart_payment_information' ) ) . '" tabindex="-1" onclick="return false;" /></div>';
				echo '</div></div>';
			} else {
				echo '<div class="ec_checkout_step ec_checkout_step_' . esc_attr( $step ) . '" data-wpec-one-column="' . esc_attr( $one_column ) . '">';
				echo '<div class="ec_cart_left">';
				if ( 'shipping' === $step ) {
					echo '<div class="ec_cart_header ec_top">' . esc_html( $t( 'cart_shipping_method_title', 'Shipping Method', 'cart_shipping_method' ) ) . '</div>';
					echo '<div class="ec_cart_input_row"><label>' . esc_html( $t( 'cart_shipping_information_title', 'Shipping Information', 'cart_shipping_information' ) ) . '</label>';
					echo '<div class="ec_cart_shipping_method_row ec_method_selected"><input type="radio" class="no_wrap" checked tabindex="-1" /> ' . esc_html__( 'Standard', 'wp-easycart' ) . ' (' . esc_html( WP_EasyCart_Elementor_Checkout_Module::price( $shipping ) ) . ')</div>';
					echo '<div class="ec_cart_shipping_method_row"><input type="radio" class="no_wrap" tabindex="-1" /> ' . esc_html__( 'Express', 'wp-easycart' ) . ' (' . esc_html( WP_EasyCart_Elementor_Checkout_Module::price( 15 ) ) . ')</div>';
					echo '</div>';
					$this->ec_sample_slot( $settings, 'delivery' );
					$continue = $t( 'cart_contact_information_continue_payment', 'CONTINUE TO PAYMENT', 'cart_contact_information' );
				} else {
					$optional = ' <span class="ec_cart_optional">' . esc_html( $t( 'cart_field_optional', '(optional)', 'cart_form_notices' ) ) . '</span>';
					$add      = function ( $text ) {
						return '<div class="ec_cart_input_row ec_checkout_add_row"><button type="button" class="ec_checkout_add_field" aria-expanded="false" tabindex="-1">' . esc_html( $text ) . '</button></div>';
					};
					// Contact as ec_checkout_account.php draws it for a guest: with guest checkout, "Already have an account? Log in" and
					// Create Account ( an order that needs an account starts with the email alone ).
					$guest   = (bool) get_option( 'ec_option_allow_guest' );
					$country = '<div class="ec_cart_input_row"><label>' . esc_html( $t( 'cart_billing_information_country', 'Country', 'cart_billing_information' ) ) . '*</label><select tabindex="-1"><option>' . esc_html( $t( 'cart_billing_information_select_country', 'Select a Country', 'cart_billing_information' ) ) . '</option></select></div>';
					echo '<div class="ec_cart_header ec_cart_header_no_border ec_cart_contact_header_v2 ec_top"><span>' . esc_html( $t( 'contact', 'Contact', 'cart_onepage' ) ) . '</span>';
					if ( $guest ) {
						echo '<a href="#" class="ec_cart_login_header_link ec_cart_login_toggle_v2" onclick="return false;" tabindex="-1"><span class="ec_cart_login_toggle_question">' . esc_html( $t( 'cart_login_already_have_account2', 'Already have an account?', 'cart_login' ) ) . '</span> <span class="ec_cart_login_toggle_action">' . esc_html( $t( 'cart_login_already_have_account_login', 'Log in', 'cart_login' ) ) . '</span></a>';
					}
					echo '</div>';
					echo '<div class="ec_cart_input_row ec_subscription_email_entry"><label>' . esc_html( $t( 'cart_contact_information_email', 'Email', 'cart_contact_information' ) ) . '*</label><div class="ec_subscription_email_field"><input type="email" value="shopper@example.com" tabindex="-1" readonly /></div></div>';
					if ( $guest ) {
						echo '<div class="ec_cart_input_row ec_checkout_create_choice"><label class="ec_cart_check_label ec_agree_box"><input type="checkbox" tabindex="-1" /> <span class="ec_cart_check_text">' . esc_html( $t( 'cart_contact_information_create_account', 'Create Account', 'cart_contact_information' ) ) . '</span></label></div>';
					}
					$this->ec_sample_slot( $settings, 'contact' );
					/* D8: when the order ships, the first address is the shipping address too. */
					if ( $ships ) {
						echo '<div class="ec_cart_header ec_checkout_billing_title">' . esc_html( $t( 'cart_billing_information_title_both', 'Shipping and billing address', 'cart_billing_information' ) ) . '</div>';
					} else {
						echo '<div class="ec_cart_header">' . esc_html( $t( 'cart_billing_information_title', 'Billing Information', 'cart_billing_information' ) ) . '</div>';
					}
					if ( get_option( 'ec_option_display_country_top' ) ) {
						echo $country; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
					}
					echo '<div class="ec_cart_input_row">' . $field( $t( 'cart_billing_information_first_name', 'First Name', 'cart_billing_information' ) . '*', 'Anna', 'left' ) . $field( $t( 'cart_billing_information_last_name', 'Last Name', 'cart_billing_information' ) . '*', 'Smith', 'right' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.
					/* D7: an empty optional company or apartment field waits behind its "+ Add …" link. */
					if ( get_option( 'ec_option_enable_company_name' ) ) {
						if ( get_option( 'ec_option_enable_company_name_required' ) ) {
							echo $field( $t( 'cart_billing_information_company_name', 'Company Name', 'cart_billing_information' ) . '*' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.
						} else {
							echo $add( $t( 'cart_add_company', 'Add company name', 'cart_billing_information' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.
						}
					}
					echo $field( $t( 'cart_billing_information_address', 'Address', 'cart_billing_information' ) . '*', '12 Market Street' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.
					echo '<div class="ec_cart_error_row" style="display:block;">' . esc_html__( 'A message like this shows next to a field that needs attention.', 'wp-easycart' ) . '</div>';
					if ( get_option( 'ec_option_use_address2' ) ) {
						echo $add( $t( 'cart_add_address2', 'Add apartment, suite, etc.', 'cart_billing_information' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.
					}
					echo $field( $t( 'cart_billing_information_city', 'City', 'cart_billing_information' ) . '*', 'Springfield' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.
					echo '<div class="ec_cart_input_row">' . $field( $t( 'cart_billing_information_state', 'State', 'cart_billing_information' ) . '*', '', 'left' ) . $field( $t( 'cart_billing_information_zip', 'Zip Code', 'cart_billing_information' ) . '*', '12345', 'right' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.
					if ( ! get_option( 'ec_option_display_country_top' ) ) {
						echo $country; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
					}
					if ( get_option( 'ec_option_collect_user_phone' ) ) {
						$phone = $t( 'cart_billing_information_phone', 'Phone', 'cart_billing_information' );
						if ( get_option( 'ec_option_user_phone_required' ) ) {
							echo $field( $phone . '*' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.
						} else {
							echo '<div class="ec_cart_input_row"><label>' . esc_html( $phone ) . $optional . '</label><input type="text" value="" tabindex="-1" readonly /></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $optional is escaped above.
						}
					}
					$this->ec_sample_slot( $settings, 'billing' );
					if ( $ships ) {
						echo '<div class="ec_cart_input_row ec_checkout_ship_choice"><label class="ec_cart_check_label ec_agree_box"><input type="checkbox" tabindex="-1" /> <span class="ec_cart_check_text">' . esc_html( $t( 'cart_billing_information_ship_to_different', 'Ship to a different address', 'cart_billing_information' ) ) . '</span></label></div>';
						$this->ec_sample_slot( $settings, 'shipping' );
					}
					if ( get_option( 'ec_option_user_order_notes' ) ) {
						echo '<div class="ec_cart_header ec_cart_notes_part">' . esc_html( $t( 'cart_payment_information_order_notes_title', 'ORDER NOTES', 'cart_payment_information' ) ) . '</div>';
						echo '<div class="ec_cart_input_row ec_cart_notes_part">' . esc_html( $t( 'cart_payment_information_order_notes_message', 'If you have any special requests for your order please enter them here.', 'cart_payment_information' ) ) . '<textarea tabindex="-1" readonly></textarea></div>';
					}
					$this->ec_sample_slot( $settings, 'order_notes' );
					$continue = $ships ? $t( 'cart_contact_information_continue_shipping', 'CONTINUE TO SHIPPING', 'cart_contact_information' ) : $t( 'cart_contact_information_continue_payment', 'CONTINUE TO PAYMENT', 'cart_contact_information' );
				}
				/* D1: the step's one Continue, at the end of its form. */
				echo '<div class="ec_cart_button_row ec_checkout_continue_row"><input type="submit" class="ec_cart_button" value="' . esc_attr( $continue ) . '" tabindex="-1" onclick="return false;" /></div>';
				echo '</div>';
				$this->ec_sample_summary( $settings, $lines, $subtotal, $shipping, $tax, $step );
				echo '</div>';
			}
			echo '<div style="clear:both;"></div></div>';
		}

		/**
		 * 6.0.6: whether the classic sample has a shipping step ( the store ships and does not skip the page ). The sample has no cart
		 * to ask, so ec_cartpage::checkout_shipping_step()'s other conditions ( something to ship, an account with free shipping ) are not.
		 *
		 * @return bool
		 */
		protected function ec_sample_ships() {
			return get_option( 'ec_option_use_shipping' ) && ! get_option( 'ec_option_skip_shipping_page' );
		}

		/**
		 * 6.0.6: the sample's steps line, as ec_cartpage::display_checkout_steps() prints it ( every step, finished ones as links, the current
		 * one marked; under 990px one small line with the step before ).
		 *
		 * @param string $step  details | shipping | payment.
		 * @param bool   $ships Whether the checkout has a shipping step.
		 */
		protected function ec_sample_steps( $step, $ships ) {
			$t     = $this->ec_sample_text();
			$steps = array(
				'cart'    => $t( 'cart_title', 'SHOPPING CART', 'cart' ),
				'details' => $t( 'cart_checkout_details_title', 'CHECKOUT DETAILS', 'cart' ),
			);
			if ( $ships ) {
				$steps['shipping'] = $t( 'cart_shipping_method_title', 'Shipping Method', 'cart_shipping_method' );
			}
			$steps['payment'] = $t( 'cart_submit_payment_title', 'SUBMIT PAYMENT', 'cart' );
			$keys             = array_keys( $steps );
			$at               = (int) array_search( $step, $keys, true );
			echo '<nav class="ec_cart_breadcrumbs ec_checkout_steps" aria-label="' . esc_attr( $t( 'cart_steps_label', 'Checkout steps', 'cart' ) ) . '">';
			foreach ( $keys as $n => $key ) {
				if ( $n > 0 ) {
					echo '<div class="ec_cart_breadcrumb_divider" aria-hidden="true"></div>';
				}
				if ( $n < $at ) {
					echo '<div class="ec_cart_breadcrumb ec_checkout_step_done"><a href="#" onclick="return false;" tabindex="-1">' . esc_html( $steps[ $key ] ) . '</a></div>';
				} elseif ( $n === $at ) {
					echo '<div class="ec_cart_breadcrumb ec_checkout_step_current" aria-current="step">' . esc_html( $steps[ $key ] ) . '</div>';
				} else {
					echo '<div class="ec_cart_breadcrumb ec_inactive ec_checkout_step_next">' . esc_html( $steps[ $key ] ) . '</div>';
				}
			}
			$count = str_replace( array( '[step]', '[count]' ), array( number_format_i18n( $at + 1 ), number_format_i18n( count( $keys ) ) ), $t( 'cart_step_of', 'Step [step] of [count]', 'cart' ) );
			echo '<div class="ec_checkout_steps_phone">';
			if ( $at > 0 ) {
				echo '<a class="ec_checkout_steps_back" href="#" onclick="return false;" tabindex="-1">' . esc_html( $steps[ $keys[ $at - 1 ] ] ) . '</a>';
			}
			echo '<span class="ec_checkout_steps_count">' . esc_html( $count ) . ' <span aria-hidden="true">&middot;</span> <b>' . esc_html( $steps[ $keys[ $at ] ] ) . '</b></span>';
			echo '</div></nav>';
		}

		/**
		 * 6.0.6: the order summary beside the sample's details and shipping steps, as ec_checkout_summary.php draws it: the bar shown in
		 * one column, the lines read only, Edit Cart by the heading, the coupon and gift card rows, the totals. It is drawn open, so every
		 * part can be styled at phone sizes too ( shoppers see it closed until they press the bar ), and so is the coupon row, to show
		 * its field and Apply button ( on the page it opens while a code is in use ).
		 *
		 * @param array      $settings Widget settings.
		 * @param array      $lines    Sample lines.
		 * @param float      $subtotal Subtotal.
		 * @param float|null $shipping Shipping, null when the store does not ship.
		 * @param float      $tax      Tax.
		 * @param string     $step     details | shipping | payment ( no bar ).
		 */
		protected function ec_sample_summary( $settings, $lines, $subtotal, $shipping, $tax, $step ) {
			$t     = $this->ec_sample_text();
			$count = 0;
			foreach ( $lines as $line ) {
				$count += (int) $line['quantity'];
			}
			$count = str_replace( '[count]', number_format_i18n( $count ), ( 1 === $count ) ? $t( 'account_orders_item_one', '1 item', 'account_orders' ) : $t( 'account_orders_item_many', '[count] items', 'account_orders' ) );
			$steps = array(
				'details'  => 'checkout_info',
				'shipping' => 'checkout_shipping',
				'payment'  => 'checkout_payment',
			);
			echo '<div class="ec_cart_right ec_checkout_summary is-open" data-wpec-step="' . esc_attr( isset( $steps[ $step ] ) ? $steps[ $step ] : 'checkout_info' ) . '">';
			/* The payment step's summary has no bar ( always open; above the terms in one column ). */
			if ( 'payment' !== $step ) {
				echo '<button type="button" class="ec_checkout_summary_bar" aria-expanded="true" tabindex="-1"><span class="ec_checkout_summary_bar_label">' . esc_html( $t( 'order_summary', 'Order Summary', 'cart_onepage' ) ) . '</span><span class="ec_checkout_summary_bar_count">' . esc_html( $count ) . '</span><span class="ec_checkout_summary_bar_total">' . esc_html( WP_EasyCart_Elementor_Checkout_Module::price( $subtotal + (float) $shipping + $tax ) ) . '</span></button>';
			}
			echo '<div class="ec_checkout_summary_body">';
			echo '<div class="ec_cart_header ec_top ec_checkout_summary_title"><span>' . esc_html( $t( 'your_cart_title', 'YOUR CART', 'cart' ) ) . '</span><a class="ec_checkout_summary_edit" href="#" onclick="return false;" tabindex="-1">' . esc_html( $t( 'edit_cart', 'Edit Cart', 'cart_onepage' ) ) . '</a></div>';
			echo '<div class="ec_checkout_summary_lines">';
			foreach ( $lines as $n => $line ) {
				$badge = ( $line['quantity'] > 1 ) ? '<span class="ec_cart_summary_badge"><span class="ec_cart_summary_sr">' . esc_html( $t( 'cart_header_column4', 'Quantity', 'cart' ) ) . ': </span>' . esc_html( (string) $line['quantity'] ) . '</span>' : '';
				echo '<div class="ec_cart_price_row_v2 ec_cart_summary_line ec_cart_price_row_cartitem_' . esc_attr( (string) $n ) . '"><div class="ec_cart_image_row_v2">' . ( '' !== $line['image'] ? '<img src="' . esc_url( $line['image'] ) . '" alt="" />' : '' ) . $badge . '</div><div class="ec_cart_price_row_label_v2"><span class="ec_cart_summary_title">' . esc_html( $line['title'] ) . '</span>' . $this->ec_sample_options( $line, true ) . '</div><div class="ec_cart_price_row_total_v2">' . esc_html( $line['total'] ) . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $badge and ec_sample_options() are escaped.
			}
			echo '</div>';
			$offers = function_exists( 'wp_easycart_offers_active' ) && wp_easycart_offers_active();
			$codes  = '';
			$row    = function ( $kind, $label, $open, $placeholder, $part ) use ( $t ) {
				return '<div class="ec_checkout_code ec_checkout_code_' . esc_attr( $kind ) . ( $open ? ' is-open' : '' ) . '"><button type="button" class="ec_checkout_code_toggle" aria-expanded="' . ( $open ? 'true' : 'false' ) . '" tabindex="-1"><span>' . esc_html( $label ) . '</span></button><div class="ec_checkout_code_body"><div class="ec_cart_input_row ec_cart_input_button_row ' . esc_attr( $part ) . '"><div class="ec_cart_input_column"><input type="text" placeholder="' . esc_attr( $placeholder ) . '" tabindex="-1" /></div><div class="ec_cart_button_column"><div class="ec_cart_button">' . esc_html( $t( 'cart_simple_apply', 'Apply', 'cart_coupons' ) ) . '</div></div></div></div></div>';
			};
			if ( $offers || get_option( 'ec_option_show_coupons' ) ) {
				$codes .= $row( $offers ? 'offers' : 'coupon', $t( 'cart_coupon_toggle', 'Add a coupon code', 'cart_coupons' ), true, $t( 'cart_enter_coupon', 'Enter Coupon Code', 'cart_coupons' ), 'ec_cart_coupon_part' );
			}
			if ( get_option( 'ec_option_show_giftcards' ) ) {
				$codes .= $row( 'giftcard', $t( 'cart_gift_card_toggle', 'Use a gift card', 'cart_coupons' ), false, $t( 'cart_enter_gift_code', 'Enter Gift Card', 'cart_coupons' ), 'ec_cart_giftcard_part' );
			}
			if ( '' !== $codes ) {
				echo '<div class="ec_checkout_codes">' . $codes . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.
			}
			echo '<div class="ec_checkout_summary_totals">';
			$this->ec_sample_totals( $subtotal, $shipping, $tax );
			echo '</div>';
			/* WP EasyCart PRO's blocks "Below the order summary" print on the details step ( wp_easycart_checkout_details_right_end ). */
			if ( 'details' === $step ) {
				$this->ec_sample_slot( $settings, 'summary' );
			}
			echo '</div></div>';
		}

		/**
		 * The sample's totals lines ( ec_cart_totals.php's rows ).
		 *
		 * @param float      $subtotal Subtotal.
		 * @param float|null $shipping Shipping, null for none.
		 * @param float      $tax      Tax.
		 */
		protected function ec_sample_totals( $subtotal, $shipping, $tax ) {
			$t    = $this->ec_sample_text();
			$rows = array( array( 'ec_cart_price_row_subtotal', $t( 'cart_totals_subtotal', 'Cart Subtotal', 'cart_totals' ), $subtotal ) );
			if ( null !== $shipping ) {
				$rows[] = array( 'ec_cart_price_row_shipping_total', $t( 'cart_totals_shipping', 'Shipping', 'cart_totals' ), $shipping );
			}
			$rows[] = array( 'ec_cart_price_row_tax_total', $t( 'cart_totals_tax', 'Tax', 'cart_totals' ), $tax );
			$rows[] = array( 'ec_order_total', $t( 'cart_totals_grand_total', 'Grand Total', 'cart_totals' ), $subtotal + (float) $shipping + $tax );
			foreach ( $rows as $row ) {
				echo '<div class="ec_cart_price_row ' . esc_attr( $row[0] ) . '"><div class="ec_cart_price_row_label">' . esc_html( $row[1] ) . '</div><div class="ec_cart_price_row_total">' . esc_html( WP_EasyCart_Elementor_Checkout_Module::price( $row[2] ) ) . '</div></div>';
			}
		}

		/**
		 * A sample line's options: named as the summary lines name them since 6.0.6 ( "Color: Blue" ), or the choices alone as the classic
		 * payment step's review lists them.
		 *
		 * @param array $line  Sample line ( WP_EasyCart_Elementor_Checkout_Module::sample_lines() ).
		 * @param bool  $named Whether each choice carries its option's name.
		 * @return string HTML.
		 */
		protected function ec_sample_options( $line, $named ) {
			$rows = ( isset( $line['option_rows'] ) && is_array( $line['option_rows'] ) ) ? $line['option_rows'] : array();
			if ( ! $rows ) {
				return ( '' !== $line['options'] ) ? '<dl><dt>' . esc_html( $line['options'] ) . '</dt></dl>' : '';
			}
			$html = '<dl>';
			foreach ( $rows as $option ) {
				$html .= '<dt>' . ( $named ? '<span class="ec_cart_line_option_name">' . esc_html( $option[0] ) . ':</span> ' : '' ) . esc_html( $option[1] ) . '</dt>';
			}
			return $html . '</dl>';
		}

		/**
		 * The sample's wording: the store's phrase ( a Texts setting wins, through push_texts() ), as text.
		 *
		 * @return callable ( $key, $fallback, $section ) => string.
		 */
		protected function ec_sample_text() {
			return function ( $key, $fallback, $section ) {
				return wp_strip_all_tags( WP_EasyCart_Elementor_Checkout_Module::text( $key, $fallback, $section ) );
			};
		}

		/**
		 * A sample field: a label and a read-only box, in a row or a half row.
		 *
		 * @return callable ( $label, $value = '', $half = '' left | right ) => string HTML.
		 */
		protected function ec_sample_field() {
			return function ( $label, $value = '', $half = '' ) {
				$html = '<label>' . esc_html( $label ) . '</label><input type="text" value="' . esc_attr( $value ) . '" tabindex="-1" readonly />';
				return ( '' === $half ) ? '<div class="ec_cart_input_row">' . $html . '</div>' : '<div class="ec_cart_input_' . esc_attr( $half ) . '_half">' . $html . '</div>';
			};
		}
	}

endif;
