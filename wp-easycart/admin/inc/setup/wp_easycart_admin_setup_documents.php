<?php
/**
 * WP EasyCart Admin — Settings › Documents as a setup page ( 6.0.7, D14 of the remaining settings plan, as recommended:
 * https://claude.ai/artifact/TZiracjvGp8mNgXcPKTQxe ).
 *
 * A tile per document ( the receipt, the shipped email, the packing slip; the invoice PDF and email, gift receipts and credit notes on
 * Pro ), each with when it goes out, its profiles and Preview ( drawn for the latest order, the Email page's dialog ); then a card each
 * for gift orders, business documents, what customers can print and download, notes for buyers, pay links, and rules and attachments.
 * Each document's editor and each part's settings stay the declared sections ( wp_easycart_admin_documents draws the editors, WP
 * EasyCart PRO fills its parts ), drawn whole in a box under the page that the tile's or card's Edit opens.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_setup_documents' ) && class_exists( 'wp_easycart_admin_setup_area' ) ) :

	class wp_easycart_admin_setup_documents extends wp_easycart_admin_setup_area {

		/** The declared page this page is drawn in place of. */
		const PAGE = 'documents';

		/** The documents: section => type, plan, when it goes out. */
		const DOCUMENTS = array(
			'receipt'             => array( 'receipt', '' ),
			'shipping'            => array( 'shipping', '' ),
			'refund'              => array( 'refund', '' ), /* 6.0.8 */
			'pickup-ready'        => array( 'pickup_ready', '' ), /* 6.0.8 */
			'packing-slip'        => array( 'packing_slip', '' ),
			'invoice'             => array( 'invoice', 'pro' ),
			'invoice-email'       => array( 'invoice_email', 'pro' ),
			'gift-receipt'        => array( 'gift_receipt', 'pro' ),
			'credit-note'         => array( 'credit_note', 'pro' ),
			'return-instructions' => array( 'return_instructions', 'pro' ), /* 6.0.8 */
			'booking-emails'      => array( 'booking_email', 'pro' ), /* 6.0.8 */
		);

		/**
		 * The documents shown ( 6.0.8: Booking emails wait until the store takes bookings, wp_easycart_admin_features::SECTIONS ).
		 *
		 * @return array DOCUMENTS without the documents of features that are off.
		 */
		private static function documents() {
			$docs = self::DOCUMENTS;
			if ( class_exists( 'wp_easycart_admin_features' ) && isset( wp_easycart_admin_features::SECTIONS['documents'] ) ) {
				foreach ( wp_easycart_admin_features::SECTIONS['documents'] as $section => $feature ) {
					if ( ! wp_easycart_admin_features::on( $feature ) ) {
						unset( $docs[ $section ] );
					}
				}
			}
			return $docs;
		}

		/** The parts: id => the declared sections its box holds. */
		const PARTS = array(
			'gifts'     => array( 'gifts' ),
			'business'  => array( 'invoicing', 'po-numbers', 'terms' ),
			'downloads' => array( 'downloads' ),
			'notes'     => array( 'buyer-notes' ),
			'pay'       => array( 'pay-links' ),
			'rules'     => array( 'rules', 'attachments' ),
		);

		public function slug() {
			return 'documents';
		}

		public function title() {
			return __( 'Documents', 'wp-easycart' );
		}

		/** A part of Store setup › Emails and documents. */
		public function stage() {
			return 'how_buy';
		}

		public function parent() {
			return 'emails';
		}

		public function order() {
			return 21;
		}

		public function icon() {
			return 'file-text';
		}

		/** No sidebar entry of its own: the settings list has Documents. */
		public function group() {
			return '';
		}

		public function has_page() {
			return class_exists( 'wp_easycart_admin_settings_registry' ) && wp_easycart_admin_settings_registry::has( self::PAGE ) && class_exists( 'wp_easycart_documents' ) && class_exists( 'wp_easycart_admin_documents' );
		}

		public function page_slug() {
			return self::PAGE;
		}

		public function nav_title() {
			return __( 'Documents', 'wp-easycart' );
		}

		public function description() {
			return __( 'What your receipt, shipped email, packing slip and invoices show, who gets which, and what customers can print.', 'wp-easycart' );
		}

		public function url() {
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE );
		}

		/** Every setting is in a box on this page. */
		public function draws_key( $key ) {
			return true;
		}

		public function print_header_actions() {
			echo '<a class="ecv2-btn" href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=email-setup' ) ) . '">' . esc_html__( 'Email', 'wp-easycart' ) . '</a>';
		}

		public function history_pages() {
			return array( self::PAGE );
		}

		/* ---- What the store has ---- */

		/** Whether WP EasyCart PRO's documents are on ( wp_easycart_documents::pro_enabled() ). */
		private static function pro() {
			return class_exists( 'wp_easycart_documents' ) && wp_easycart_documents::pro_enabled();
		}

		/** The words for each document: name, when it goes out. */
		private static function words() {
			return array(
				'receipt'             => array( __( 'Order receipt', 'wp-easycart' ), __( 'Every paid order, to the customer and your store', 'wp-easycart' ) ),
				'shipping'            => array( __( 'Shipped email', 'wp-easycart' ), __( 'When you add tracking and tell the customer', 'wp-easycart' ) ),
				'refund'              => array( __( 'Refund email', 'wp-easycart' ), __( 'When you refund some or all of an order', 'wp-easycart' ) ),
				'pickup-ready'        => array( __( 'Ready for pickup', 'wp-easycart' ), __( 'When an order is ready to collect', 'wp-easycart' ) ), /* 6.0.8 */
				'packing-slip'        => array( __( 'Packing slip', 'wp-easycart' ), __( 'Printed from the order screen', 'wp-easycart' ) ),
				'invoice'             => array( __( 'Invoice PDF', 'wp-easycart' ), __( 'Attached to the receipt, or printed', 'wp-easycart' ) ),
				'invoice-email'       => array( __( 'Invoice email', 'wp-easycart' ), __( 'When you send an invoice', 'wp-easycart' ) ),
				'gift-receipt'        => array( __( 'Gift receipt', 'wp-easycart' ), __( 'For gift orders, with no prices', 'wp-easycart' ) ),
				'credit-note'         => array( __( 'Credit note', 'wp-easycart' ), __( 'For each refund', 'wp-easycart' ) ),
				'return-instructions' => array( __( 'Return instructions', 'wp-easycart' ), __( 'When you send a customer how to return items', 'wp-easycart' ) ), /* 6.0.8 */
				'booking-emails'      => array( __( 'Booking emails', 'wp-easycart' ), __( 'When you accept, decline, move or cancel a booking, and before each one', 'wp-easycart' ) ), /* 6.0.8 */
			);
		}

		/** A document's profiles ( id => name ). */
		private static function profiles( $type ) {
			$out = array();
			if ( class_exists( 'wp_easycart_documents' ) && wp_easycart_documents::is_type( $type ) ) {
				foreach ( wp_easycart_documents::profile_list( $type ) as $id => $info ) {
					$out[ $id ] = (string) $info['name'];
				}
			}
			return $out;
		}

		/** Whether an option is on. */
		private static function on( $key, $default = 0 ) {
			return (bool) (int) get_option( $key, $default );
		}

		/* ---- Summary ---- */

		public function summary() {
			if ( ! $this->has_page() ) {
				return array(
					'status'   => 'own',
					'sentence' => '',
					'lines'    => array(),
					'action'   => null,
				);
			}
			$count = 0;
			foreach ( self::documents() as $section => $doc ) {
				$count += ( '' === $doc[1] || self::pro() ) ? 1 : 0;
			}
			return array(
				'status'   => 'ready',
				/* translators: %s: number of documents */
				'sentence' => sprintf( _n( '%s document is ready for every order.', '%s documents are ready for every order.', $count, 'wp-easycart' ), number_format_i18n( $count ) ),
				'lines'    => array(),
				'action'   => array(
					'label' => __( 'Open', 'wp-easycart' ),
					'url'   => $this->url(),
				),
			);
		}

		/* ---- Fine-tune: the boxes ---- */

		public function fine_tune() {
			$words  = self::words();
			$groups = array();
			foreach ( self::documents() as $section => $doc ) {
				$locked   = 'pro' === $doc[1] && ! self::pro();
				$groups[] = array(
					'id'       => 'doc_' . sanitize_key( $section ),
					'title'    => $words[ $section ][0],
					'text'     => $words[ $section ][1],
					'state'    => $locked ? $this->plan_words( 'pro' ) : '',
					'tone'     => $locked ? 'plan' : 'off',
					'sections' => array( $section ),
				);
			}
			$titles = array(
				'gifts'     => array( __( 'Gift orders', 'wp-easycart' ), 'pro' ),
				'business'  => array( __( 'Invoice numbers, PO numbers and payment terms', 'wp-easycart' ), 'pro' ),
				'downloads' => array( __( 'What customers can print and download', 'wp-easycart' ), '' ),
				'notes'     => array( __( 'Notes for buyers', 'wp-easycart' ), '' ),
				'pay'       => array( __( 'Pay links', 'wp-easycart' ), '' ),
				'rules'     => array( __( 'Document rules and email attachments', 'wp-easycart' ), 'pro' ),
			);
			foreach ( self::PARTS as $id => $sections ) {
				$locked   = 'pro' === $titles[ $id ][1] && ! self::pro();
				$groups[] = array(
					'id'       => 'part_' . $id,
					'title'    => $titles[ $id ][0],
					'text'     => '',
					'state'    => $locked ? $this->plan_words( 'pro' ) : '',
					'tone'     => $locked ? 'plan' : 'off',
					'sections' => $sections,
				);
			}
			return array(
				'page'         => self::PAGE,
				'keys'         => array(),
				'empty'        => '',
				'groups'       => $groups,
				'groups_title' => __( 'Every document and setting', 'wp-easycart' ),
				'groups_text'  => __( 'Each document’s profiles and what each shows, with its preview. Edit above opens its box.', 'wp-easycart' ),
			);
		}

		public function all_settings() {
			return array(
				array(
					'label' => __( 'Email', 'wp-easycart' ),
					'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=email-setup' ),
					'desc'  => __( 'Who emails come from, whether they arrive, which go out and their words.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Documents, as one list', 'wp-easycart' ),
					'url'   => add_query_arg( 'view', 'all', $this->url() ),
					'desc'  => __( 'Every document and setting in its section, as before.', 'wp-easycart' ),
				),
			);
		}

		public function enqueue() {
			$base = plugins_url( '/admin/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			wp_enqueue_style( 'wp_easycart_admin_setup_store_v2_css', $base . 'css/setup-store-v2.css', array( 'wp_easycart_admin_setup_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_products_v2_css', $base . 'css/setup-products-v2.css', array( 'wp_easycart_admin_setup_store_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_accounts_v2_css', $base . 'css/setup-accounts-v2.css', array( 'wp_easycart_admin_setup_products_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_marketing_v2_css', $base . 'css/setup-marketing-v2.css', array( 'wp_easycart_admin_setup_accounts_v2_css' ), EC_CURRENT_VERSION );
			/* The preview dialog is the Email page's ( its script draws a document for the latest order ). */
			wp_enqueue_script( 'wp_easycart_admin_setup_emails_v2_js', $base . 'js/setup-emails-v2.js', array( 'jquery', 'wp_easycart_admin_setup_v2_js' ), EC_CURRENT_VERSION, true );
			wp_enqueue_script( 'wp_easycart_admin_setup_documents_v2_js', $base . 'js/setup-documents-v2.js', array( 'jquery', 'wp_easycart_admin_setup_v2_js' ), EC_CURRENT_VERSION, true );
		}

		/* ---- Building blocks ---- */

		/** A small state chip. */
		private static function pill( $tone, $words ) {
			return '<span class="ecac-pill is-' . esc_attr( $tone ) . '">' . esc_html( $words ) . '</span>';
		}

		/** A button that opens a box under the page. */
		private static function open_button( $group, $words ) {
			return '<button type="button" class="ecv2-btn ecv2-btn-sm" data-dc-open="' . esc_attr( $group ) . '">' . esc_html( $words ) . '</button>';
		}

		/** A card: heading, lines ( tone, words ), its Edit button. */
		private function card( $id, $icon, $title, $line, $plan, $state, $lines, $button ) {
			$svg  = class_exists( 'wp_easycart_admin_settings_icons' ) ? wp_easycart_admin_settings_icons::svg( $icon ) : '';
			$chip = ( 'pro' === $plan && ! self::pro() ) ? ' <span class="ecpr-plan">' . esc_html( $this->plan_words( 'pro' ) ) . '</span>' : '';
			echo '<section class="ecsd2-card" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id ) . '_title">';
			echo '<div class="ecsd2-head ecsd2-head-flat"><span class="ecsd2-ic" aria-hidden="true">' . $svg . '</span><div class="ecsd2-head-text"><h2 id="' . esc_attr( $id ) . '_title">' . esc_html( $title ) . $chip . '</h2><p>' . esc_html( $line ) . '</p></div>' . $state . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG and escaped parts.
			if ( $lines ) {
				echo '<div class="ecan-step-text ecse-lines">';
				foreach ( $lines as $l ) {
					echo '<span class="ecan-check is-' . esc_attr( $l[0] ) . '">' . esc_html( $l[1] ) . '</span>';
				}
				echo '</div>';
			}
			echo '<div class="ecmk-links">' . $button . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
			echo '</section>';
		}

		/* ---- The page ---- */

		public function render_page() {
			echo '<div class="ecsd2 ecpr ecac ecmk ecan ecdc">';
			$this->print_documents();
			$this->print_parts();
			echo '</div>';
		}

		/** A tile per document. */
		private function print_documents() {
			$words   = self::words();
			$preview = array( 'receipt', 'shipping', 'refund', 'packing_slip', 'invoice' );
			$order   = class_exists( 'wp_easycart_documents' ) ? (int) wp_easycart_documents::preview_order_id() : 0;
			?>
			<section class="ecsd2-card" id="dc_documents" aria-labelledby="dc_documents_title">
				<div class="ecsd2-head ecsd2-head-flat"><span class="ecsd2-ic" aria-hidden="true"><?php echo class_exists( 'wp_easycart_admin_settings_icons' ) ? wp_easycart_admin_settings_icons::svg( 'file-text' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span><div class="ecsd2-head-text"><h2 id="dc_documents_title"><?php esc_html_e( 'Your documents', 'wp-easycart' ); ?></h2><p><?php esc_html_e( 'Each one has profiles: sets of what it shows, chosen per order by your rules or by hand.', 'wp-easycart' ); ?></p></div></div>
				<ul class="ecdc-tiles">
					<?php foreach ( self::documents() as $section => $doc ) : ?>
						<?php
						$locked   = 'pro' === $doc[1] && ! self::pro();
						$profiles = self::profiles( $doc[0] );
						?>
						<li class="ecdc-tile<?php echo $locked ? ' is-locked' : ''; ?>" data-dc-doc="<?php echo esc_attr( $section ); ?>">
							<b><?php echo esc_html( $words[ $section ][0] ); ?><?php echo $locked ? ' <span class="ecpr-plan">' . esc_html( $this->plan_words( 'pro' ) ) . '</span>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?></b>
							<span><?php echo esc_html( $words[ $section ][1] ); ?></span>
							<?php if ( $profiles ) : ?>
								<?php /* translators: 1: number of profiles, 2: their names */ ?>
								<span class="ecdc-profiles"><?php echo esc_html( sprintf( _n( '%1$s profile: %2$s', '%1$s profiles: %2$s', count( $profiles ), 'wp-easycart' ), number_format_i18n( count( $profiles ) ), implode( ', ', $profiles ) ) ); ?></span>
							<?php endif; ?>
							<span class="ecdc-tile-actions">
								<?php if ( $order > 0 && in_array( $doc[0], $preview, true ) && ! $locked ) : ?>
									<button type="button" class="ecv2-btn ecv2-btn-sm" data-ecsu-mail-open="<?php echo esc_attr( $doc[0] ); ?>" aria-haspopup="dialog"><?php esc_html_e( 'Preview', 'wp-easycart' ); ?></button>
								<?php endif; ?>
								<?php echo self::open_button( 'doc_' . sanitize_key( $section ), $locked ? __( 'See it', 'wp-easycart' ) : __( 'Edit', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php if ( ! self::pro() ) : ?>
					<?php $onclick = class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::onclick( 'documents', 'invoice' ) : ''; ?>
					<div class="ecmk-lock"><span><?php esc_html_e( 'Invoice PDFs, invoice emails, gift receipts and credit notes come with Pro. The receipt, the shipped email and the packing slip work on every plan.', 'wp-easycart' ); ?></span><button type="button" class="ecv2-btn ecv2-btn-primary" onclick="<?php echo esc_attr( $onclick ); ?>"><?php echo esc_html( $this->pro_button_words() ); ?></button></div>
				<?php endif; ?>
			</section>
			<?php
		}

		/** A card per part. */
		private function print_parts() {
			$pro = self::pro();

			$gifts = self::on( 'ec_option_gift_purchases' );
			$this->card( 'dc_gifts', 'gift', __( 'Gift orders', 'wp-easycart' ), __( 'Let customers mark a gift, where checkout asks, the message, and what the recipient gets.', 'wp-easycart' ), 'pro', $pro ? self::pill( $gifts ? 'on' : 'off', $gifts ? __( 'On', 'wp-easycart' ) : __( 'Off', 'wp-easycart' ) ) : '', $pro ? array( $gifts ? array( 'on', __( 'Checkout asks whether the order is a gift.', 'wp-easycart' ) ) : array( 'off', __( 'Checkout doesn’t ask about gifts.', 'wp-easycart' ) ) ) : array(), self::open_button( 'part_gifts', __( 'Edit', 'wp-easycart' ) ) );

			$numbers = self::on( 'ec_option_invoice_numbering' );
			$po      = self::on( 'ec_option_po_numbers' );
			$terms   = self::on( 'ec_option_payment_terms' );
			$lines   = array();
			if ( $pro ) {
				/* translators: %s: next invoice number */
				$lines[] = $numbers ? array( 'on', sprintf( __( 'Invoices are numbered; the next is %s.', 'wp-easycart' ), (string) get_option( 'ec_option_invoice_next_number', '1' ) ) ) : array( 'off', __( 'Invoices use the order number.', 'wp-easycart' ) );
				$lines[] = $po ? array( 'on', __( 'Checkout asks for a PO number.', 'wp-easycart' ) ) : array( 'off', __( 'No PO numbers.', 'wp-easycart' ) );
				$lines[] = $terms ? array( 'on', __( 'Payment terms are offered, such as Net 30.', 'wp-easycart' ) ) : array( 'off', __( 'No payment terms.', 'wp-easycart' ) );
			}
			$this->card( 'dc_business', 'hash', __( 'Business documents', 'wp-easycart' ), __( 'Invoice numbers, credit notes, PO numbers and payment terms, for stores that invoice.', 'wp-easycart' ), 'pro', '', $lines, self::open_button( 'part_business', __( 'Edit', 'wp-easycart' ) ) );

			$lines   = array();
			$lines[] = self::on( 'ec_option_account_print_receipt', 1 ) ? array( 'on', __( 'Customers can print their receipt from My Account.', 'wp-easycart' ) ) : array( 'off', __( 'No print link in My Account.', 'wp-easycart' ) );
			$lines[] = self::on( 'ec_option_success_print_receipt', 1 ) ? array( 'on', __( 'And from the order confirmation page.', 'wp-easycart' ) ) : array( 'off', __( 'No print link on the order confirmation page.', 'wp-easycart' ) );
			$this->card( 'dc_downloads', 'download', __( 'What customers can print and download', 'wp-easycart' ), __( 'Print links on My Account and the confirmation page; PDFs with Pro.', 'wp-easycart' ), '', '', $lines, self::open_button( 'part_downloads', __( 'Edit', 'wp-easycart' ) ) );

			$set = 0;
			foreach ( array( 'ec_option_store_note_confirmation', 'ec_option_store_note_email', 'ec_option_store_note_account' ) as $key ) {
				$set += '' !== trim( wp_strip_all_tags( (string) get_option( $key, '' ) ) ) ? 1 : 0;
			}
			/* translators: %s: number of places */
			$this->card( 'dc_notes', 'message', __( 'Notes for buyers', 'wp-easycart' ), __( 'One note for every order, on the confirmation page, the receipt and My Account.', 'wp-easycart' ), '', self::pill( $set ? 'on' : 'off', $set ? sprintf( _n( '%s place', '%s places', $set, 'wp-easycart' ), number_format_i18n( $set ) ) : __( 'None', 'wp-easycart' ) ), array(), self::open_button( 'part_notes', $set ? __( 'Edit', 'wp-easycart' ) : __( 'Write a note', 'wp-easycart' ) ) );

			$pay   = self::on( 'ec_option_order_pay_links', 1 );
			$lines = array();
			if ( $pay && class_exists( 'wp_easycart_order_pay' ) && method_exists( 'wp_easycart_order_pay', 'online' ) && ! wp_easycart_order_pay::online() ) {
				$lines[] = array( 'warn', __( 'No card payment set up yet: the link shows your bank transfer details only.', 'wp-easycart' ) );
			}
			$this->card( 'dc_pay', 'credit-card', __( 'Pay links', 'wp-easycart' ), __( 'Let customers pay an unpaid order from a link in its invoice.', 'wp-easycart' ), '', self::pill( $pay ? 'on' : 'off', $pay ? __( 'On', 'wp-easycart' ) : __( 'Off', 'wp-easycart' ) ), $lines, self::open_button( 'part_pay', __( 'Edit', 'wp-easycart' ) ) );

			$rules = get_option( 'ec_option_document_rules', array() );
			$count = is_array( $rules ) ? count( $rules ) : 0;
			/* translators: %s: number of rules */
			$this->card( 'dc_rules', 'sliders', __( 'Rules and attachments', 'wp-easycart' ), __( 'Which profile each order gets, and what is attached to each email.', 'wp-easycart' ), 'pro', $pro ? self::pill( $count ? 'on' : 'off', $count ? sprintf( _n( '%s rule', '%s rules', $count, 'wp-easycart' ), number_format_i18n( $count ) ) : __( 'No rules', 'wp-easycart' ) ) : '', array(), self::open_button( 'part_rules', __( 'Edit', 'wp-easycart' ) ) );
		}

		/** The Email page's preview tiles and dialog, drawn for the latest order. */
		public function render_preview() {
			if ( class_exists( 'wp_easycart_admin_setup_emails' ) ) {
				$emails = new wp_easycart_admin_setup_emails();
				$emails->render_preview();
			}
		}
	}

endif;
