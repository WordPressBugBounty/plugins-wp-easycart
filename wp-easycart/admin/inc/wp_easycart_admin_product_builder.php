<?php
/**
 * WP EasyCart Admin Product Builder
 *
 * Products › Add product ( 6.0.7, guided setup Part 1, D5 ): one page that asks what the seller is selling in their own words, then
 * only what that kind needs, with the product page drawn beside it. Nothing is made until Create, which returns to the products list.
 * The kinds ( D19, D20 ) only shape the questions: the product is saved with the type switches WP EasyCart already has, and its kind
 * is kept in ec_product.product_kind / product_kind_label for the products list and the editor to show.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/wp_easycart_admin_ai.php'; /* Write with AI, which the builder asks */

if ( ! class_exists( 'wp_easycart_admin_product_builder' ) ) :

	/**
	 * The product builder page, its data and Create.
	 */
	class wp_easycart_admin_product_builder {

		/** Nonce action of the builder's requests. */
		const NONCE = 'wp-easycart-ecv2-product-builder';

		/** Database version with ec_product.product_kind / product_kind_label. */
		const DB = 137;

		/** How often each kind was picked and how it was found, never the words typed ( D20: the check-in reads it ). */
		const COUNTS_OPTION = 'wp_easycart_product_kind_counts';

		/** User meta: how each person last started a product ( like | usual | blank | guide ) and the product last copied ( Quick start, D4 ). */
		const START_META = 'wp_easycart_product_builder_start';

		/** Active products a store has before the page offers Quick start ( D1 ). */
		const QUICK_MIN = 3;

		/**
		 * Hooks.
		 */
		public static function init() {
			add_action( 'wp_ajax_ecv2_product_builder', array( __CLASS__, 'ajax' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		}

		/**
		 * Whether the kind columns exist.
		 *
		 * @return bool
		 */
		public static function ready() {
			return (int) get_option( 'ec_option_db_new_version' ) >= self::DB;
		}

		/**
		 * Whether this request is the builder page.
		 *
		 * @return bool
		 */
		public static function is_screen() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which admin screen is shown; nothing is changed.
			$page    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			$subpage = isset( $_GET['subpage'] ) ? sanitize_key( wp_unslash( $_GET['subpage'] ) ) : '';
			$action  = isset( $_GET['ec_admin_form_action'] ) ? sanitize_key( wp_unslash( $_GET['ec_admin_form_action'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			return 'wp-easycart-products' === $page && ( '' === $subpage || 'products' === $subpage ) && 'add-new' === $action;
		}

		/**
		 * The builder's address.
		 *
		 * @param array $args Extra query arguments ( category => id preselects a category ).
		 * @return string
		 */
		public static function url( $args = array() ) {
			return add_query_arg( array_map( 'rawurlencode', (array) $args ), admin_url( 'admin.php?page=wp-easycart-products&subpage=products&ec_admin_form_action=add-new' ) );
		}

		/**
		 * Whether the person may make products.
		 *
		 * @return bool
		 */
		public static function can() {
			return current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' );
		}

		/* ---- What a seller can say they sell ---- */

		/**
		 * The groups the kinds are shown in.
		 *
		 * @return array list of array( key, label ).
		 */
		public static function groups() {
			return array(
				array( 'ship', __( 'Things that ship', 'wp-easycart' ) ),
				array( 'digital', __( 'Digital downloads', 'wp-easycart' ) ),
				array( 'access', __( 'Memberships and courses', 'wp-easycart' ) ),
				array( 'service', __( 'Services and events', 'wp-easycart' ) ),
				array( 'local', __( 'Local pickup', 'wp-easycart' ) ),
				array( 'other', __( 'Other ways to sell', 'wp-easycart' ) ),
			);
		}

		/**
		 * The kinds. Each keeps the seller's word and sets up what WP EasyCart already has: ships ( a physical product ), dl ( a digital
		 * download ), access ( pages limited to buyers ), bills ( a subscription ), or a base type of its own. Words are what shoppers'
		 * sellers type for it, lower case, separated by spaces: translations add their language's words.
		 *
		 * @return array list of kinds: id, name, g ( group ), words, flags ( ships, dl, access, bills, event, appt, custom, release, free,
		 *               lessons, coming ), base, presets ( option keys ), ex ( an example name ), files, gap ( what WP EasyCart lacks for it ),
		 *               pay, icon.
		 */
		public static function kinds() {
			$kinds = array(
				/* #776 ( Matt ): a plain thing that ships, the first chip: stock and a weight, no clothing presets. 6.0.7 ( Matt: "Start
				   from" offered only "+ Your own list" ): a plain Size and Color to start from ( gsize, gcolor ). */
				array(
					'id'      => 'general',
					'name'    => __( 'Physical item', 'wp-easycart' ),
					'g'       => 'ship',
					'words'   => __( 'product products item items physical goods retail widget parts accessory accessories gadget tool hardware general', 'wp-easycart' ),
					'ships'   => 1,
					'presets' => array( 'gsize', 'gcolor' ),
					'ex'      => __( 'Ceramic mug', 'wp-easycart' ),
					'icon'    => 'box',
				),
				array(
					'id'      => 'apparel',
					'name'    => __( 'Clothing & apparel', 'wp-easycart' ),
					'g'       => 'ship',
					'words'   => __( 'clothing clothes apparel t-shirt tee shirt hoodie sweatshirt merch merchandise hat cap dress socks pants trousers jeans shorts skirt leggings jacket coat sweater jumper shoes sneakers trainers boots sandals onesie uniform', 'wp-easycart' ),
					'ships'   => 1,
					'presets' => array( 'size', 'color', 'material', 'other' ),
					'ex'      => __( 'Classic Tee', 'wp-easycart' ),
					'icon'    => 'shirt',
				),
				array(
					'id'      => 'handmade',
					'name'    => __( 'Handmade or personalized item', 'wp-easycart' ),
					'g'       => 'ship',
					'words'   => __( 'handmade craft custom personalised personalized engraved monogram jewelry jewellery candle soap pottery made to order', 'wp-easycart' ),
					'ships'   => 1,
					'custom'  => 1,
					'presets' => array( 'wood', 'other' ),
					'ex'      => __( 'Engraved cutting board', 'wp-easycart' ),
				),
				array(
					'id'      => 'art',
					'name'    => __( 'Art print or poster', 'wp-easycart' ),
					'g'       => 'ship',
					'words'   => __( 'art print poster painting photo print canvas wall art illustration', 'wp-easycart' ),
					'ships'   => 1,
					'presets' => array( 'psize', 'frame' ),
					'ex'      => __( 'Sunset print', 'wp-easycart' ),
				),
				array(
					'id'      => 'book',
					'name'    => __( 'Printed book', 'wp-easycart' ),
					'g'       => 'ship',
					'words'   => __( 'book books paperback hardcover hardback novel cookbook comic zine', 'wp-easycart' ),
					'ships'   => 1,
					'presets' => array( 'format' ),
					'ex'      => __( 'The Little Cookbook', 'wp-easycart' ),
					'icon'    => 'book',
				),
				array(
					'id'      => 'food',
					'name'    => __( 'Food or drink that ships', 'wp-easycart' ),
					'g'       => 'ship',
					'words'   => __( 'food snack coffee beans tea sauce chocolate cookies jam honey spices wine', 'wp-easycart' ),
					'ships'   => 1,
					'presets' => array( 'bag', 'other' ),
					'ex'      => __( 'House blend coffee', 'wp-easycart' ),
				),
				array(
					'id'      => 'box',
					'name'    => __( 'Subscription box', 'wp-easycart' ),
					'g'       => 'ship',
					'words'   => __( 'subscription box monthly box coffee subscription wine club beer club club box of the month crate recurring delivery', 'wp-easycart' ),
					'ships'   => 1,
					'bills'   => 1,
					'presets' => array( 'bag', 'grind' ),
					'ex'      => __( 'Coffee of the month', 'wp-easycart' ),
				),
				array(
					'id'      => 'preorder',
					'name'    => __( 'Pre-order ( ships later )', 'wp-easycart' ),
					'g'       => 'ship',
					'words'   => __( 'preorder pre-order pre order coming soon release launch ships later backorder', 'wp-easycart' ),
					'ships'   => 1,
					'release' => 1,
					'presets' => array( 'size', 'other' ),
					'ex'      => __( 'Spring hoodie', 'wp-easycart' ),
				),
				array(
					'id'     => 'pod',
					'name'   => __( 'Print on demand', 'wp-easycart' ),
					'g'      => 'ship',
					'words'  => __( 'print on demand printful printify pod dropship dropshipping', 'wp-easycart' ),
					'ships'  => 1,
					'coming' => 1,
				),
				array(
					'id'    => 'ebook',
					'name'  => __( 'eBook', 'wp-easycart' ),
					'g'     => 'digital',
					'words' => __( 'ebook e-book e book pdf epub kindle guide workbook digital book', 'wp-easycart' ),
					'dl'    => 1,
					'files' => __( 'PDF, EPUB or MOBI', 'wp-easycart' ),
					'ex'    => __( 'The Little Cookbook ( eBook )', 'wp-easycart' ),
					'icon'  => 'book',
				),
				array(
					'id'    => 'audio',
					'name'  => __( 'Music or audio', 'wp-easycart' ),
					'g'     => 'digital',
					'words' => __( 'music album song track mp3 wav audio audiobook sample pack beats', 'wp-easycart' ),
					'dl'    => 1,
					'files' => __( 'a ZIP of MP3 or WAV files', 'wp-easycart' ),
					'ex'    => __( 'Night Drive ( album )', 'wp-easycart' ),
				),
				array(
					'id'    => 'photo',
					'name'  => __( 'Photos, digital art or presets', 'wp-easycart' ),
					'g'     => 'digital',
					'words' => __( 'photo photos stock lightroom presets digital art wallpaper printable', 'wp-easycart' ),
					'dl'    => 1,
					'files' => __( 'JPG, PNG or a ZIP', 'wp-easycart' ),
					'ex'    => __( 'Film presets pack', 'wp-easycart' ),
				),
				array(
					'id'    => 'template',
					'name'  => __( 'Templates or files', 'wp-easycart' ),
					'g'     => 'digital',
					'words' => __( 'template templates canva notion spreadsheet planner pattern font svg cricut file files', 'wp-easycart' ),
					'dl'    => 1,
					'files' => __( 'PDF, ZIP or any file', 'wp-easycart' ),
					'ex'    => __( 'Budget planner', 'wp-easycart' ),
				),
				array(
					'id'    => 'video',
					'name'  => __( 'Video', 'wp-easycart' ),
					'g'     => 'digital',
					'words' => __( 'video film tutorial recording', 'wp-easycart' ),
					'dl'    => 1,
					'files' => __( 'MP4 or a ZIP', 'wp-easycart' ),
					'ex'    => __( 'Knife skills video', 'wp-easycart' ),
				),
				array(
					'id'    => 'software',
					'name'  => __( 'Software or plugin', 'wp-easycart' ),
					'g'     => 'digital',
					'words' => __( 'software plugin app theme script code', 'wp-easycart' ),
					'dl'    => 1,
					'files' => __( 'a ZIP', 'wp-easycart' ),
					'gap'   => __( 'License keys aren’t issued by WP EasyCart yet; buyers get the file and their order number.', 'wp-easycart' ),
					'ex'    => __( 'Photo resizer', 'wp-easycart' ),
				),
				array(
					'id'    => 'free',
					'name'  => __( 'Free download', 'wp-easycart' ),
					'g'     => 'digital',
					'words' => __( 'free freebie lead magnet giveaway', 'wp-easycart' ),
					'dl'    => 1,
					'free'  => 1,
					'files' => __( 'any file', 'wp-easycart' ),
					'ex'    => __( 'Free starter guide', 'wp-easycart' ),
				),
				array(
					'id'     => 'membership',
					'name'   => __( 'Membership content', 'wp-easycart' ),
					'g'      => 'access',
					'words'  => __( 'membership members member club book club community exclusive content premium content patreon fan subscribers only', 'wp-easycart' ),
					'access' => 1,
					'pay'    => 'month',
					'ex'     => __( 'Recipe Club', 'wp-easycart' ),
					'icon'   => 'lock',
				),
				array(
					'id'      => 'course',
					'name'    => __( 'Online course', 'wp-easycart' ),
					'g'       => 'access',
					'words'   => __( 'online course course lessons training program programme academy masterclass e-learning', 'wp-easycart' ),
					'access'  => 1,
					'pay'     => 'once',
					'lessons' => 1,
					'gap'     => __( 'Releasing lessons over time and tracking each student’s progress aren’t in WP EasyCart yet; every lesson opens as soon as they buy.', 'wp-easycart' ),
					'ex'      => __( 'Sourdough basics', 'wp-easycart' ),
					'icon'    => 'lock',
				),
				array(
					'id'     => 'newsletter',
					'name'   => __( 'Paid newsletter or articles', 'wp-easycart' ),
					'g'      => 'access',
					'words'  => __( 'newsletter articles posts premium articles paywall paid posts', 'wp-easycart' ),
					'access' => 1,
					'pay'    => 'month',
					'ex'     => __( 'The Insider letter', 'wp-easycart' ),
					'icon'   => 'lock',
				),
				array(
					'id'      => 'tickets',
					'name'    => __( 'Event tickets', 'wp-easycart' ),
					'g'       => 'service',
					'words'   => __( 'ticket tickets event concert show gig conference festival admission party', 'wp-easycart' ),
					'event'   => 1,
					'book'    => 'sessions', /* 6.0.8: a booking product while bookings are on */
					'exempt'  => 1,
					'presets' => array( 'ticket' ),
					'gap'     => __( 'Scannable tickets and check-in at the door aren’t in WP EasyCart yet.', 'wp-easycart' ),
					'ex'      => __( 'Summer launch party', 'wp-easycart' ),
					'icon'    => 'ticket',
				),
				array(
					'id'      => 'workshop',
					'name'    => __( 'Class or workshop', 'wp-easycart' ),
					'g'       => 'service',
					'words'   => __( 'class classes workshop yoga pilates bootcamp in-person cooking class lesson', 'wp-easycart' ),
					'event'   => 1,
					'book'    => 'sessions',
					'exempt'  => 1,
					'presets' => array( 'session' ),
					'ex'      => __( 'Beginner pottery class', 'wp-easycart' ),
					'icon'    => 'ticket',
				),
				array(
					'id'      => 'appointment',
					'name'    => __( 'Consultation or appointment', 'wp-easycart' ),
					'g'       => 'service',
					'words'   => __( 'consultation appointment booking coaching call therapy meeting session 1:1 one-to-one', 'wp-easycart' ) . ' ' . __( 'therapist therapists counseling counselling counselor counsellor massage', 'wp-easycart' ),
					'appt'    => 1,
					'book'    => 'appointment',
					'presets' => array( 'length' ),
					'ex'      => __( '30-minute consultation', 'wp-easycart' ),
					'icon'    => 'cal',
				),
				/* 6.0.8: kinds that need bookings ( WP EasyCart PRO 6.0.8, licensed ). */
				array(
					'id'        => 'table',
					'name'      => __( 'Table or reservation', 'wp-easycart' ),
					'g'         => 'service',
					'words'     => __( 'table reservation reserve dinner restaurant tasting seat seats booking', 'wp-easycart' ),
					'book'      => 'appointment',
					'book_only' => 1,
					'exempt'    => 1,
					'ex'        => __( 'Dinner for two', 'wp-easycart' ),
					'icon'      => 'cal',
				),
				array(
					'id'        => 'rental',
					'name'      => __( 'Rental by the hour or day', 'wp-easycart' ),
					'g'         => 'service',
					'words'     => __( 'rental rent hire bike kayak boat equipment car van tool camera rent out', 'wp-easycart' ),
					'book'      => 'rental',
					'book_only' => 1,
					'exempt'    => 1,
					'ex'        => __( 'Kayak rental', 'wp-easycart' ),
					'icon'      => 'cal',
				),
				array(
					'id'        => 'stay',
					'name'      => __( 'Room, cabin or campsite', 'wp-easycart' ),
					'g'         => 'service',
					'words'     => __( 'room cabin campsite stay night nights hotel cottage glamping boarding kennel accommodation lodging', 'wp-easycart' ),
					'book'      => 'stay',
					'book_only' => 1,
					'exempt'    => 1,
					'ex'        => __( 'Lakeside cabin', 'wp-easycart' ),
					'icon'      => 'cal',
				),
				array(
					'id'        => 'tour',
					'name'      => __( 'Tour or experience', 'wp-easycart' ),
					'g'         => 'service',
					'words'     => __( 'tour tours experience excursion tasting walk trip safari cruise outing', 'wp-easycart' ),
					'book'      => 'sessions',
					'book_only' => 1,
					'exempt'    => 1,
					'ex'        => __( 'Sunset boat tour', 'wp-easycart' ),
					'icon'      => 'ticket',
				),
				array(
					'id'      => 'service',
					'name'    => __( 'Service', 'wp-easycart' ),
					'g'       => 'service',
					'words'   => __( 'service services package design work cleaning repair installation setup done-for-you', 'wp-easycart' ) . ' ' . __( 'tutoring tutor', 'wp-easycart' ),
					'presets' => array( 'package' ),
					'ex'      => __( 'Logo design package', 'wp-easycart' ),
					'icon'    => 'cal',
				),
				array(
					'id'    => 'pickup',
					'name'  => __( 'Order ahead for pickup', 'wp-easycart' ),
					'g'     => 'local',
					'words' => __( 'pickup pick-up bakery cake order ahead click and collect collect', 'wp-easycart' ) . ' ' . __( 'bread sourdough loaf loaves pastry pastries pie pies', 'wp-easycart' ),
					'base'  => 'preorder',
					'ex'    => __( 'Birthday cake', 'wp-easycart' ),
				),
				array(
					'id'    => 'restaurant',
					'name'  => __( 'Restaurant or café order', 'wp-easycart' ),
					'g'     => 'local',
					'words' => __( 'restaurant cafe café menu takeaway takeout meal', 'wp-easycart' ) . ' ' . __( 'pizza pizzeria burger burgers sandwich tacos sushi lunch', 'wp-easycart' ),
					'base'  => 'restaurant',
					'ex'    => __( 'Breakfast burrito', 'wp-easycart' ),
				),
				array(
					'id'    => 'giftcard',
					'name'  => __( 'Gift card', 'wp-easycart' ),
					'g'     => 'other',
					'words' => __( 'gift card giftcard gift certificate voucher', 'wp-easycart' ),
					'base'  => 'giftcard',
					'ex'    => __( 'Store gift card', 'wp-easycart' ),
					'icon'  => 'gift',
				),
				array(
					'id'    => 'donation',
					'name'  => __( 'Donation or pay what you want', 'wp-easycart' ),
					'g'     => 'other',
					'words' => __( 'donation donate tip pay what you want fundraiser charity support', 'wp-easycart' ) . ' ' . __( 'invoice invoices pay an invoice', 'wp-easycart' ),
					'base'  => 'donation',
					'ex'    => __( 'Support the shop', 'wp-easycart' ),
					'icon'  => 'heart',
				),
				array(
					'id'    => 'quote',
					'name'  => __( 'Quote request', 'wp-easycart' ),
					'g'     => 'other',
					'words' => __( 'quote request inquiry enquiry commission estimate price on request bespoke', 'wp-easycart' ),
					'base'  => 'inquiry',
					'ex'    => __( 'Custom mural', 'wp-easycart' ),
					'icon'  => 'chat',
				),
				array(
					'id'    => 'bundle',
					'name'  => __( 'Bundle of products', 'wp-easycart' ),
					'g'     => 'other',
					'words' => __( 'bundle kit set combo pack gift set', 'wp-easycart' ),
					'ships' => 1,
					'gap'   => __( 'A bundle that takes stock from each product inside it isn’t in WP EasyCart yet. This sells the set as one product with its own stock; an Offers bundle discount sells products together instead.', 'wp-easycart' ),
					'ex'    => __( 'Tee and tote set', 'wp-easycart' ),
				),
				array(
					'id'    => 'seasonal',
					'name'  => __( 'Seasonal ( not for sale yet )', 'wp-easycart' ),
					'g'     => 'other',
					'words' => __( 'seasonal out of season catalog catalogue', 'wp-easycart' ),
					'base'  => 'seasonal',
					'ex'    => __( 'Holiday sweater', 'wp-easycart' ),
				),
			);
			/**
			 * The product builder's kinds ( 6.0.7 ). A kind only shapes the builder's questions: Create saves the type switches its flags
			 * name. Keep ids: they are saved in ec_product.product_kind.
			 *
			 * @since 6.0.7
			 * @param array $kinds See kinds().
			 */
			$kinds = apply_filters( 'wp_easycart_product_builder_kinds', $kinds );
			return is_array( $kinds ) ? array_values( $kinds ) : array();
		}

		/**
		 * The kinds offered as chips under the box.
		 *
		 * @return string[]
		 */
		public static function popular() {
			/* #776 ( Matt ): a physical item and a service first, then the kinds every plan sells, then the Pro ones. */
			return array( 'general', 'service', 'apparel', 'membership', 'course', 'tickets', 'handmade', 'appointment', 'ebook', 'box', 'giftcard', 'donation' );
		}

		/**
		 * When nothing matches: start from what it is closest to, keeping the seller's own words.
		 *
		 * @return array
		 */
		public static function closest() {
			return array(
				array(
					'id'      => 'x-ships',
					'name'    => __( 'It ships to the customer', 'wp-easycart' ),
					'ships'   => 1,
					'presets' => array( 'size', 'color', 'other' ),
				),
				array(
					'id'   => 'x-dl',
					'name' => __( 'Buyers download it', 'wp-easycart' ),
					'dl'   => 1,
				),
				array(
					'id'     => 'x-access',
					'name'   => __( 'It unlocks pages for buyers', 'wp-easycart' ),
					'access' => 1,
					'pay'    => 'once',
				),
				array(
					'id'    => 'x-bills',
					'name'  => __( 'Buyers pay every month or year', 'wp-easycart' ),
					'bills' => 1,
				),
				array(
					'id'      => 'x-attend',
					'name'    => __( 'Buyers book or attend it', 'wp-easycart' ),
					'event'   => 1,
					'book'    => 'sessions',
					'exempt'  => 1,
					'presets' => array( 'session' ),
				),
				array(
					'id'      => 'x-service',
					'name'    => __( 'Something else, nothing ships', 'wp-easycart' ),
					'presets' => array( 'package' ),
				),
			);
		}

		/**
		 * Everyday things that ship, by shelf: "golf club" is matched here and set up as a physical product with the seller's words.
		 *
		 * @return array shelf => words.
		 */
		public static function things() {
			return array(
				__( 'Sports and outdoors', 'wp-easycart' ) => __( 'golf putter driver ball balls bat racket racquet bike bicycle helmet glove gloves skateboard surfboard snowboard ski skis tent backpack fishing rod reel yoga mat dumbbell kettlebell paddle jersey', 'wp-easycart' ),
				__( 'Home and kitchen', 'wp-easycart' )    => __( 'mug cup glass plate bowl knife pan pot candle pillow cushion blanket towel rug lamp chair table shelf frame vase clock planter board tray coaster apron', 'wp-easycart' ),
				__( 'Beauty and personal care', 'wp-easycart' ) => __( 'soap shampoo lotion cream balm lipstick makeup perfume serum oil scrub bath bomb razor brush', 'wp-easycart' ),
				__( 'Jewelry and accessories', 'wp-easycart' ) => __( 'ring rings necklace bracelet earrings watch wallet bag purse belt sunglasses keychain scarf', 'wp-easycart' ),
				__( 'Electronics and gadgets', 'wp-easycart' ) => __( 'phone case charger cable headphones speaker camera drone keyboard mouse battery light led', 'wp-easycart' ),
				__( 'Toys, games and hobbies', 'wp-easycart' ) => __( 'toy toys game puzzle doll figure model kit lego cards dice plush yarn fabric beads paint brushes', 'wp-easycart' ),
				__( 'Pets', 'wp-easycart' )                => __( 'dog cat collar leash pet treats toy bed aquarium', 'wp-easycart' ),
				__( 'Garden and tools', 'wp-easycart' )    => __( 'seed seeds plant plants tool tools drill saw hammer hose', 'wp-easycart' ),
				__( 'Auto and parts', 'wp-easycart' )      => __( 'car truck part parts tire tyre wheel filter bumper sticker decal', 'wp-easycart' ),
			);
		}

		/**
		 * Options ready for a kind, one click away. Colours carry their shade.
		 *
		 * @return array key => name, label ( the button ), style ( dropdown | swatches ), vals.
		 */
		public static function presets() {
			return array(
				'size'     => array(
					'name'  => __( 'Size', 'wp-easycart' ),
					'label' => __( '+ Size', 'wp-easycart' ),
					'style' => 'dropdown',
					'vals'  => array( 'S', 'M', 'L', 'XL' ),
				),
				'color'    => array(
					'name'  => __( 'Color', 'wp-easycart' ),
					'label' => __( '+ Color', 'wp-easycart' ),
					'style' => 'swatches',
					'vals'  => array( array( __( 'Black', 'wp-easycart' ), '#1f1f1f' ), array( __( 'White', 'wp-easycart' ), '#ffffff' ), array( __( 'Navy', 'wp-easycart' ), '#1e3a5f' ), array( __( 'Heather grey', 'wp-easycart' ), '#a3a7ab' ) ),
				),
				/* 6.0.7: a Physical item's, without the clothing sizes and colours. */
				'gsize'    => array(
					'name'  => __( 'Size', 'wp-easycart' ),
					'label' => __( '+ Size', 'wp-easycart' ),
					'style' => 'dropdown',
					'vals'  => array( __( 'Small', 'wp-easycart' ), __( 'Medium', 'wp-easycart' ), __( 'Large', 'wp-easycart' ) ),
				),
				'gcolor'   => array(
					'name'  => __( 'Color', 'wp-easycart' ),
					'label' => __( '+ Color', 'wp-easycart' ),
					'style' => 'swatches',
					'vals'  => array( array( __( 'Black', 'wp-easycart' ), '#1f1f1f' ), array( __( 'White', 'wp-easycart' ), '#ffffff' ), array( __( 'Red', 'wp-easycart' ), '#b91c1c' ), array( __( 'Blue', 'wp-easycart' ), '#1d4ed8' ) ),
				),
				'material' => array(
					'name'  => __( 'Material', 'wp-easycart' ),
					'label' => __( '+ Material', 'wp-easycart' ),
					'style' => 'dropdown',
					'vals'  => array( __( 'Cotton', 'wp-easycart' ), __( 'Organic cotton', 'wp-easycart' ) ),
				),
				'other'    => array(
					'name'  => __( 'Style', 'wp-easycart' ),
					'label' => __( '+ Something else', 'wp-easycart' ),
					'style' => 'dropdown',
					'vals'  => array( __( 'Regular', 'wp-easycart' ), __( 'Relaxed', 'wp-easycart' ) ),
				),
				'wood'     => array(
					'name'  => __( 'Wood', 'wp-easycart' ),
					'label' => __( '+ Wood', 'wp-easycart' ),
					'style' => 'dropdown',
					'vals'  => array( __( 'Oak', 'wp-easycart' ), __( 'Walnut', 'wp-easycart' ), __( 'Maple', 'wp-easycart' ) ),
				),
				'psize'    => array(
					'name'  => __( 'Size', 'wp-easycart' ),
					'label' => __( '+ Size', 'wp-easycart' ),
					'style' => 'dropdown',
					'vals'  => array( 'A4', 'A3', 'A2' ),
				),
				'frame'    => array(
					'name'  => __( 'Frame', 'wp-easycart' ),
					'label' => __( '+ Frame', 'wp-easycart' ),
					'style' => 'dropdown',
					'vals'  => array( __( 'No frame', 'wp-easycart' ), __( 'Black frame', 'wp-easycart' ), __( 'Oak frame', 'wp-easycart' ) ),
				),
				'format'   => array(
					'name'  => __( 'Format', 'wp-easycart' ),
					'label' => __( '+ Format', 'wp-easycart' ),
					'style' => 'dropdown',
					'vals'  => array( __( 'Paperback', 'wp-easycart' ), __( 'Hardcover', 'wp-easycart' ) ),
				),
				'bag'      => array(
					'name'  => __( 'Bag size', 'wp-easycart' ),
					'label' => __( '+ Bag size', 'wp-easycart' ),
					'style' => 'dropdown',
					'vals'  => array( '12 oz', '2 lb' ),
				),
				'grind'    => array(
					'name'  => __( 'Grind', 'wp-easycart' ),
					'label' => __( '+ Grind', 'wp-easycart' ),
					'style' => 'dropdown',
					'vals'  => array( __( 'Whole bean', 'wp-easycart' ), __( 'Ground for filter', 'wp-easycart' ), __( 'Ground for espresso', 'wp-easycart' ) ),
				),
				'ticket'   => array(
					'name'  => __( 'Ticket type', 'wp-easycart' ),
					'label' => __( '+ Ticket types', 'wp-easycart' ),
					'style' => 'dropdown',
					'vals'  => array( __( 'General admission', 'wp-easycart' ), __( 'VIP', 'wp-easycart' ) ),
				),
				'session'  => array(
					'name'  => __( 'Session', 'wp-easycart' ),
					'label' => __( '+ Sessions', 'wp-easycart' ),
					'style' => 'dropdown',
					'vals'  => array(),
				),
				'length'   => array(
					'name'  => __( 'Length', 'wp-easycart' ),
					'label' => __( '+ Lengths', 'wp-easycart' ),
					'style' => 'dropdown',
					'vals'  => array( __( '30 minutes', 'wp-easycart' ), __( '60 minutes', 'wp-easycart' ) ),
				),
				'package'  => array(
					'name'  => __( 'Package', 'wp-easycart' ),
					'label' => __( '+ Packages', 'wp-easycart' ),
					'style' => 'dropdown',
					'vals'  => array( __( 'Basic', 'wp-easycart' ), __( 'Standard', 'wp-easycart' ), __( 'Premium', 'wp-easycart' ) ),
				),
			);
		}

		/**
		 * A kind by id ( kinds() or closest() ).
		 *
		 * @param string $id Kind id.
		 * @return array|null
		 */
		public static function kind( $id ) {
			foreach ( array_merge( self::kinds(), self::closest() ) as $kind ) {
				if ( isset( $kind['id'] ) && (string) $kind['id'] === (string) $id ) {
					return $kind;
				}
			}
			return null;
		}

		/**
		 * The name a product's kind is shown with: the seller's own words, else the kind's name.
		 *
		 * @param object|array $product Row with product_kind / product_kind_label.
		 * @return string '' when it has none.
		 */
		public static function kind_label( $product ) {
			$product = (object) $product;
			$label   = isset( $product->product_kind_label ) ? trim( (string) $product->product_kind_label ) : '';
			if ( '' !== $label ) {
				return $label;
			}
			$id = isset( $product->product_kind ) ? (string) $product->product_kind : '';
			if ( '' === $id ) {
				return '';
			}
			$kind = self::kind( $id );
			return ( $kind && 0 !== strpos( $id, 'x-' ) ) ? (string) $kind['name'] : '';
		}

		/* ---- The store the builder reads ( D6 ) ---- */

		/**
		 * What the Pro plan's state is here, for the page's locks.
		 *
		 * @return array state ( enabled | update | upsell … ), words ( the lock button ), plan ( Pro, in the store's words ).
		 */
		public static function plan() {
			$gate  = class_exists( 'wp_easycart_admin_pro_gate' ) ? wp_easycart_admin_pro_gate::evaluate() : array( 'state' => 'upsell' );
			$trial = class_exists( 'wp_easycart_admin_edition' ) && method_exists( 'wp_easycart_admin_edition', 'offers_trial' ) && wp_easycart_admin_edition::offers_trial();
			return array(
				'state' => (string) $gate['state'],
				'pro'   => 'enabled' === $gate['state'],
				'words' => 'update' === $gate['state'] ? __( 'Update WP EasyCart PRO', 'wp-easycart' ) : ( $trial ? __( 'Try Pro free', 'wp-easycart' ) : __( 'See plans', 'wp-easycart' ) ),
				'plan'  => class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::badge( 'pro' ) : 'Pro',
				'url'   => admin_url( 'plugins.php' ),
				'limit' => 'enabled' === $gate['state'] ? 5 : max( 1, (int) apply_filters( 'wp_easycart_admin_free_option_set_limit', 2 ) ),
			);
		}

		/**
		 * Bookings ( 6.0.8 ): on while WP EasyCart PRO serves them ( licensed, 6.0.8 or newer, the tables made ). A kind with book makes a
		 * booking product then ( its model and the few facts the page asks ); WP EasyCart PRO writes the settings on
		 * wp_easycart_product_builder_booking. A kind with book_only needs them.
		 *
		 * @since 6.0.8
		 * The bookings switch ( 6.0.8 ): while the store takes no bookings ( wp_easycart_bookings::enabled() ), switched is false and
		 * on is false whatever the plan: the booking kinds stay findable by search and offer Turn on bookings.
		 *
		 * @param bool $fresh Work it out again ( after the switch moved ).
		 * @return array on, switched, state ( enabled | off | update | upsell | … ), url.
		 */
		public static function bookings( $fresh = false ) {
			static $out = null;
			if ( null !== $out && ! $fresh ) {
				return $out;
			}
			$ready    = class_exists( 'wp_easycart_bookings' ) && wp_easycart_bookings::ready();
			$switched = $ready && wp_easycart_bookings::enabled();
			$on       = $switched && (bool) apply_filters( 'wp_easycart_admin_bookings_enabled', false );
			$gate  = class_exists( 'wp_easycart_admin_pro_gate' ) ? wp_easycart_admin_pro_gate::evaluate(
				array(
					'enabled_filter' => 'wp_easycart_admin_bookings_enabled',
					'min_version'    => '6.0.8',
				)
			) : array(
				'state' => 'upsell',
				'url'   => '',
			);
			$out = array(
				'on'       => $on,
				'switched' => $switched,
				'state'    => $on ? 'enabled' : ( $ready ? ( $switched ? (string) $gate['state'] : 'off' ) : 'db' ),
				'url'      => isset( $gate['url'] ) && '' !== (string) $gate['url'] ? (string) $gate['url'] : admin_url( 'plugins.php' ),
			);
			return $out;
		}

		/**
		 * The page's bookings facts as text ( wp_localize_script() hands every value over as text ).
		 *
		 * @since 6.0.8
		 * @return array
		 */
		public static function bookings_data( $fresh = false ) {
			$facts = self::bookings( $fresh );
			return array(
				'on'       => $facts['on'] ? '1' : '0',
				'switched' => $facts['switched'] ? '1' : '0',
				'state'    => $facts['state'],
				'url'      => $facts['url'],
				/* The bookings switch: who may turn them on here, and its nonce ( wp_easycart_admin_features ). */
				'can'      => class_exists( 'wp_easycart_admin_features' ) && wp_easycart_admin_features::can() ? '1' : '0',
				'nonce'    => wp_create_nonce( 'wp-easycart-ecv2-features' ),
			);
		}

		/**
		 * A booking as the page sent it ( 6.0.8 ): the model and the first facts. Null for a kind that takes no bookings.
		 *
		 * @since 6.0.8
		 * @param mixed $raw  As posted.
		 * @param array $kind The kind.
		 * @return array|null model, length, places, unit, nights, date, time.
		 */
		public static function clean_booking( $raw, $kind ) {
			if ( empty( $kind['book'] ) || ! is_array( $raw ) ) {
				return null;
			}
			$models = class_exists( 'wp_easycart_bookings' ) ? wp_easycart_bookings::MODELS : array( 'appointment', 'rental', 'stay', 'sessions' );
			$model  = isset( $raw['model'] ) && in_array( (string) $raw['model'], $models, true ) ? (string) $raw['model'] : (string) $kind['book'];
			$int    = function ( $key, $min, $max, $fallback ) use ( $raw ) {
				return isset( $raw[ $key ] ) && is_numeric( $raw[ $key ] ) ? max( $min, min( $max, (int) $raw[ $key ] ) ) : $fallback;
			};
			$date   = isset( $raw['date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $raw['date'] ) ? (string) $raw['date'] : '';
			$time   = isset( $raw['time'] ) && preg_match( '/^\d{1,2}:\d{2}$/', (string) $raw['time'] ) ? (string) $raw['time'] : '';
			return array(
				'model'  => $model,
				'length' => $int( 'length', 5, 1440, 60 ),
				'places' => $int( 'places', 1, 100000, 'sessions' === $model ? 10 : 1 ),
				'unit'   => isset( $raw['unit'] ) && in_array( (string) $raw['unit'], array( 'hour', 'day', 'week' ), true ) ? (string) $raw['unit'] : 'hour',
				'nights' => $int( 'nights', 1, 60, 1 ),
				'date'   => $date,
				'time'   => '' !== $date ? $time : '',
			);
		}

		/**
		 * The store's shipping, as the shipping setup page reads it.
		 *
		 * @return array on, way ( none | own | carriers | shippo | shipstation | royalmail | fraktjakt ), needs_weight, sentence, url,
		 *               default_weight.
		 */
		public static function shipping() {
			$out  = array(
				'on'             => (bool) get_option( 'ec_option_use_shipping' ),
				'way'            => '',
				'needs_weight'   => false,
				'sentence'       => '',
				'url'            => admin_url( 'admin.php?page=wp-easycart-settings&subpage=shipping-settings' ),
				'default_weight' => class_exists( 'wp_easycart_packages' ) && method_exists( 'wp_easycart_packages', 'default_weight' ) ? (float) wp_easycart_packages::default_weight() : 0.0,
			);
			$area = class_exists( 'wp_easycart_admin_setup' ) ? wp_easycart_admin_setup::area( 'shipping' ) : null;
			if ( $area && method_exists( $area, 'current_ways' ) ) {
				$ways                = $area->current_ways();
				$summary             = $area->summary();
				$out['way']          = (string) reset( $ways );
				$out['needs_weight'] = (bool) $area->needs_weights();
				$out['sentence']     = isset( $summary['sentence'] ) ? wp_strip_all_tags( (string) $summary['sentence'] ) : '';
				$out['url']          = $area->url();
			}
			return $out;
		}

		/**
		 * The store's tax, as the tax setup page reads it.
		 *
		 * @return array system ( us | canada | vat | '' ), way, service, service_name, country, classes ( key => label with rate ),
		 *               url, name ( VAT or GST ).
		 */
		public static function tax() {
			$out  = array(
				'system'       => '',
				'way'          => '',
				'service'      => '',
				'service_name' => '',
				'country'      => class_exists( 'wp_easycart_carriers' ) ? (string) wp_easycart_carriers::store_country() : '',
				'classes'      => array(),
				'url'          => admin_url( 'admin.php?page=wp-easycart-settings&subpage=tax' ),
				'search'       => false,
				'name'         => class_exists( 'wp_easycart_vat' ) && method_exists( 'wp_easycart_vat', 'name' ) ? (string) wp_easycart_vat::name() : __( 'VAT', 'wp-easycart' ),
			);
			$area = class_exists( 'wp_easycart_admin_setup' ) ? wp_easycart_admin_setup::area( 'tax' ) : null;
			if ( $area && method_exists( $area, 'current_way' ) ) {
				$out['system']       = (string) $area->system();
				$out['way']          = (string) $area->current_way();
				$out['service']      = (string) $area->service_id();
				$out['service_name'] = (string) $area->service_name();
				$out['url']          = $area->url();
			}
			$out['search'] = 'avatax' === $out['service'] && class_exists( 'wp_easycart_avatax_codes' );
			if ( class_exists( 'wp_easycart_tax_classes' ) && wp_easycart_tax_classes::ready() ) {
				foreach ( wp_easycart_tax_classes::classes() as $key => $label ) {
					$rate                   = wp_easycart_tax_classes::rate( $key, $out['country'] );
					$out['classes'][ $key ] = array(
						'label' => (string) $label,
						'rate'  => null === $rate ? null : (float) $rate,
						'text'  => null === $rate ? sprintf( /* translators: %s: a tax class name such as Reduced. */ __( '%s ( not set )', 'wp-easycart' ), $label ) : sprintf( /* translators: 1: a tax class name, 2: its rate such as 7%. */ __( '%1$s %2$s', 'wp-easycart' ), $label, wp_easycart_tax_classes::rate_text( $rate ) ),
					);
				}
			}
			return $out;
		}

		/**
		 * Square's product sync, which brings items in from Square ( D7 ).
		 *
		 * @return array products ( items come from Square ), stock ( stock follows Square ).
		 */
		public static function square() {
			$on = 'square' === get_option( 'ec_option_payment_process_method' );
			return array(
				'products' => $on && (bool) get_option( 'ec_option_square_auto_product_sync' ),
				'stock'    => $on && (bool) get_option( 'ec_option_square_auto_sync' ),
			);
		}

		/**
		 * The store's categories, for the Where it shows step.
		 *
		 * @return array list of array( id, name ).
		 */
		public static function categories() {
			global $wpdb;
			$out = array();
			foreach ( (array) $wpdb->get_results( 'SELECT category_id, category_name FROM ec_category ORDER BY category_name ASC LIMIT 200' ) as $row ) {
				$out[] = array(
					'id'   => (int) $row->category_id,
					'name' => wp_strip_all_tags( wp_unslash( (string) $row->category_name ) ),
				);
			}
			return $out;
		}

		/**
		 * The store's saved option sets ( 6.0.7, Matt: reuse one here, attach modifiers ): variation sets to use as versions, and
		 * modifiers ( add-ons that change the price ) to attach. A product's own sets are left out.
		 *
		 * @param array|null $ids Only these option sets ( null = all, the first 300 by name ).
		 * @return array versions => list of array( id, name, style, vals ( n, c ), count ), modifiers => list of array( id, name, kind,
		 *               sample, count ).
		 */
		public static function saved_sets( $ids = null ) {
			global $wpdb;
			$out = array(
				'versions'  => array(),
				'modifiers' => array(),
			);
			if ( ! class_exists( 'wp_easycart_product_writer' ) || ! wp_easycart_product_writer::ready() ) {
				return $out;
			}
			if ( null === $ids ) {
				$rows = (array) $wpdb->get_results( 'SELECT option_id, option_name, option_label, option_type, option_required FROM ec_option WHERE owner_product_id = 0 ORDER BY option_name ASC LIMIT 300' );
			} else {
				$ids = array_filter( array_map( 'intval', (array) $ids ) );
				if ( ! $ids ) {
					return $out;
				}
				$rows = (array) $wpdb->get_results( 'SELECT option_id, option_name, option_label, option_type, option_required FROM ec_option WHERE owner_product_id = 0 AND option_id IN ( ' . implode( ',', $ids ) . ' )' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a list of integers.
			}
			if ( ! $rows ) {
				return $out;
			}
			if ( null !== $ids ) {
				/* In the order given ( most used, best match ). */
				$at = array_flip( array_values( $ids ) );
				usort(
					$rows,
					function ( $a, $b ) use ( $at ) {
						return ( isset( $at[ (int) $a->option_id ] ) ? $at[ (int) $a->option_id ] : 0 ) - ( isset( $at[ (int) $b->option_id ] ) ? $at[ (int) $b->option_id ] : 0 );
					}
				);
			}
			$items = array();
			$set   = array_map( 'intval', wp_list_pluck( $rows, 'option_id' ) );
			foreach ( (array) $wpdb->get_results( 'SELECT option_id, optionitem_id, optionitem_name, optionitem_icon, optionitem_price, optionitem_price_onetime FROM ec_optionitem WHERE option_id IN ( ' . implode( ',', $set ) . ' ) ORDER BY option_id ASC, optionitem_order ASC, optionitem_id ASC' ) as $item ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a list of integers.
				$items[ (int) $item->option_id ][] = $item;
			}
			$text  = function ( $value ) {
				$value = wp_unslash( (string) $value );
				if ( function_exists( 'wp_easycart_language' ) ) {
					$value = (string) wp_easycart_language()->convert_text( $value );
				}
				return trim( wp_strip_all_tags( $value ) );
			};
			$kinds = array(
				'combo'       => __( 'Dropdown', 'wp-easycart' ),
				'swatch'      => __( 'Swatches', 'wp-easycart' ),
				'radio'       => __( 'Choices', 'wp-easycart' ),
				'checkbox'    => __( 'Tick boxes', 'wp-easycart' ),
				'text'        => __( 'Text box', 'wp-easycart' ),
				'textarea'    => __( 'Text area', 'wp-easycart' ),
				'number'      => __( 'Number', 'wp-easycart' ),
				'date'        => __( 'Date', 'wp-easycart' ),
				'file'        => __( 'File upload', 'wp-easycart' ),
				'grid'        => __( 'Quantity grid', 'wp-easycart' ),
				'dimensions1' => __( 'Size', 'wp-easycart' ),
				'dimensions2' => __( 'Size', 'wp-easycart' ),
			);
			foreach ( $rows as $row ) {
				$id   = (int) $row->option_id;
				$list = isset( $items[ $id ] ) ? $items[ $id ] : array();
				$name = $text( $row->option_name );
				if ( '' === $name ) {
					continue;
				}
				if ( in_array( (string) $row->option_type, array( 'basic-combo', 'basic-swatch' ), true ) ) {
					if ( ! $list ) {
						continue;
					}
					$vals = array();
					foreach ( array_slice( $list, 0, 100 ) as $item ) {
						$icon   = (string) $item->optionitem_icon;
						$vals[] = array(
							'id' => (int) $item->optionitem_id,
							'n'  => $text( $item->optionitem_name ),
							'c'  => preg_match( '/^#[0-9a-f]{3,8}$/i', $icon ) ? $icon : '',
						);
					}
					$out['versions'][] = array(
						'id'    => $id,
						'name'  => $name,
						'style' => 'basic-swatch' === (string) $row->option_type ? 'swatches' : 'dropdown',
						'vals'  => $vals,
						'count' => count( $list ),
					);
					continue;
				}
				$typed  = in_array( (string) $row->option_type, array( 'text', 'textarea', 'number', 'date', 'file', 'dimensions1', 'dimensions2' ), true );
				$sample = array();
				foreach ( $typed ? array() : array_slice( $list, 0, 4 ) as $item ) {
					$sample[] = $text( $item->optionitem_name );
				}
				/* What the product page draws ( 6.0.7 review, Matt: the preview should match ): the type, the label and up to 12 choices. */
				$shown = array();
				foreach ( array_slice( $list, 0, 12 ) as $item ) {
					$icon    = (string) $item->optionitem_icon;
					$shown[] = array(
						'n'   => $text( $item->optionitem_name ),
						'p'   => (float) $item->optionitem_price,
						'o'   => (float) $item->optionitem_price_onetime,
						'c'   => preg_match( '/^#[0-9a-f]{3,8}$/i', $icon ) ? $icon : '',
						'img' => preg_match( '#^(https?:)?//#i', $icon ) ? esc_url_raw( $icon ) : '',
					);
				}
				$out['modifiers'][] = array(
					'id'     => $id,
					'name'   => $name,
					'type'   => (string) $row->option_type,
					'label'  => $text( $row->option_label ),
					'req'    => ! empty( $row->option_required ),
					'items'  => $typed ? array() : $shown,
					'kind'   => isset( $kinds[ (string) $row->option_type ] ) ? $kinds[ (string) $row->option_type ] : (string) $row->option_type,
					'sample' => implode( ', ', array_filter( $sample ) ) . ( ! $typed && count( $list ) > 4 ? '…' : '' ),
					'count'  => $typed ? 0 : count( $list ),
				);
			}
			return $out;
		}

		/**
		 * The store's brands ( manufacturers ) for the brand box after a quick start, the most used first ( 6.0.7 review, Matt: the
		 * brand easy to change ). A name not in the list is made when the product is ( create(): brand ).
		 *
		 * @since 6.0.7
		 * @param int $limit At most.
		 * @return array list of array( id, name ).
		 */
		public static function brands( $limit = 200 ) {
			global $wpdb;
			$out = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT m.manufacturer_id, m.name, COUNT( p.product_id ) AS uses FROM ec_manufacturer m LEFT JOIN ec_product p ON p.manufacturer_id = m.manufacturer_id GROUP BY m.manufacturer_id, m.name ORDER BY uses DESC, m.name ASC LIMIT %d', max( 1, (int) $limit ) ) ) as $row ) {
				$name = self::plain( $row->name );
				if ( '' !== $name ) {
					$out[] = array(
						'id'   => (int) $row->manufacturer_id,
						'name' => $name,
					);
				}
			}
			return $out;
		}

		/**
		 * The categories the Where it shows step starts with ( 6.0.7 review, Matt: a store with 1,000 categories ): the 12 used most, the
		 * ones already chosen, and how many the store has; find_categories() searches the rest as the seller types.
		 *
		 * @since 6.0.7
		 * @param int[] $chosen Category ids chosen already ( Add a new product from a category ).
		 * @return array popular => list, chosen => list ( id, name, parent, count ), total => int.
		 */
		public static function category_overview( $chosen = array() ) {
			global $wpdb;
			$chosen = array_filter( array_map( 'intval', (array) $chosen ) );
			$out    = array(
				'popular' => self::category_rows( (array) $wpdb->get_results( 'SELECT c.category_id, c.category_name, c.parent_id, COUNT( ci.categoryitem_id ) AS uses FROM ec_category c LEFT JOIN ec_categoryitem ci ON ci.category_id = c.category_id GROUP BY c.category_id, c.category_name, c.parent_id ORDER BY uses DESC, c.category_name ASC LIMIT 12' ) ),
				'chosen'  => array(),
				'total'   => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_category' ),
			);
			if ( $chosen ) {
				$out['chosen'] = self::category_rows( (array) $wpdb->get_results( 'SELECT c.category_id, c.category_name, c.parent_id, COUNT( ci.categoryitem_id ) AS uses FROM ec_category c LEFT JOIN ec_categoryitem ci ON ci.category_id = c.category_id WHERE c.category_id IN ( ' . implode( ',', $chosen ) . ' ) GROUP BY c.category_id, c.category_name, c.parent_id' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a list of integers.
			}
			return $out;
		}

		/**
		 * The store's categories, the ones used most first, for an assistant choosing where a product goes ( create-product ).
		 *
		 * @since 6.0.7
		 * @param int $limit At most ( 1 to 500 ).
		 * @return array list of array( id, name, parent, count ).
		 */
		public static function top_categories( $limit = 100 ) {
			global $wpdb;
			return self::category_rows( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT c.category_id, c.category_name, c.parent_id, COUNT( ci.categoryitem_id ) AS uses FROM ec_category c LEFT JOIN ec_categoryitem ci ON ci.category_id = c.category_id GROUP BY c.category_id, c.category_name, c.parent_id ORDER BY uses DESC, c.category_name ASC LIMIT %d', max( 1, min( 500, (int) $limit ) ) ) ) );
		}

		/**
		 * Categories whose name holds the words, for the step's search: the exact name first, then names that start with them.
		 *
		 * @since 6.0.7
		 * @param string $q     Words.
		 * @param int    $limit At most.
		 * @return array list of array( id, name, parent, count ).
		 */
		public static function find_categories( $q, $limit = 30 ) {
			global $wpdb;
			$q = trim( (string) $q );
			if ( '' === $q ) {
				return array();
			}
			$like = '%' . $wpdb->esc_like( $q ) . '%';
			$kept = '%' . $wpdb->esc_like( esc_html( $q ) ) . '%';
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT c.category_id, c.category_name, c.parent_id, COUNT( ci.categoryitem_id ) AS uses FROM ec_category c LEFT JOIN ec_categoryitem ci ON ci.category_id = c.category_id WHERE ( c.category_name LIKE %s OR c.category_name LIKE %s ) GROUP BY c.category_id, c.category_name, c.parent_id ORDER BY ( c.category_name = %s ) DESC, ( c.category_name LIKE %s ) DESC, uses DESC, c.category_name ASC LIMIT %d', $like, $kept, $q, $wpdb->esc_like( $q ) . '%', max( 1, min( 50, (int) $limit ) ) ) );
			return self::category_rows( $rows );
		}

		/**
		 * Category rows as the page lists them, each with its parent's name ( two "Shirts" under Men and Women ).
		 *
		 * @param array $rows category_id, category_name, parent_id, uses.
		 * @return array list of array( id, name, parent, count ).
		 */
		private static function category_rows( $rows ) {
			global $wpdb;
			$parents = array_filter( array_unique( array_map( 'intval', wp_list_pluck( $rows, 'parent_id' ) ) ) );
			$names   = array();
			if ( $parents ) {
				foreach ( (array) $wpdb->get_results( 'SELECT category_id, category_name FROM ec_category WHERE category_id IN ( ' . implode( ',', $parents ) . ' )' ) as $parent ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a list of integers.
					$names[ (int) $parent->category_id ] = self::plain( $parent->category_name );
				}
			}
			$out = array();
			foreach ( $rows as $row ) {
				$name = self::plain( $row->category_name );
				if ( '' === $name ) {
					continue;
				}
				$out[] = array(
					'id'     => (int) $row->category_id,
					'name'   => $name,
					'parent' => isset( $names[ (int) $row->parent_id ] ) ? $names[ (int) $row->parent_id ] : '',
					'count'  => (int) $row->uses,
				);
			}
			return $out;
		}

		/**
		 * A stored name as words ( language tags for the admin's language, no markup ).
		 *
		 * @param string $value Stored name.
		 * @return string
		 */
		private static function plain( $value ) {
			$value = wp_unslash( (string) $value );
			if ( function_exists( 'wp_easycart_language' ) ) {
				$value = (string) wp_easycart_language()->convert_text( $value );
			}
			return trim( html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES, 'UTF-8' ) );
		}

		/**
		 * The saved option sets and modifiers the page starts with ( 6.0.7 review: a store with 1,000 ): the 8 of each used on most
		 * products, and how many there are; find_sets() searches the rest as the seller types.
		 *
		 * @since 6.0.7
		 * @return array versions, modifiers ( as saved_sets() ), counts => array( versions, modifiers ).
		 */
		public static function set_overview() {
			global $wpdb;
			$out = array(
				'versions'  => array(),
				'modifiers' => array(),
				'counts'    => array(
					'versions'  => 0,
					'modifiers' => 0,
				),
			);
			if ( ! class_exists( 'wp_easycart_product_writer' ) || ! wp_easycart_product_writer::ready() ) {
				return $out;
			}
			$basic                      = "'basic-combo','basic-swatch'";
			$out['counts']['versions']  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ec_option WHERE owner_product_id = 0 AND option_type IN ( $basic )" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed words.
			$out['counts']['modifiers'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ec_option WHERE owner_product_id = 0 AND option_type NOT IN ( $basic )" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed words.
			$versions                   = $wpdb->get_col( "SELECT o.option_id FROM ec_option o LEFT JOIN ( SELECT option_id_1 AS id FROM ec_product UNION ALL SELECT option_id_2 FROM ec_product UNION ALL SELECT option_id_3 FROM ec_product UNION ALL SELECT option_id_4 FROM ec_product UNION ALL SELECT option_id_5 FROM ec_product ) u ON u.id = o.option_id WHERE o.owner_product_id = 0 AND o.option_type IN ( $basic ) GROUP BY o.option_id, o.option_name ORDER BY COUNT( u.id ) DESC, o.option_name ASC LIMIT 8" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed words.
			$modifiers                  = $wpdb->get_col( "SELECT o.option_id FROM ec_option o LEFT JOIN ec_option_to_product p ON p.option_id = o.option_id WHERE o.owner_product_id = 0 AND o.option_type NOT IN ( $basic ) GROUP BY o.option_id, o.option_name ORDER BY COUNT( p.option_to_product_id ) DESC, o.option_name ASC LIMIT 8" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed words.
			$sets                       = self::saved_sets( array_merge( (array) $versions, (array) $modifiers ) );
			$out['versions']            = $sets['versions'];
			$out['modifiers']           = $sets['modifiers'];
			return $out;
		}

		/**
		 * Saved option sets or modifiers whose name, label or choices hold the words, for the step's search.
		 *
		 * @since 6.0.7
		 * @param string $kind versions | modifiers.
		 * @param string $q    Words.
		 * @return array versions, modifiers ( as saved_sets(), one of them filled ).
		 */
		public static function find_sets( $kind, $q ) {
			global $wpdb;
			$q = trim( (string) $q );
			if ( '' === $q ) {
				return self::saved_sets( array() );
			}
			$like = '%' . $wpdb->esc_like( $q ) . '%';
			$kept = '%' . $wpdb->esc_like( esc_html( $q ) ) . '%';
			$type = 'modifiers' === $kind ? 'NOT IN' : 'IN';
			$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT o.option_id FROM ec_option o WHERE o.owner_product_id = 0 AND o.option_type $type ( 'basic-combo','basic-swatch' ) AND ( o.option_name LIKE %s OR o.option_name LIKE %s OR o.option_label LIKE %s OR o.option_id IN ( SELECT i.option_id FROM ec_optionitem i WHERE i.optionitem_name LIKE %s OR i.optionitem_name LIKE %s ) ) ORDER BY ( o.option_name = %s ) DESC, ( o.option_name LIKE %s ) DESC, o.option_name ASC LIMIT 30", $like, $kept, $like, $like, $kept, $q, $wpdb->esc_like( $q ) . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $type is one of two fixed words.
			return self::saved_sets( (array) $ids );
		}

		/**
		 * The address the product's page will have, with %s for its slug ( 6.0.7 review, Matt: shown under the name ).
		 *
		 * @since 6.0.7
		 * @return string
		 */
		public static function page_address() {
			global $wp_rewrite;
			$struct = $wp_rewrite instanceof WP_Rewrite && $wp_rewrite->using_permalinks() ? $wp_rewrite->get_extra_permastruct( 'ec_store' ) : '';
			if ( $struct && false !== strpos( $struct, '%ec_store%' ) ) {
				return home_url( str_replace( '%ec_store%', '%s', $struct ) );
			}
			return home_url( '?ec_store=%s' );
		}

		/**
		 * The SKU and page address Create would give: the SKU typed ( and whether another product has it ) or one made from the name, and
		 * the slug typed or made from the name, each as WordPress and the product writer would make them unique.
		 *
		 * @since 6.0.7
		 * @param string $name Product name.
		 * @param string $sku  SKU typed ( '' = from the name ).
		 * @param string $slug Slug typed ( '' = from the name ).
		 * @return array sku, sku_taken, slug, url.
		 */
		public static function names( $name, $sku, $slug ) {
			global $wpdb;
			$out = array(
				'sku'       => '',
				'sku_taken' => false,
				'slug'      => '',
				'url'       => '',
			);
			if ( '' !== $sku ) {
				$clean            = substr( preg_replace( '/[^A-Za-z0-9\-_\/.]/', '', str_replace( ' ', '-', $sku ) ), 0, 255 );
				$out['sku']       = $clean;
				$out['sku_taken'] = '' !== $clean && (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE model_number = %s LIMIT 1', $clean ) );
			} elseif ( '' !== $name && class_exists( 'wp_easycart_product_writer' ) ) {
				$out['sku'] = wp_easycart_product_writer::unique_model_number( $name );
			}
			$base = sanitize_title( '' !== $slug ? $slug : $name );
			if ( '' !== $base ) {
				$out['slug'] = wp_unique_post_slug( $base, 0, 'publish', 'ec_store', 0 );
				$out['url']  = sprintf( self::page_address(), $out['slug'] );
			}
			return $out;
		}

		/**
		 * Each variation the seller set up in the builder ( 6.0.7 review, Matt: a SKU, price, weight and stock for each, as the product
		 * editor offers; Pro ), written to the variant rows once the option sets are on the product. A row names its choices in slot
		 * order ( matched in their slot's set, the language's words or as stored, any case ); empty fields keep the product's own.
		 *
		 * @param int    $product_id Product.
		 * @param array  $raw        list of array( v => choice names in slot order, sku, price, weight, q ( count ), on ).
		 * @param string $stock      none | total | variant ( a count is saved only per variation ).
		 * @return int Variations written.
		 */
		public static function variant_rows( $product_id, $raw, $stock ) {
			global $wpdb;
			if ( ! $raw || ! method_exists( 'wp_easycart_product_writer', 'save_variants' ) ) {
				return 0;
			}
			$lower = function ( $text ) {
				$text = trim( (string) $text );
				return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
			};
			$slots = $wpdb->get_row( $wpdb->prepare( 'SELECT option_id_1, option_id_2, option_id_3, option_id_4, option_id_5 FROM ec_product WHERE product_id = %d', (int) $product_id ), ARRAY_A );
			$maps  = array();
			$i     = 0;
			foreach ( (array) $slots as $option_id ) {
				++$i;
				if ( (int) $option_id <= 0 ) {
					continue;
				}
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT optionitem_id, optionitem_name FROM ec_optionitem WHERE option_id = %d', (int) $option_id ) ) as $item ) {
					$shown = $lower( self::plain( $item->optionitem_name ) );
					$saved = $lower( wp_unslash( (string) $item->optionitem_name ) );

					$maps[ $i ][ $shown ] = (int) $item->optionitem_id;
					$maps[ $i ][ $saved ] = (int) $item->optionitem_id;
				}
			}
			$number   = function ( $value ) {
				$value = str_replace( ',', '.', preg_replace( '/[^0-9.,]/', '', (string) $value ) );
				return '' === $value ? '' : max( 0, (float) $value );
			};
			$variants = array();
			foreach ( array_slice( (array) $raw, 0, 200 ) as $entry ) {
				$entry = (array) $entry;
				$names = isset( $entry['v'] ) ? array_values( (array) $entry['v'] ) : array();
				$items = array();
				foreach ( $names as $at => $choice ) {
					$key = $lower( $choice );
					if ( ! isset( $maps[ $at + 1 ][ $key ] ) ) {
						$items = array();
						break;
					}
					$items[ $at + 1 ] = $maps[ $at + 1 ][ $key ];
				}
				if ( ! $items ) {
					continue;
				}
				$variant = array( 'items' => $items );
				$sku     = isset( $entry['sku'] ) ? trim( sanitize_text_field( (string) $entry['sku'] ) ) : '';
				if ( '' !== $sku ) {
					$variant['sku'] = $sku;
				}
				foreach ( array( 'price', 'weight' ) as $field ) {
					$value = isset( $entry[ $field ] ) ? $number( $entry[ $field ] ) : '';
					if ( '' !== $value ) {
						$variant[ $field ] = $value;
					}
				}
				if ( 'variant' === $stock && isset( $entry['q'] ) && '' !== trim( (string) $entry['q'] ) ) {
					$variant['quantity'] = max( 0, (int) preg_replace( '/[^0-9]/', '', (string) $entry['q'] ) );
					$variant['tracking'] = 1;
				}
				if ( array_key_exists( 'on', $entry ) && ! $entry['on'] ) {
					$variant['enabled'] = 0;
				}
				if ( count( $variant ) > 1 ) {
					$variants[] = $variant;
				}
			}
			if ( $variants ) {
				wp_easycart_product_writer::save_variants( $product_id, $variants );
			}
			return count( $variants );
		}

		/**
		 * Whether a variation row asks for more than the free plan gives ( a SKU, price, weight or switch of its own ).
		 *
		 * @param array $raw Rows as variant_rows() reads them.
		 * @return bool
		 */
		public static function variant_rows_used( $raw ) {
			foreach ( array_slice( (array) $raw, 0, 200 ) as $entry ) {
				$entry = (array) $entry;
				foreach ( array( 'sku', 'price', 'weight' ) as $field ) {
					if ( isset( $entry[ $field ] ) && '' !== trim( (string) $entry[ $field ] ) ) {
						return true;
					}
				}
				if ( array_key_exists( 'on', $entry ) && ! $entry['on'] ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Photos for each choice of the first option ( 6.0.7 review, Matt: a way to build variation images; Pro ), as posted.
		 *
		 * @param array $raw list of array( n => choice name, images => attachment ids ).
		 * @return array list of array( n, images ), only choices with a photo.
		 */
		private static function clean_value_images( $raw ) {
			$out = array();
			foreach ( array_slice( (array) $raw, 0, 100 ) as $entry ) {
				$entry  = (array) $entry;
				$name   = isset( $entry['n'] ) ? trim( sanitize_text_field( (string) $entry['n'] ) ) : '';
				$images = array();
				foreach ( array_slice( (array) ( isset( $entry['images'] ) ? $entry['images'] : array() ), 0, 20 ) as $attachment_id ) {
					$attachment_id = (int) $attachment_id;
					if ( $attachment_id > 0 && ! in_array( $attachment_id, $images, true ) && wp_attachment_is_image( $attachment_id ) ) {
						$images[] = $attachment_id;
					}
				}
				if ( '' !== $name && $images ) {
					$out[] = array(
						'n'      => $name,
						'images' => $images,
					);
				}
			}
			return $out;
		}

		/**
		 * Photos for each choice keyed by the choice's id in the product's first option set, as wp_easycart_product_writer::set_images()
		 * takes them ( per-option photos follow slot 1 ).
		 *
		 * @param int   $product_id Product.
		 * @param array $vimg       clean_value_images().
		 * @return array optionitem_id => attachment ids.
		 */
		private static function value_images( $product_id, $vimg ) {
			global $wpdb;
			$option_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT option_id_1 FROM ec_product WHERE product_id = %d', (int) $product_id ) );
			if ( $option_id <= 0 ) {
				return array();
			}
			$lower = function ( $text ) {
				$text = trim( (string) $text );
				return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
			};

			$ids = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT optionitem_id, optionitem_name FROM ec_optionitem WHERE option_id = %d', $option_id ) ) as $item ) {
				$shown = $lower( self::plain( $item->optionitem_name ) );
				$saved = $lower( wp_unslash( (string) $item->optionitem_name ) );

				$ids[ $shown ] = (int) $item->optionitem_id;
				$ids[ $saved ] = (int) $item->optionitem_id;
			}
			$out = array();
			foreach ( $vimg as $entry ) {
				$key = $lower( $entry['n'] );
				if ( isset( $ids[ $key ] ) ) {
					$out[ $ids[ $key ] ] = $entry['images'];
				}
			}
			return $out;
		}

		/**
		 * How many photos a product can have here: the free plan's image slots ( 2 ), none on Pro ( a gallery of any size ).
		 *
		 * @since 6.0.7
		 * @return int 0 = no limit.
		 */
		public static function image_limit() {
			$plan = self::plan();
			return $plan['pro'] ? 0 : max( 1, min( 5, (int) apply_filters( 'wp_easycart_admin_free_image_slot_limit', 2 ) ) );
		}

		/**
		 * Whether a new product shows customer reviews ( 6.0.7 review, Matt: as the store does ): on while review requests go out,
		 * else as most of the store's products ( off for a store with none ).
		 *
		 * @since 6.0.7
		 * @return array on, why ( requests | most | few | none ), with, total.
		 */
		public static function reviews_default() {
			global $wpdb;
			$out = array(
				'on'    => false,
				'why'   => 'none',
				'with'  => 0,
				'total' => 0,
			);
			if ( class_exists( 'ec_reviews' ) && method_exists( 'ec_reviews', 'settings' ) ) {
				$settings = ec_reviews::settings();
				if ( ! empty( $settings['request_enabled'] ) ) {
					$out['on']  = true;
					$out['why'] = 'requests';
				}
			}
			$counts       = $wpdb->get_row( 'SELECT COUNT(*) AS total, SUM( use_customer_reviews = 1 ) AS with_reviews FROM ec_product WHERE activate_in_store = 1' );
			$out['total'] = $counts ? (int) $counts->total : 0;
			$out['with']  = $counts ? (int) $counts->with_reviews : 0;
			if ( 'requests' !== $out['why'] && $out['total'] > 0 ) {
				$out['on']  = $out['with'] * 2 >= $out['total'];
				$out['why'] = $out['on'] ? 'most' : 'few';
			}
			return apply_filters( 'wp_easycart_product_builder_reviews_default', $out );
		}

		/**
		 * The site's AI ( WordPress 7.0's AI Client, with a provider set up under Settings › Connectors ) for Write with AI.
		 *
		 * @since 6.0.7
		 * @return array client ( WordPress has the AI Client and allows AI ), ready ( a provider can write text ), url ( Connectors,
		 *               for people who can set one up ).
		 */
		public static function ai_state() {
			/* The site's AI is one answer for the builder and the product editor ( wp_easycart_admin_ai ); the builder's filter still answers last. */
			$out          = wp_easycart_admin_ai::state();
			$out['ready'] = (bool) apply_filters( 'wp_easycart_product_builder_ai_ready', $out['ready'] );
			return $out;
		}

		/**
		 * A description written by the site's AI from what the builder knows ( 6.0.7 review, Matt: Write with AI ). Nothing is sent
		 * but the facts below; filter wp_easycart_product_builder_ai_text answers first ( tests, other services ).
		 *
		 * @since 6.0.7
		 * @param array $facts name, kind, label, ships, dl, access, bills, options ( list of name, vals ), modifiers ( names ), notes.
		 * @return string|WP_Error Plain text.
		 */
		public static function describe( $facts ) {
			$facts = (array) $facts;
			$clip  = function ( $text, $length ) {
				$text = trim( wp_strip_all_tags( (string) $text ) );
				return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $length ) : substr( $text, 0, $length );
			};
			$name  = $clip( isset( $facts['name'] ) ? $facts['name'] : '', 200 );
			if ( '' === $name ) {
				return new WP_Error( 'wp_easycart_builder_ai', __( 'Give the product a name first.', 'wp-easycart' ) );
			}
			$lines = array( 'Product: ' . $name );
			$kind  = $clip( isset( $facts['kind'] ) ? $facts['kind'] : '', 100 );
			$label = $clip( isset( $facts['label'] ) ? $facts['label'] : '', 100 );
			if ( '' !== $kind ) {
				$lines[] = 'What it is: ' . $kind . ( '' !== $label && $label !== $kind ? ' ( the seller calls it: ' . $label . ' )' : '' );
			}
			$how = array();
			if ( ! empty( $facts['ships'] ) ) {
				$how[] = 'shipped to the buyer';
			}
			if ( ! empty( $facts['dl'] ) ) {
				$how[] = 'downloaded right after paying';
			}
			if ( ! empty( $facts['access'] ) ) {
				$how[] = 'opens members-only pages';
			}
			if ( ! empty( $facts['bills'] ) ) {
				$how[] = 'billed every month or year until cancelled';
			}
			if ( $how ) {
				$lines[] = 'How it is sold: ' . implode( '; ', $how );
			}
			foreach ( array_slice( (array) ( isset( $facts['options'] ) ? $facts['options'] : array() ), 0, 5 ) as $option ) {
				$option = (array) $option;
				$vals   = array();
				foreach ( array_slice( (array) ( isset( $option['vals'] ) ? $option['vals'] : array() ), 0, 30 ) as $val ) {
					$vals[] = $clip( $val, 60 );
				}
				if ( $vals ) {
					$lines[] = 'Comes in ' . $clip( isset( $option['name'] ) ? $option['name'] : '', 60 ) . ': ' . implode( ', ', array_filter( $vals ) );
				}
			}
			$mods = array();
			foreach ( array_slice( (array) ( isset( $facts['modifiers'] ) ? $facts['modifiers'] : array() ), 0, 8 ) as $mod ) {
				$mods[] = $clip( $mod, 80 );
			}
			$mods = array_filter( $mods );
			if ( $mods ) {
				$lines[] = 'Shoppers can add: ' . implode( ', ', $mods );
			}
			$store = $clip( get_bloginfo( 'name' ), 100 );
			if ( '' !== $store ) {
				$lines[] = 'Shop: ' . $store;
			}
			$notes = $clip( isset( $facts['notes'] ) ? $facts['notes'] : '', 2000 );
			if ( '' !== $notes ) {
				$lines[] = "The seller's own words, to improve and keep the facts of: " . $notes;
			}
			$prompt = 'Write the description for this product.' . "\n" . implode( "\n", $lines );
			$text   = apply_filters( 'wp_easycart_product_builder_ai_text', null, $prompt, $facts );
			if ( null === $text ) {
				$state = self::ai_state();
				if ( ! $state['ready'] ) {
					return new WP_Error( 'wp_easycart_builder_ai', __( 'No AI service is set up on this site yet.', 'wp-easycart' ) );
				}
				$text = wp_easycart_admin_ai::generate( $prompt, 'description', $facts );
			}
			if ( is_wp_error( $text ) ) {
				/* translators: %s: the AI service's own message. */
				return new WP_Error( 'wp_easycart_builder_ai', sprintf( __( 'The AI service did not write a description: %s', 'wp-easycart' ), $text->get_error_message() ) );
			}
			$text = wp_easycart_admin_ai::clean( $text, 'description' );
			if ( '' === $text ) {
				return new WP_Error( 'wp_easycart_builder_ai', __( 'The AI service answered with nothing. Try again.', 'wp-easycart' ) );
			}
			return $text;
		}

		/**
		 * The description as the product page shows it: paragraphs from blank lines, a list from lines that start with "- ".
		 *
		 * @since 6.0.7
		 * @param string $text Plain text.
		 * @return string HTML.
		 */
		public static function description_html( $text ) {
			return wp_easycart_admin_ai::html( $text, 'description' );
		}

		/**
		 * Tax codes for the Tax step's search ( 6.0.7 review, Matt: Avalara's box was not searchable ): Avalara's whole list through
		 * WP EasyCart for Avalara AvaTax ( its suggestions for the product's name first when nothing is typed ), else filter
		 * wp_easycart_product_builder_tax_codes.
		 *
		 * @since 6.0.7
		 * @param string $q    Words or a code.
		 * @param string $name The product's name and kind, for suggestions.
		 * @return array list of array( id, name ( the code ), desc, sug ).
		 */
		public static function tax_codes( $q, $name ) {
			$tax  = self::tax();
			$out  = array();
			$seen = array();
			$add  = function ( $rows, $sug ) use ( &$out, &$seen ) {
				foreach ( (array) $rows as $row ) {
					$code = isset( $row['code'] ) ? strtoupper( trim( (string) $row['code'] ) ) : '';
					if ( '' === $code || isset( $seen[ $code ] ) ) {
						continue;
					}
					$seen[ $code ] = true;
					$out[]         = array(
						'id'   => $code,
						'name' => $code,
						'desc' => isset( $row['description'] ) ? wp_strip_all_tags( (string) $row['description'] ) : '',
						'sug'  => $sug,
					);
				}
			};
			if ( 'avatax' === $tax['service'] && class_exists( 'wp_easycart_avatax_codes' ) ) {
				if ( '' !== $q ) {
					$add( wp_easycart_avatax_codes::search( $q, 20 ), false );
				} else {
					if ( '' !== $name && method_exists( 'wp_easycart_avatax_codes', 'suggest' ) ) {
						$add( wp_easycart_avatax_codes::suggest( $name, 3 ), true );
					}
					$add( wp_easycart_avatax_codes::search( '', 12 ), false );
				}
			}
			return (array) apply_filters( 'wp_easycart_product_builder_tax_codes', $out, $tax['service'], $q, $name );
		}

		/**
		 * Everything the page's script needs.
		 *
		 * @return array
		 */
		public static function data() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a category to preselect and the product just made, read only.
			$category = isset( $_GET['category'] ) ? (int) $_GET['category'] : 0;
			$created  = isset( $_GET['wpec_created'] ) ? (int) $_GET['wpec_created'] : 0;
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			$title = $created ? (string) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT title FROM ec_product WHERE product_id = %d', $created ) ) : '';
			$quick = self::quick();
			return array(
				'ajax'          => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( self::NONCE ),
				'kinds'         => self::kinds(),
				'groups'        => self::groups(),
				'popular'       => self::popular(),
				'closest'       => self::closest(),
				'things'        => self::things(),
				'presets'       => self::presets(),
				'saved'         => self::set_overview(),
				'money'         => function_exists( 'wp_easycart_admin_money_format' ) ? wp_easycart_admin_money_format() : array(),
				'weight_unit'   => function_exists( 'wp_easycart_admin_weight_unit' ) ? wp_easycart_admin_weight_unit() : 'lb',
				'size_unit'     => get_option( 'ec_option_enable_metric_unit_display' ) ? 'cm' : 'in',
				'plan'          => self::plan(),
				'bookings'      => self::bookings_data(), /* 6.0.8 */
				'shipping'      => self::shipping(),
				'tax'           => self::tax(),
				'square'        => self::square(),
				'subscriptions' => class_exists( 'wp_easycart_subscription_gateway' ) ? (bool) wp_easycart_subscription_gateway::ready() : false,
				'payments_url'  => admin_url( 'admin.php?page=wp-easycart-settings&subpage=payment' ),
				'categories'    => self::category_overview( $category ? array( $category ) : array() ),
				'category'      => $category,
				'page_url'      => self::page_address(),
				'image_limit'   => self::image_limit(),
				'reviews'       => self::reviews_default(),
				'quick'         => $quick,
				'brands'        => empty( $quick['on'] ) ? array() : self::brands(),
				'ai'            => self::ai_state(),
				/* translators: %s: the product's name. */
				'created'       => '' !== $title ? sprintf( __( '“%s” created. Add the next one.', 'wp-easycart' ), wp_strip_all_tags( wp_unslash( $title ) ) ) : '',
				'store_name'    => get_bloginfo( 'name' ),
				'list_url'      => admin_url( 'admin.php?page=wp-easycart-products&subpage=products' ),
				'i18n'          => self::text(),
			);
		}

		/**
		 * The page's words.
		 *
		 * @return array
		 */
		public static function text() {
			return array(
				'title'              => __( 'Add a product', 'wp-easycart' ),
				'intro'              => __( 'Say what you’re selling, in your own words, and this page asks only what that needs.', 'wp-easycart' ),
				/* translators: %s: the kind of product, such as eBook. */
				'intro_kind'         => __( 'Only what “%s” needs, with the product page beside it. Nothing is made until you press Create.', 'wp-easycart' ),
				'crumb'              => __( 'Products', 'wp-easycart' ),
				'q'                  => __( 'What are you selling?', 'wp-easycart' ),
				'q_placeholder'      => __( 'An eBook, a monthly coffee box, a yoga class…', 'wp-easycart' ),
				'q_hint'             => __( 'Say it your way. We’ll set it up as exactly that, and you can change it any time.', 'wp-easycart' ),
				'popular'            => __( 'Popular', 'wp-easycart' ),
				/* translators: %d: how many kinds there are. */
				'see_all'            => __( 'See all %d kinds', 'wp-easycart' ),
				'fewer'              => __( 'Fewer kinds', 'wp-easycart' ),
				'not_sure'           => __( 'Not sure? Answer a few questions', 'wp-easycart' ),
				/* translators: %s: what the seller typed. */
				'thing_top'          => __( '“%s”, something that ships', 'wp-easycart' ),
				'or_these'           => __( 'Or one of these:', 'wp-easycart' ),
				/* translators: %s: what the seller typed. */
				'not_meant'          => __( 'Not what you meant? Answer a few questions about “%s”', 'wp-easycart' ),
				/* translators: %s: what the seller typed. */
				'guide_unknown'      => __( 'We don’t know “%s” yet, so tell us about it. We’ll keep your words.', 'wp-easycart' ),
				/* translators: %s: what the seller typed. */
				'guide_tell'         => __( 'Tell us about “%s”. We’ll keep your words.', 'wp-easycart' ),
				'guide_ships'        => array( __( 'Do you send it to the buyer?', 'wp-easycart' ), __( 'Yes, I ship it', 'wp-easycart' ), __( 'No', 'wp-easycart' ) ),
				'guide_dl'           => array( __( 'Do buyers get a file to download?', 'wp-easycart' ), __( 'Yes, a file', 'wp-easycart' ), __( 'No', 'wp-easycart' ) ),
				'guide_access'       => array( __( 'Does buying it open pages on your site for them?', 'wp-easycart' ), __( 'Yes, members-only pages', 'wp-easycart' ), __( 'No', 'wp-easycart' ) ),
				'guide_attend'       => array( __( 'Do they book or attend it, like a class, event or appointment?', 'wp-easycart' ), __( 'Yes, they book it', 'wp-easycart' ), __( 'No', 'wp-easycart' ) ),
				'guide_bills'        => array( __( 'Do they pay again every month or year?', 'wp-easycart' ), __( 'Yes, every month or year', 'wp-easycart' ), __( 'No, they pay once', 'wp-easycart' ) ),
				'guide_change'       => __( 'Change', 'wp-easycart' ),
				/* translators: %s: what the seller typed. */
				'guide_go'           => __( 'Set up “%s”', 'wp-easycart' ),
				'guide_closest'      => __( 'Or start from what it’s closest to:', 'wp-easycart' ),
				/* translators: %s: a list such as "it ships and paid once". */
				'guide_so'           => __( 'So: %s.', 'wp-easycart' ),
				'so_ships'           => __( 'it ships', 'wp-easycart' ),
				'so_dl'              => __( 'buyers download a file', 'wp-easycart' ),
				'so_access'          => __( 'it opens members-only pages', 'wp-easycart' ),
				'so_attend'          => __( 'they book or attend it', 'wp-easycart' ),
				'so_nothing'         => __( 'nothing ships', 'wp-easycart' ),
				'so_bills'           => __( 'billed every month or year', 'wp-easycart' ),
				'so_once'            => __( 'paid once', 'wp-easycart' ),
				'and'                => __( 'and', 'wp-easycart' ),
				'change'             => __( 'Change', 'wp-easycart' ),
				'mix_ships'          => __( 'Ships to the customer', 'wp-easycart' ),
				'mix_dl'             => __( 'Includes a download', 'wp-easycart' ),
				'mix_access'         => __( 'Opens members-only pages', 'wp-easycart' ),
				'mix_bills'          => __( 'Billed every month or year', 'wp-easycart' ),
				'feats_head'         => __( 'What it does. Switch off anything that doesn’t fit.', 'wp-easycart' ),
				'feat_ships_on'      => __( 'Asks for a shipping address; you set its weight and stock.', 'wp-easycart' ),
				'feat_ships_off'     => __( 'Nothing is posted out.', 'wp-easycart' ),
				'feat_dl_on'         => __( 'Buyers download a file right after paying, and later from their account.', 'wp-easycart' ),
				'feat_dl_off'        => __( 'No file to download.', 'wp-easycart' ),
				'feat_access_on'     => __( 'Buyers open members-only pages you choose.', 'wp-easycart' ),
				'feat_access_off'    => __( 'No members-only pages.', 'wp-easycart' ),
				'feat_bills_on'      => __( 'Stripe bills buyers every month or year until they cancel.', 'wp-easycart' ),
				'feat_bills_off'     => __( 'Paid once.', 'wp-easycart' ),
				'set_places'         => __( 'Nothing ships; stock counts the places left.', 'wp-easycart' ),
				/* 6.0.8: bookings. */
				'set_book'           => __( 'Nothing ships; customers book from a calendar that never sells a place twice.', 'wp-easycart' ),
				'book_title'         => __( 'How it’s booked', 'wp-easycart' ),
				'book_hint'          => __( 'Next, in the product’s Booking settings: its hours, who’s coming, prices by day or person, and the rules for changes.', 'wp-easycart' ),
				'book_appointment'   => __( 'Appointment', 'wp-easycart' ),
				'book_rental'        => __( 'Rental by time', 'wp-easycart' ),
				'book_stay'          => __( 'Stay by night', 'wp-easycart' ),
				'book_sessions'      => __( 'Sessions', 'wp-easycart' ),
				'book_length'        => __( 'How long it lasts', 'wp-easycart' ),
				'book_minutes'       => __( 'minutes', 'wp-easycart' ),
				'book_unit'          => __( 'Rented by the', 'wp-easycart' ),
				'book_hour'          => __( 'Hour', 'wp-easycart' ),
				'book_day'           => __( 'Day', 'wp-easycart' ),
				'book_week'          => __( 'Week', 'wp-easycart' ),
				'book_nights'        => __( 'Shortest stay', 'wp-easycart' ),
				'book_nights_unit'   => __( 'nights', 'wp-easycart' ),
				'book_places_appt'   => __( 'Bookings at the same time', 'wp-easycart' ),
				'book_places_rental' => __( 'How many you rent out', 'wp-easycart' ),
				'book_places_stay'   => __( 'Rooms or units', 'wp-easycart' ),
				'book_places_sessions' => __( 'Places in each session', 'wp-easycart' ),
				'book_first'         => __( 'First date ( optional )', 'wp-easycart' ),
				'book_first_time'    => __( 'Starts at', 'wp-easycart' ),
				'book_what'          => __( 'A booking calendar that hides times already taken', 'wp-easycart' ),
				'book_update'        => __( 'Bookings need WP EasyCart PRO 6.0.8 or newer.', 'wp-easycart' ),
				'book_update_btn'    => __( 'Update WP EasyCart PRO', 'wp-easycart' ),
				/* The bookings switch ( 6.0.8 ). */
				'book_off'           => __( 'Want customers to pick a time from your calendar? Turn on bookings and this sells as a booking.', 'wp-easycart' ),
				'book_off_only'      => __( 'This sells as a booking, and bookings are off on your store.', 'wp-easycart' ),
				'book_turn_on'       => __( 'Turn on bookings', 'wp-easycart' ),
				'book_turning_on'    => __( 'Turning on…', 'wp-easycart' ),
				'book_ask'           => __( 'Ask a store manager to turn on bookings in Settings › Bookings.', 'wp-easycart' ),
				'book_need_on'       => __( 'Turn on bookings to make this product.', 'wp-easycart' ),
				'book_turned_on'     => __( 'Bookings are on. Bookings is now in the EasyCart menu.', 'wp-easycart' ),
				'book_failed'        => __( 'Bookings could not be turned on. Try again.', 'wp-easycart' ),
				'set_nothing'        => __( 'Nothing ships.', 'wp-easycart' ),
				'set_month'          => __( 'It is billed every month through Stripe.', 'wp-easycart' ),
				'set_year'           => __( 'It is billed every year through Stripe.', 'wp-easycart' ),
				'set_account'        => __( 'Checkout asks buyers to make an account, so they can come back to it.', 'wp-easycart' ),
				'base_giftcard'      => __( 'We’ll set it up as a gift card: shoppers pick an amount and the code is emailed to them.', 'wp-easycart' ),
				'base_donation'      => __( 'We’ll set it up as a product where shoppers type the amount they pay, from a smallest amount you set.', 'wp-easycart' ),
				'base_inquiry'       => __( 'We’ll set it up as a quote request: shoppers send you their question instead of buying, and you reply with a price.', 'wp-easycart' ),
				'base_seasonal'      => __( 'We’ll set it up as a product shown with your seasonal phrase in place of the buy button.', 'wp-easycart' ),
				'base_preorder'      => __( 'We’ll set it up as an order ahead: shoppers pick a day and collect it at your shop.', 'wp-easycart' ),
				'base_restaurant'    => __( 'We’ll set it up as a menu item: ordered while you are open and collected at your counter.', 'wp-easycart' ),
				'coming_pod'         => __( 'Print on demand is coming. Printful and Printify products will come in from the partner, with their own prices and shipping. Until then, add them as clothing or art prints.', 'wp-easycart' ),
				/* translators: 1: what needs the plan, such as Selling “eBook”, 2: the plan ( Pro/Premium, Pro or Premium ). */
				'lock'               => __( '%1$s is part of %2$s.', 'wp-easycart' ),
				/* translators: %s: what needs a newer WP EasyCart PRO. */
				'lock_update'        => __( '%s needs a newer WP EasyCart PRO.', 'wp-easycart' ),
				/* translators: %s: the kind, such as eBook. */
				'selling'            => __( 'Selling “%s”', 'wp-easycart' ),
				'step_name'          => __( 'Name, price and photo', 'wp-easycart' ),
				'step_name_cover'    => __( 'Name, price and cover', 'wp-easycart' ),
				'step_name_only'     => __( 'Name and photo', 'wp-easycart' ),
				'name'               => __( 'Name', 'wp-easycart' ),
				/* translators: %s: an example product name. */
				'eg'                 => __( 'e.g. %s', 'wp-easycart' ),
				'price'              => __( 'Price', 'wp-easycart' ),
				'compare'            => __( 'Compare at', 'wp-easycart' ),
				/* 6.0.9: the product editor's Price card's words. translators: 1: a percent, e.g. 20, 2: what it saves, e.g. $5.00. */
				'sale_on'            => __( 'On sale · %1$s%% off · saves %2$s', 'wp-easycart' ),
				'sale_never'         => __( 'The compare-at price isn’t above the price, so shoppers won’t see it', 'wp-easycart' ),
				'free'               => __( 'Free', 'wp-easycart' ),
				'per_month'          => __( '/ month', 'wp-easycart' ),
				'per_year'           => __( '/ year', 'wp-easycart' ),
				'sku'                => __( 'SKU', 'wp-easycart' ),
				'choose_cover'       => __( 'Choose a cover', 'wp-easycart' ),
				'photo_hint'         => __( 'Add as many as you like. The first is the main one.', 'wp-easycart' ),
				'url_label'          => __( 'Page:', 'wp-easycart' ),
				'url_slug'           => __( 'The end of the page address', 'wp-easycart' ),
				'url_edit'           => __( 'Edit', 'wp-easycart' ),
				'url_done'           => __( 'Done', 'wp-easycart' ),
				'url_empty'          => __( 'made from the name', 'wp-easycart' ),
				'sku_auto'           => __( 'Made from the name. Type your own to change it.', 'wp-easycart' ),
				'sku_taken'          => __( 'Another product already uses this SKU.', 'wp-easycart' ),
				'remove'             => __( 'Remove', 'wp-easycart' ),
				'pay_title'          => __( 'How do members pay?', 'wp-easycart' ),
				'pay_title_buy'      => __( 'How do buyers pay?', 'wp-easycart' ),
				'pay_once'           => __( 'Once', 'wp-easycart' ),
				'pay_month'          => __( 'Every month', 'wp-easycart' ),
				'pay_year'           => __( 'Every year', 'wp-easycart' ),
				'pay_once_text'      => __( 'One payment; access for good. Works on every plan.', 'wp-easycart' ),
				'pay_rec_text'       => __( 'Access lasts while they keep paying.', 'wp-easycart' ),
				'pay_both'           => __( 'Want a monthly and a yearly price side by side? Make a pricing table under Subscription plans after you create this.', 'wp-easycart' ),
				'trial'              => __( 'Free trial', 'wp-easycart' ),
				'days'               => __( 'days', 'wp-easycart' ),
				'billing'            => __( 'Billing', 'wp-easycart' ),
				'bill_month'         => __( 'Every month', 'wp-easycart' ),
				'bill_year'          => __( 'Every year', 'wp-easycart' ),
				'billed_ships'       => __( 'A box ships each time they’re billed.', 'wp-easycart' ),
				'billed_stripe'      => __( 'Billed through Stripe.', 'wp-easycart' ),
				'billed_connect'     => __( 'Billing every month or year goes through Stripe. Connect Stripe under Payments before shoppers can buy it.', 'wp-easycart' ),
				'connect_stripe'     => __( 'Set up payments', 'wp-easycart' ),
				'pages_title'        => __( 'What do members get?', 'wp-easycart' ),
				'pages_lessons'      => __( 'Lessons buyers can open', 'wp-easycart' ),
				'pages_hint'         => __( 'Pages and posts on your site that only buyers can open.', 'wp-easycart' ),
				'pages_hint_lessons' => __( 'Each lesson is a page on your site that only buyers can open.', 'wp-easycart' ),
				'pages_search'       => __( 'Find a page or post', 'wp-easycart' ),
				'pages_new'          => __( 'New page title', 'wp-easycart' ),
				'pages_new_btn'      => __( '+ Create a members page', 'wp-easycart' ),
				'pages_new_lesson'   => __( '+ Add a lesson page', 'wp-easycart' ),
				'pages_add'          => __( 'Add', 'wp-easycart' ),
				'pages_made'         => __( 'Made on Create', 'wp-easycart' ),
				'pages_own'          => __( 'Has its own rule: change it under Limit Access', 'wp-easycart' ),
				'pages_none'         => __( 'No pages match.', 'wp-easycart' ),
				'pages_note'         => __( 'Saved as WP EasyCart Limit Access rules on Create. Visitors who haven’t bought see a members-only message with a link to buy. Checkout asks buyers to make an account, so they can sign in and open the pages.', 'wp-easycart' ),
				'file_title'         => __( 'The file buyers get', 'wp-easycart' ),
				'file_title_ebook'   => __( 'Your eBook file', 'wp-easycart' ),
				'file_hint'          => __( 'Kept in a protected folder; each buyer gets their own link, in their email and their account.', 'wp-easycart' ),
				'file_choose'        => __( 'Upload the file', 'wp-easycart' ),
				'file_any'           => __( 'Any file', 'wp-easycart' ),
				'file_limit'         => __( 'Downloads allowed', 'wp-easycart' ),
				'file_days'          => __( 'Link works for', 'wp-easycart' ),
				'no_limit'           => __( 'No limit', 'wp-easycart' ),
				'ever'               => __( 'ever', 'wp-easycart' ),
				'file_free'          => __( 'Shoppers check out without paying and get the link in their email and their account.', 'wp-easycart' ),
				'file_paperback'     => __( 'Selling the printed copy too? Turn on Ships to the customer above.', 'wp-easycart' ),
				'event_title'        => __( 'When and where', 'wp-easycart' ),
				'event_when'         => __( 'When', 'wp-easycart' ),
				'event_where'        => __( 'Where', 'wp-easycart' ),
				'event_when_eg'      => __( 'Sat 14 March, 7pm', 'wp-easycart' ),
				'event_where_eg'     => __( 'The Old Hall', 'wp-easycart' ),
				'event_note'         => __( 'Shown on the product page and in the order email, which is the buyer’s ticket.', 'wp-easycart' ),
				'inputs_title'       => __( 'What customers tell you', 'wp-easycart' ),
				'inputs_hint'        => __( 'Each order carries what they typed or uploaded.', 'wp-easycart' ),
				'appt_title'         => __( 'How customers ask for a time', 'wp-easycart' ),
				'appt_note'          => __( 'You confirm the time by email after the order.', 'wp-easycart' ),
				'in_engrave'         => __( 'Text to engrave', 'wp-easycart' ),
				'in_photo'           => __( 'A photo they upload', 'wp-easycart' ),
				'in_note'            => __( 'A note for you', 'wp-easycart' ),
				'in_date'            => __( 'Preferred date', 'wp-easycart' ),
				'in_time'            => __( 'Preferred time', 'wp-easycart' ),
				'in_about'           => __( 'What it’s about', 'wp-easycart' ),
				'inputs_lock'        => __( 'Asking customers for text, a date or a photo', 'wp-easycart' ),
				'made_weeks'         => __( 'Made to order: ships in', 'wp-easycart' ),
				'weeks'              => __( 'weeks', 'wp-easycart' ),
				'release_title'      => __( 'When it ships', 'wp-easycart' ),
				'release_hint'       => __( 'Orders are taken before it’s in stock, and the product page says when it ships.', 'wp-easycart' ),
				'release_from'       => __( 'Ships from', 'wp-easycart' ),
				'release_eg'         => __( '1 December', 'wp-easycart' ),
				'gc_title'           => __( 'Amounts', 'wp-easycart' ),
				'gc_hint'            => __( 'Shoppers pick one. The card is emailed with its code.', 'wp-easycart' ),
				'gc_add'             => __( 'Add an amount', 'wp-easycart' ),
				'don_title'          => __( 'Smallest amount', 'wp-easycart' ),
				'don_hint'           => __( 'Shoppers type what they give, from this amount up.', 'wp-easycart' ),
				'quote_title'        => __( 'What shoppers see', 'wp-easycart' ),
				'quote_hint'         => __( 'An Ask about this button in place of Add to cart. Their question is emailed to you.', 'wp-easycart' ),
				'quote_price'        => __( 'Starting price ( optional )', 'wp-easycart' ),
				'season_title'       => __( 'What shoppers see', 'wp-easycart' ),
				'season_hint'        => __( 'Your seasonal phrase in place of the buy button, until you put it on sale.', 'wp-easycart' ),
				'season_eg'          => __( 'Back in the autumn', 'wp-easycart' ),
				'pickup_title'       => __( 'Pickup', 'wp-easycart' ),
				'pickup_hint'        => __( 'Shoppers collect it at your store, at the times set under Schedule & Locations.', 'wp-easycart' ),
				'pickup_link'        => __( 'Open Schedule & Locations', 'wp-easycart' ),
				'opts_title'         => __( 'Does it have variations?', 'wp-easycart' ),
				'opts_hint'          => __( 'Sizes, colors or anything else shoppers pick.', 'wp-easycart' ),
				'opts_done'          => __( 'Each combination becomes a variation. Click a choice to rename it, or a color to change its shade.', 'wp-easycart' ),
				'opts_tickets'       => __( 'Ticket types', 'wp-easycart' ),
				'opts_sessions'      => __( 'Sessions', 'wp-easycart' ),
				'opts_lengths'       => __( 'Lengths', 'wp-easycart' ),
				'opts_packages'      => __( 'Packages', 'wp-easycart' ),
				'opts_formats'       => __( 'Formats', 'wp-easycart' ),
				'hint_tickets'       => __( 'General admission, VIP, early bird… each can have its own price.', 'wp-easycart' ),
				'hint_sessions'      => __( 'Each date or time shoppers can book.', 'wp-easycart' ),
				'hint_lengths'       => __( '30 or 60 minutes, at their own prices.', 'wp-easycart' ),
				'hint_packages'      => __( 'Tiers of the same service.', 'wp-easycart' ),
				'hint_formats'       => __( 'Paperback, hardcover, or both.', 'wp-easycart' ),
				'opt_name'           => __( 'Variation set name', 'wp-easycart' ),
				'shown_as'           => __( 'Shown as', 'wp-easycart' ),
				'dropdown'           => __( 'Dropdown', 'wp-easycart' ),
				'swatches'           => __( 'Swatches', 'wp-easycart' ),
				'add_value'          => __( 'Add a value', 'wp-easycart' ),
				'add_color'          => __( 'Add a color', 'wp-easycart' ),
				'opt_custom'         => __( '+ Your own list', 'wp-easycart' ),
				'opt_custom_hint'    => __( 'Name it, such as Material or Scent, then add its choices.', 'wp-easycart' ),
				'opt_add_head'       => __( 'Add another variation set', 'wp-easycart' ),
				'opt_quick'          => __( 'Start from', 'wp-easycart' ),
				'opt_new'            => __( '+ Add a variation set', 'wp-easycart' ),
				'opt_new_more'       => __( '+ Add another variation set', 'wp-easycart' ),
				'opt_reuse'          => __( 'Or use one of your option sets', 'wp-easycart' ),
				'opt_reuse_pick'     => __( 'Search your option sets', 'wp-easycart' ),
				/* translators: %s: how many saved option sets the store has. */
				'opt_reuse_many'     => __( 'Search your %s option sets', 'wp-easycart' ),
				'opt_saved'          => __( 'Your option set', 'wp-easycart' ),
				'opt_saved_note'     => __( 'Shared with your other products: change its choices under Products › Option Sets.', 'wp-easycart' ),
				'opt_builder'        => __( 'Open the option set builder', 'wp-easycart' ),
				'opt_builder_hint'   => __( 'For picture swatches, a price for each choice, or a set to reuse on other products.', 'wp-easycart' ),
				/* translators: %d: how many choices. */
				'opt_choices'        => __( '%d choices', 'wp-easycart' ),
				'mods_title'         => __( 'Modifiers', 'wp-easycart' ),
				'mods_hint'          => __( 'Choices that add to the price or ask for something, such as gift wrap or engraving text. They don’t make variations.', 'wp-easycart' ),
				'mods_attach'        => __( 'Add one of your modifiers', 'wp-easycart' ),
				'mods_pick'          => __( 'Search your modifiers', 'wp-easycart' ),
				/* translators: %s: how many saved modifiers the store has. */
				'mods_pick_many'     => __( 'Search your %s modifiers', 'wp-easycart' ),
				'mods_new'           => __( 'Build a new modifier', 'wp-easycart' ),
				'mods_none'          => __( 'You have no saved modifiers yet. Build one: a dropdown, tick boxes, a text box and more.', 'wp-easycart' ),
				'mods_lock'          => __( 'Modifiers, such as gift wrap or engraving text', 'wp-easycart' ),
				'mods_added'         => __( 'Modifiers on this product', 'wp-easycart' ),
				'mods_again'         => __( 'On this product, add it again', 'wp-easycart' ),
				/* translators: %s: an option set's name. */
				'set_made'           => __( '“%s” is ready and added here.', 'wp-easycart' ),
				'opt_third'          => __( 'A third variation set', 'wp-easycart' ),
				/* translators: %d: how many variations. */
				'variations'         => __( '%d variations', 'wp-easycart' ),
				'variation'          => __( '1 variation', 'wp-easycart' ),
				/* translators: 1: a price, 2: the plan ( Pro/Premium, Pro or Premium ). */
				'var_free'           => __( 'all sell at %1$s; a price for each is part of %2$s', 'wp-easycart' ),
				/* translators: %d: how many more. */
				'more'               => __( '+%d more', 'wp-easycart' ),
				/* translators: %s: a color name. */
				'color_of'           => __( 'Color for %s', 'wp-easycart' ),
				'stock'              => __( 'Stock', 'wp-easycart' ),
				'places'             => __( 'Places', 'wp-easycart' ),
				'stock_none'         => __( 'Not tracked', 'wp-easycart' ),
				'stock_nolimit'      => __( 'No limit', 'wp-easycart' ),
				'stock_total'        => __( 'Total', 'wp-easycart' ),
				'stock_variant'      => __( 'Per variation', 'wp-easycart' ),
				'stock_variant_lock' => __( 'Stock per variation', 'wp-easycart' ),
				'stock_hint'         => __( 'Not tracked, a total, or a count for each variation.', 'wp-easycart' ),
				'stock_places'       => __( 'How many places there are. The product page counts down and sells out at zero.', 'wp-easycart' ),
				'stock_square'       => __( 'Stock follows Square for items synced from it. For a product only this store sells:', 'wp-easycart' ),
				'stock_auto'         => __( 'Counted for each variation, since it has variations. Type how many you have of each under Each variation, or pick another way.', 'wp-easycart' ),
				'vq_variation'       => __( 'Variation', 'wp-easycart' ),
				'quantity'           => __( 'Quantity', 'wp-easycart' ),
				'ship_title'         => __( 'Shipping', 'wp-easycart' ),
				'weight'             => __( 'Weight', 'wp-easycart' ),
				'size'               => __( '+ Size', 'wp-easycart' ),
				'length'             => __( 'Length', 'wp-easycart' ),
				'width'              => __( 'Width', 'wp-easycart' ),
				'height'             => __( 'Height', 'wp-easycart' ),
				'own_box'            => __( 'Ships in its own box', 'wp-easycart' ),
				'customs'            => __( 'Selling abroad? Add its customs code and country of origin in the full editor.', 'wp-easycart' ),
				'ship_none'          => __( 'Shipping isn’t set up yet, so checkout can’t charge for it.', 'wp-easycart' ),
				'ship_off'           => __( 'Your store is set to ship nothing.', 'wp-easycart' ),
				'ship_setup'         => __( 'Set up shipping', 'wp-easycart' ),
				'ship_needs'         => __( 'Your shipping rates read each product’s weight, so give it one.', 'wp-easycart' ),
				/* translators: %s: a weight such as 0.5 lb. */
				'ship_default'       => __( 'Your shipping rates read weights; without one it counts as %s, your default weight.', 'wp-easycart' ),
				'ship_optional'      => __( 'Your shipping doesn’t read weights. A weight only helps if you buy labels.', 'wp-easycart' ),
				'tax_title'          => __( 'Tax', 'wp-easycart' ),
				'tax_none'           => __( 'Your store doesn’t charge tax, so there’s nothing to set.', 'wp-easycart' ),
				'tax_setup'          => __( 'Set up tax', 'wp-easycart' ),
				'tax_charge'         => __( 'Charge tax on this product', 'wp-easycart' ),
				/* translators: %s: VAT or GST. */
				'vat_charge'         => __( 'Charge %s on this product', 'wp-easycart' ),
				'tax_us'             => __( 'Charged the sales tax your tax settings work out at checkout.', 'wp-easycart' ),
				'tax_canada'         => __( 'Charged GST / HST by province at checkout.', 'wp-easycart' ),
				/* translators: %s: VAT or GST. */
				'tax_rate'           => __( '%s rate for this product.', 'wp-easycart' ),
				'tax_ebook_gb'       => __( 'eBooks are zero-rated in the UK, so that is chosen for you.', 'wp-easycart' ),
				'tax_ebook_de'       => __( 'eBooks take the reduced rate in Germany, so that is chosen for you.', 'wp-easycart' ),
				/* translators: %s: the tax service, such as TaxJar. */
				'tax_code'           => __( '%s’s tax code for this product.', 'wp-easycart' ),
				'tax_digital'        => __( 'States tax downloads differently, and the service knows which.', 'wp-easycart' ),
				'tax_code_other'     => __( 'Another code', 'wp-easycart' ),
				'shows_title'        => __( 'Where it shows', 'wp-easycart' ),
				'cat_most'           => __( 'Most used', 'wp-easycart' ),
				'cat_find'           => __( 'Add a category', 'wp-easycart' ),
				/* translators: %s: how many categories the store has. */
				'cat_find_ph'        => __( 'Search %s categories, or type a new one', 'wp-easycart' ),
				'cat_new_ph'         => __( 'Type a category name', 'wp-easycart' ),
				/* translators: %s: what the seller typed. */
				'cat_create'         => __( 'Make a new category: “%s”', 'wp-easycart' ),
				'cat_new'            => __( 'new', 'wp-easycart' ),
				/* translators: %s: 1. */
				'cat_one'            => __( '%s product', 'wp-easycart' ),
				/* translators: %s: a number of products. */
				'cat_many'           => __( '%s products', 'wp-easycart' ),
				'cb_most'            => __( 'Most used. Type to search them all.', 'wp-easycart' ),
				'cb_searching'       => __( 'Searching…', 'wp-easycart' ),
				/* translators: %s: what the seller typed. */
				'cb_none'            => __( 'Nothing matches “%s”.', 'wp-easycart' ),
				'cb_empty'           => __( 'Nothing left to add.', 'wp-easycart' ),
				'cb_one'             => __( '1 result. Use the arrow keys, then Enter.', 'wp-easycart' ),
				/* translators: %s: a number of results. */
				'cb_count'           => __( '%s results. Use the arrow keys, then Enter.', 'wp-easycart' ),
				/* 6.0.7 review, Matt's third look: the tracker, photos, pricing, description, versions, each variation, tax codes, where it shows. */
				'trk_start'          => __( 'Say what you’re selling and the steps it needs appear here.', 'wp-easycart' ),
				/* translators: 1: a step such as Name & price, 2: done, to do or needs a look. */
				'trk_aria'           => __( '%1$s: %2$s', 'wp-easycart' ),
				'trk_state_done'     => __( 'done', 'wp-easycart' ),
				'trk_state_todo'     => __( 'to do', 'wp-easycart' ),
				'trk_state_warn'     => __( 'needs a look', 'wp-easycart' ),
				/* translators: 1: steps done, 2: all steps. */
				'trk_done'           => __( '%1$s of %2$s steps done', 'wp-easycart' ),
				'trk_ready'          => __( ' · Ready to create', 'wp-easycart' ),
				'trk_need'           => __( ' · Add a name to create it', 'wp-easycart' ),
				'trk_label'          => __( 'Steps done', 'wp-easycart' ),
				'trk_kind'           => __( 'What it is', 'wp-easycart' ),
				'trk_name'           => __( 'Name & price', 'wp-easycart' ),
				'trk_desc'           => __( 'Description', 'wp-easycart' ),
				'trk_pay'            => __( 'Payment', 'wp-easycart' ),
				'trk_pages'          => __( 'Pages', 'wp-easycart' ),
				'trk_file'           => __( 'File', 'wp-easycart' ),
				'trk_event'          => __( 'When & where', 'wp-easycart' ),
				'trk_inputs'         => __( 'Questions', 'wp-easycart' ),
				'trk_release'        => __( 'Release date', 'wp-easycart' ),
				'trk_amounts'        => __( 'Amounts', 'wp-easycart' ),
				'trk_min'            => __( 'Smallest amount', 'wp-easycart' ),
				'trk_quote'          => __( 'Quote', 'wp-easycart' ),
				'trk_phrase'         => __( 'Button', 'wp-easycart' ),
				'trk_pickup'         => __( 'Pickup', 'wp-easycart' ),
				'trk_opts'           => __( 'Variations', 'wp-easycart' ),
				'trk_mods'           => __( 'Modifiers', 'wp-easycart' ),
				'trk_bill'           => __( 'Billing', 'wp-easycart' ),
				'trk_stock'          => __( 'Stock', 'wp-easycart' ),
				'trk_ship'           => __( 'Shipping', 'wp-easycart' ),
				'trk_tax'            => __( 'Tax', 'wp-easycart' ),
				'trk_shows'          => __( 'Where it shows', 'wp-easycart' ),
				'trk_quick'          => __( 'The rest', 'wp-easycart' ),
				'qs_head'            => __( 'Quick start', 'wp-easycart' ),
				'qs_hint'            => __( 'Start from how you already sell, then add the name, price and photos.', 'wp-easycart' ),
				'qs_like'            => __( 'Like one of your products', 'wp-easycart' ),
				'qs_like_ph'         => __( 'Search your products…', 'wp-easycart' ),
				/* translators: %s: a product's name. */
				'qs_again'           => __( 'Like “%s” again', 'wp-easycart' ),
				'qs_usual'           => __( 'Your usual', 'wp-easycart' ),
				/* translators: %s: how many products. */
				'qs_usual_one'       => __( '%s product', 'wp-easycart' ),
				/* translators: %s: how many products. */
				'qs_usual_many'      => __( '%s products', 'wp-easycart' ),
				'qs_blank'           => __( 'Start blank', 'wp-easycart' ),
				'qs_blank_hint'      => __( 'Just the name, price, photos and description.', 'wp-easycart' ),
				'qs_skip'            => __( 'Skip the questions', 'wp-easycart' ),
				'qs_or'              => __( 'Or say what you’re selling and answer a few questions:', 'wp-easycart' ),
				/* translators: %s: a product's name. */
				'qs_copying'         => __( 'Copying how “%s” is set up…', 'wp-easycart' ),
				'qs_copy_failed'     => __( 'That product’s setup could not be read. Try again.', 'wp-easycart' ),
				/* translators: %s: a product's name. */
				'qs_like_src'        => __( 'Like “%s”', 'wp-easycart' ),
				/* translators: %s: a store's usual setup in words, such as Clothing · ships · Size + Color · Shirts. */
				'qs_usual_src'       => __( 'Your usual: %s', 'wp-easycart' ),
				'qs_blank_src'       => __( 'Started blank', 'wp-easycart' ),
				'qs_restart'         => __( 'Start over', 'wp-easycart' ),
				'qs_title'           => __( 'Everything else', 'wp-easycart' ),
				/* translators: %s: a product's name. */
				'qs_hint_like'       => __( 'Set up like “%s”. Change any part, or press Enter in a box above to create it.', 'wp-easycart' ),
				'qs_hint_usual'      => __( 'Set up the way you usually sell. Change any part, or press Enter in a box above to create it.', 'wp-easycart' ),
				'qs_hint_blank'      => __( 'Set up the way you sell most often. Change any part, or press Enter in a box above to create it.', 'wp-easycart' ),
				'qs_full'            => __( 'Show every step', 'wp-easycart' ),
				'qs_sum_label'       => __( 'How it is set up', 'wp-easycart' ),
				/* translators: 1: the plan ( Pro/Premium, Pro or Premium ), 2: what was left out, such as Billing every month, Gift wrap. */
				'qs_left'            => __( 'Left out, as they are part of %1$s: %2$s.', 'wp-easycart' ),
				'qs_copied'          => __( 'This product’s own', 'wp-easycart' ),
				/* translators: %s: the product the setup was copied from. */
				'qs_opts_like'       => __( 'Copied from “%s”. Add, change or remove any of them.', 'wp-easycart' ),
				'rc_what'            => __( 'What it does', 'wp-easycart' ),
				'rc_size'            => __( 'Size, box and customs', 'wp-easycart' ),
				'rc_brand'           => __( 'Brand', 'wp-easycart' ),
				'rc_brand_ph'        => __( 'No brand', 'wp-easycart' ),
				'rc_brand_hint'      => __( 'One of your brands, or type a new one.', 'wp-easycart' ),
				'rc_brand_new'       => __( 'A new brand, made with the product.', 'wp-easycart' ),
				'photos'             => __( 'Photos', 'wp-easycart' ),
				/* translators: %s: how many photos the plan allows. */
				'photo_free'         => __( 'Up to %s photos on your plan. The first is the main one.', 'wp-easycart' ),
				'photos_uploading'   => __( 'Your photos are still uploading. Create the product once they’re done.', 'wp-easycart' ),
				'pm_head'            => __( 'More ways to price in the full editor after you create it:', 'wp-easycart' ),
				'pm_cost'            => __( 'Cost per item', 'wp-easycart' ),
				'pm_unit'            => __( 'Price per kg, litre…', 'wp-easycart' ),
				'pm_volume'          => __( 'Volume pricing', 'wp-easycart' ),
				'pm_roles'           => __( 'Prices by customer role', 'wp-easycart' ),
				'pm_label'           => __( 'Price labels and ranges', 'wp-easycart' ),
				/* 6.0.7 review, Matt's fourth look: a short note on hover or focus for each, so they no longer read as buttons. */
				'pm_cost_tip'        => __( 'What it costs you, so reports can show your profit. Shoppers never see it.', 'wp-easycart' ),
				'pm_unit_tip'        => __( 'Shows the price per kilogram, litre or another unit beside the price, as some countries require.', 'wp-easycart' ),
				'pm_volume_tip'      => __( 'A lower price each when a shopper buys more, such as 10% off 5 or more.', 'wp-easycart' ),
				'pm_roles_tip'       => __( 'Its own price for wholesale or other customer roles.', 'wp-easycart' ),
				'pm_label_tip'       => __( 'Words in place of the price, such as Call for price, or a price range such as $20 – $40.', 'wp-easycart' ),
				/* translators: %s: plan name ( Pro/Premium, Pro or Premium ). */
				'pm_pro_tip'         => __( 'Comes with %s.', 'wp-easycart' ),
				'desc_title'         => __( 'Description', 'wp-easycart' ),
				'desc_hint'          => __( 'Shown on the product page. A few words now; format it in the full editor later.', 'wp-easycart' ),
				/* translators: %s: the product's name. */
				'desc_ph'            => __( 'What is %s, what is it made of, who is it for?', 'wp-easycart' ),
				'ai_write'           => __( 'Write with AI', 'wp-easycart' ),
				'ai_again'           => __( 'Write it again with AI', 'wp-easycart' ),
				'ai_busy'            => __( 'Writing…', 'wp-easycart' ),
				'ai_note'            => __( 'Uses your site’s AI service. Check what it writes before you create the product.', 'wp-easycart' ),
				'ai_setup'           => __( 'Set up an AI service in WordPress and the builder can write this for you.', 'wp-easycart' ),
				'ai_setup_link'      => __( 'Settings › Connectors', 'wp-easycart' ),
				'ai_need_name'       => __( 'Give the product a name first, so the AI knows what to write about.', 'wp-easycart' ),
				'ai_failed'          => __( 'The description could not be written. Try again.', 'wp-easycart' ),
				'add'                => __( 'Add', 'wp-easycart' ),
				'add_hint'           => __( 'Press Enter or Add. Paste a list to add one choice a line.', 'wp-easycart' ),
				'add_hint_one'       => __( 'Press Enter or Add. Click a choice to rename it.', 'wp-easycart' ),
				'add_hint_move'      => __( 'Press Enter or Add. Click a choice to rename it; drag it, or press Alt and an arrow key, to change the order.', 'wp-easycart' ),
				/* translators: 1: a choice such as Small, 2: its place, 3: how many choices. */
				'val_aria'           => __( 'Rename %1$s, choice %2$s of %3$s. Alt and the arrow keys move it.', 'wp-easycart' ),
				'val_title'          => __( 'Click to rename', 'wp-easycart' ),
				/* translators: %s: a choice such as Small. */
				'val_rename'         => __( 'New name for %s', 'wp-easycart' ),
				/* translators: %s: a choice such as Small. */
				'val_taken'          => __( 'This variation set already has a choice named %s, so the name was kept.', 'wp-easycart' ),
				/* translators: %s: a variation set such as Size. */
				'opt_up'             => __( 'Move %s up', 'wp-easycart' ),
				/* translators: %s: a variation set such as Size. */
				'opt_down'           => __( 'Move %s down', 'wp-easycart' ),
				'move_up'            => __( 'Move up', 'wp-easycart' ),
				'move_down'          => __( 'Move down', 'wp-easycart' ),
				'opt_first'          => __( 'Stays first', 'wp-easycart' ),
				/* translators: %s: a variation set such as Color. */
				'opt_pinned'         => __( '%s stays first while its choices have their own photos. Choose Use the same photos for all to move it.', 'wp-easycart' ),
				/* translators: %s: a variation set such as Color. */
				'vimg_offer'         => __( 'Photos for each %s', 'wp-easycart' ),
				/* translators: %s: a variation set such as Color. */
				'vimg_title'         => __( 'Photos for each %s', 'wp-easycart' ),
				'vimg_off'           => __( 'Use the same photos for all', 'wp-easycart' ),
				'vimg_hint'          => __( 'Shoppers see these photos when they choose it. Choices without photos show the main photos.', 'wp-easycart' ),
				/* translators: %s: a choice such as Red. */
				'vimg_list'          => __( 'Photos for %s', 'wp-easycart' ),
				/* translators: %s: a choice such as Red. */
				'vimg_add'           => __( 'Add photos for %s', 'wp-easycart' ),
				/* translators: 1: the photo's place, 2: a choice such as Red. */
				'vimg_remove'        => __( 'Remove photo %1$s of %2$s', 'wp-easycart' ),
				'vt_title'           => __( 'Each variation', 'wp-easycart' ),
				'vt_hint'            => __( 'Leave a box empty to use the product’s own. A SKU typed here is the variation’s whole SKU, used in place of the product’s.', 'wp-easycart' ),
				'vt_lock'            => __( 'A SKU, price, weight and stock for each variation', 'wp-easycart' ),
				/* translators: %d: how many photos the plan allows. */
				'photo_more_than'    => __( 'More than %d photos', 'wp-easycart' ),
				'photo_each_lock'    => __( 'Photos for each choice', 'wp-easycart' ),
				'vt_sku'             => __( 'SKU', 'wp-easycart' ),
				'vt_sku_ph'          => __( 'Product’s SKU', 'wp-easycart' ),
				/* translators: %s: the product's SKU. */
				'vt_sku_title'       => __( 'Left empty, this variation uses %s', 'wp-easycart' ),
				'vt_price'           => __( 'Price', 'wp-easycart' ),
				'vt_weight'          => __( 'Weight', 'wp-easycart' ),
				'vt_stock'           => __( 'In stock', 'wp-easycart' ),
				'vt_on'              => __( 'Active', 'wp-easycart' ),
				'vt_fill'            => __( 'Set for every variation:', 'wp-easycart' ),
				'vt_fill_what'       => __( 'What to set', 'wp-easycart' ),
				'vt_fill_value'      => __( 'Value for every variation', 'wp-easycart' ),
				/* translators: %s: how many variations. */
				'vt_apply'           => __( 'Apply to all %s', 'wp-easycart' ),
				'vt_skus'            => __( 'Make SKUs from the choices', 'wp-easycart' ),
				/* translators: 1: a column such as SKU, 2: a variation such as Small / Red. */
				'vt_cell'            => __( '%1$s for %2$s', 'wp-easycart' ),
				/* translators: %s: a variation such as Small / Red. */
				'vt_on_aria'         => __( '%s is active', 'wp-easycart' ),
				/* translators: %s: how many more. */
				'vt_more'            => __( '%s more variations: set them in the full editor.', 'wp-easycart' ),
				'stock_in_table'     => __( 'Type each variation’s count under Each variation, in Variations above.', 'wp-easycart' ),
				'tax_chosen'         => __( 'Tax code:', 'wp-easycart' ),
				'tax_general'        => __( 'General goods', 'wp-easycart' ),
				/* translators: %s: a tax service such as Avalara AvaTax. */
				'tax_code_find'      => __( 'Find another %s code', 'wp-easycart' ),
				/* translators: %s: a tax service such as Avalara AvaTax. */
				'tax_search_ph'      => __( 'Search %s’s codes, or type one', 'wp-easycart' ),
				'tax_type_ph'        => __( 'Type a code', 'wp-easycart' ),
				/* translators: %s: what the seller typed. */
				'tax_use_code'       => __( 'Use the code “%s”', 'wp-easycart' ),
				'tax_suggested'      => __( 'Suggested', 'wp-easycart' ),
				'sw_active'          => __( 'Active', 'wp-easycart' ),
				'sw_active_on'       => __( 'Shoppers can buy it as soon as you create it.', 'wp-easycart' ),
				'sw_active_off'      => __( 'Saved as a draft: nobody sees it until you make it active.', 'wp-easycart' ),
				'sw_store'           => __( 'On the store page', 'wp-easycart' ),
				'sw_store_on'        => __( 'Listed on your store page and in its categories.', 'wp-easycart' ),
				'sw_store_off'       => __( 'Left off the store page; its own page and link still work.', 'wp-easycart' ),
				'sw_reviews'         => __( 'Customer reviews', 'wp-easycart' ),
				'sw_reviews_on'      => __( 'Shoppers can read and write reviews on its page.', 'wp-easycart' ),
				'sw_reviews_off'     => __( 'No reviews on its page.', 'wp-easycart' ),
				'rev_why_requests'   => __( 'On because your store asks buyers for reviews.', 'wp-easycart' ),
				'rev_why_most'       => __( 'On, like most of your products.', 'wp-easycart' ),
				'rev_why_few'        => __( 'Off, like most of your products.', 'wp-easycart' ),
				'cats_title'         => __( 'Categories', 'wp-easycart' ),
				/* translators: %s: an amount such as +$5.00. */
				'pv_once'            => __( '%s once', 'wp-easycart' ),
				'pv_choose'          => __( 'Choose…', 'wp-easycart' ),
				'pv_file'            => __( 'Choose file', 'wp-easycart' ),
				'pv_nofile'          => __( 'No file chosen', 'wp-easycart' ),
				'pv_date'            => __( 'mm / dd / yyyy', 'wp-easycart' ),
				'pv_reviews'         => __( 'Reviews', 'wp-easycart' ),
				'pv_sold_out'        => __( 'Out of stock', 'wp-easycart' ),
				'create'             => __( 'Create product', 'wp-easycart' ),
				'create_another'     => __( 'Create & add another', 'wp-easycart' ),
				'create_edit'        => __( 'Create and open the full editor', 'wp-easycart' ),
				'need_kind'          => __( 'Start by saying what you’re selling.', 'wp-easycart' ),
				'need_name'          => __( 'Give it a name to create it.', 'wp-easycart' ),
				'need_plan'          => __( 'Pick a kind on your plan, or start the trial.', 'wp-easycart' ),
				'need_coming'        => __( 'Print on demand isn’t ready yet. Pick another kind to create it now.', 'wp-easycart' ),
				'need_amounts'       => __( 'Add at least one amount to create it.', 'wp-easycart' ),
				'need_head'          => __( 'To create it:', 'wp-easycart' ),
				'creating'           => __( 'Creating…', 'wp-easycart' ),
				'failed'             => __( 'The product could not be created.', 'wp-easycart' ),
				'leave'              => __( 'Leave without creating this product?', 'wp-easycart' ),
				'square'             => __( 'Your products come from Square. Add items in Square and they appear here; titles, prices and variations follow Square. You can still add a product only this store sells.', 'wp-easycart' ),
				'pv_head'            => __( 'What your customer sees', 'wp-easycart' ),
				'pv_page'            => __( 'Product page', 'wp-easycart' ),
				'pv_empty'           => __( 'Say what you’re selling, and its product page is drawn here as you go.', 'wp-easycart' ),
				'pv_product'         => __( 'Your product', 'wp-easycart' ),
				'pv_amount'          => __( 'Enter an amount', 'wp-easycart' ),
				'pv_pick'            => __( 'Pick an amount', 'wp-easycart' ),
				/* translators: %s: a price. */
				'pv_from'            => __( 'From %s', 'wp-easycart' ),
				'pv_request'         => __( 'Price on request', 'wp-easycart' ),
				'pv_instant'         => __( 'Instant download.', 'wp-easycart' ),
				/* translators: %s: a list of page titles. */
				'pv_members'         => __( 'Members get: %s.', 'wp-easycart' ),
				'pv_keep'            => __( 'One payment, yours to keep.', 'wp-easycart' ),
				'pv_cancel'          => __( 'Cancel any time.', 'wp-easycart' ),
				/* translators: %d: places left. */
				'pv_places'          => __( '%d places left', 'wp-easycart' ),
				/* translators: %s: a date. */
				'pv_preorder'        => __( 'Pre-order: ships from %s.', 'wp-easycart' ),
				/* translators: %d: weeks. */
				'pv_made'            => __( 'Made to order: ships in %d weeks.', 'wp-easycart' ),
				'pv_pickup'          => __( 'Collect it at our store.', 'wp-easycart' ),
				/* translators: %d: days. */
				'pv_trial'           => __( '%d-day free trial.', 'wp-easycart' ),
				/* translators: %d: how many in stock. */
				'pv_stock'           => __( '%d in stock', 'wp-easycart' ),
				'pv_inactive'        => __( 'Inactive: only you can see this page.', 'wp-easycart' ),
				'btn_add'            => __( 'Add to cart', 'wp-easycart' ),
				'btn_ask'            => __( 'Ask about this', 'wp-easycart' ),
				'btn_free'           => __( 'Get it free', 'wp-easycart' ),
				'btn_join'           => __( 'Join', 'wp-easycart' ),
				'btn_signup'         => __( 'Sign up', 'wp-easycart' ),
				'btn_preorder'       => __( 'Pre-order', 'wp-easycart' ),
				'media_title'        => __( 'Choose a photo', 'wp-easycart' ),
				'media_file'         => __( 'Choose the file buyers get', 'wp-easycart' ),
				'media_use'          => __( 'Use this', 'wp-easycart' ),
			);
		}

		/* ---- Quick start ( 6.0.7 review, Matt: existing users want to build a product without answering questions; D1–D4 ) ---- */

		/**
		 * Leaves the product editor's unsaved drafts out of a query on ec_product.
		 *
		 * @param string $alias ec_product or its alias.
		 * @return string " AND …", or '' without the drafts code.
		 */
		private static function not_drafts( $alias = 'ec_product' ) {
			return function_exists( 'wp_easycart_product_draft_sql' ) ? wp_easycart_product_draft_sql( $alias ) : '';
		}

		/**
		 * A stored name as it is kept ( language tags too ), without markup: what a copy saves again.
		 *
		 * @param string $value Stored name.
		 * @return string
		 */
		private static function stored_words( $value ) {
			return trim( html_entity_decode( wp_strip_all_tags( wp_unslash( (string) $value ) ), ENT_QUOTES, 'UTF-8' ) );
		}

		/**
		 * How many active products the store has ( never drafts ).
		 *
		 * @since 6.0.7
		 * @return int
		 */
		public static function active_count() {
			global $wpdb;
			return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_product WHERE activate_in_store = 1' . self::not_drafts() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL.
		}

		/**
		 * Active products a store has before the page offers Quick start ( D1: 3 ).
		 *
		 * @since 6.0.7
		 * @return int
		 */
		public static function quick_min() {
			return max( 1, (int) apply_filters( 'wp_easycart_product_builder_quick_min', self::QUICK_MIN ) );
		}

		/**
		 * What the page's Quick start shows: on once the store has quick_min() active products; the newest products to copy, the
		 * store's usual setups ( D3 ), the kind Start blank uses and how this person last started ( D4 ).
		 *
		 * @since 6.0.7
		 * @return array on, count, total ( products to search ), recent, usual, common, last ( start, product ).
		 */
		public static function quick() {
			global $wpdb;
			$count = self::active_count();
			$out   = array(
				'on'     => $count >= self::quick_min(),
				'count'  => $count,
				'total'  => 0,
				'recent' => array(),
				'usual'  => array(),
				'common' => self::common_kind(),
				'last'   => array(
					'start'   => '',
					'product' => null,
				),
			);
			if ( $out['on'] ) {
				$out['total']  = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_product WHERE 1 = 1' . self::not_drafts() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL.
				$out['recent'] = self::find_products( '' );
				$out['usual']  = self::usual_groups();
				$out['last']   = self::last_start();
			}
			return apply_filters( 'wp_easycart_product_builder_quick_start', $out );
		}

		/**
		 * How a person last started a product here ( D4 ), and the product last copied while it is still there.
		 *
		 * @since 6.0.7
		 * @param int $user_id WordPress user ( 0 = the current one ).
		 * @return array start ( like | usual | blank | guide | '' ), product ( id, title ) or null.
		 */
		public static function last_start( $user_id = 0 ) {
			global $wpdb;
			$user_id = $user_id ? (int) $user_id : get_current_user_id();
			$saved   = $user_id ? get_user_meta( $user_id, self::START_META, true ) : array();
			$out     = array(
				'start'   => '',
				'product' => null,
			);
			if ( ! is_array( $saved ) || ! isset( $saved['start'] ) || ! in_array( $saved['start'], array( 'like', 'usual', 'blank', 'guide' ), true ) ) {
				return $out;
			}
			$out['start'] = (string) $saved['start'];
			$id           = isset( $saved['product'] ) ? (int) $saved['product'] : 0;
			if ( $id > 0 && 'like' === $out['start'] ) {
				$title = $wpdb->get_var( $wpdb->prepare( 'SELECT title FROM ec_product WHERE product_id = %d' . self::not_drafts(), $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL.
				if ( null !== $title ) {
					$out['product'] = array(
						'id'    => $id,
						'title' => self::plain( $title ),
					);
				}
			}
			return $out;
		}

		/**
		 * Keep how a person started the product they just made ( D4 ).
		 *
		 * @since 6.0.7
		 * @param string $start      like | usual | blank | guide.
		 * @param int    $product_id The product copied ( like, usual ).
		 * @param int    $user_id    WordPress user ( 0 = the current one ).
		 * @return bool
		 */
		public static function remember_start( $start, $product_id = 0, $user_id = 0 ) {
			$user_id = $user_id ? (int) $user_id : get_current_user_id();
			if ( ! $user_id || ! in_array( $start, array( 'like', 'usual', 'blank', 'guide' ), true ) ) {
				return false;
			}
			update_user_meta(
				$user_id,
				self::START_META,
				array(
					'start'   => $start,
					'product' => in_array( $start, array( 'like', 'usual' ), true ) ? max( 0, (int) $product_id ) : 0,
				)
			);
			return true;
		}

		/**
		 * The kind a product row is: its kind when it was made here, else what its switches say.
		 *
		 * @since 6.0.7
		 * @param object|array $row ec_product row.
		 * @return string Kind id ( kinds() or closest() ).
		 */
		public static function row_kind( $row ) {
			$row   = (object) $row;
			$saved = isset( $row->product_kind ) ? (string) $row->product_kind : '';
			if ( '' !== $saved && self::kind( $saved ) ) {
				return $saved;
			}
			foreach ( array(
				'is_giftcard'        => 'giftcard',
				'is_donation'        => 'donation',
				'inquiry_mode'       => 'quote',
				'catalog_mode'       => 'seasonal',
				'is_preorder_type'   => 'pickup',
				'is_restaurant_type' => 'restaurant',
			) as $column => $id ) {
				if ( ! empty( $row->$column ) ) {
					return $id;
				}
			}
			if ( ! empty( $row->is_download ) ) {
				return 'x-dl';
			}
			if ( ! empty( $row->is_subscription_item ) && empty( $row->is_shippable ) ) {
				return 'x-bills';
			}
			return ! empty( $row->is_shippable ) ? 'x-ships' : 'x-service';
		}

		/**
		 * What a product row does, in short words ( ships, download, billed monthly ).
		 *
		 * @param object $row ec_product row.
		 * @return string[]
		 */
		private static function what_words( $row ) {
			$kind = self::kind( self::row_kind( $row ) );
			$out  = array();
			if ( ! empty( $kind['base'] ) ) {
				return $out;
			}
			if ( ! empty( $row->is_shippable ) ) {
				$out[] = __( 'ships', 'wp-easycart' );
			}
			if ( ! empty( $row->is_download ) ) {
				$out[] = __( 'download', 'wp-easycart' );
			}
			if ( ! empty( $row->is_subscription_item ) ) {
				$out[] = 'Y' === strtoupper( (string) $row->subscription_bill_period ) ? __( 'billed yearly', 'wp-easycart' ) : __( 'billed monthly', 'wp-easycart' );
			}
			if ( ! $out ) {
				$out[] = __( 'nothing ships', 'wp-easycart' );
			}
			return $out;
		}

		/**
		 * Words with a capital first letter ( ships · Kitchen → Ships · Kitchen ).
		 *
		 * @param string $text Words.
		 * @return string
		 */
		private static function capital( $text ) {
			$text = (string) $text;
			if ( function_exists( 'mb_substr' ) && function_exists( 'mb_strtoupper' ) ) {
				return mb_strtoupper( mb_substr( $text, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $text, 1, null, 'UTF-8' );
			}
			return ucfirst( $text );
		}

		/**
		 * What a product is called on the page: the seller's words, the kind's name, else what it does.
		 *
		 * @param object $row ec_product row.
		 * @return string
		 */
		private static function row_kind_words( $row ) {
			$label = self::kind_label( $row );
			$id    = self::row_kind( $row );
			if ( '' === $label && 0 !== strpos( $id, 'x-' ) ) {
				$kind  = self::kind( $id );
				$label = $kind ? (string) $kind['name'] : '';
			}
			return $label;
		}

		/**
		 * Products to copy a setup from ( Like one of your products ): the newest first, those whose name or SKU hold the words.
		 *
		 * @since 6.0.7
		 * @param string $q     Words ( '' = the 8 newest ).
		 * @param int    $limit At most.
		 * @return array list of array( id, name, desc ).
		 */
		public static function find_products( $q, $limit = 30 ) {
			global $wpdb;
			$q    = trim( (string) $q );
			$cols = 'product_id, title, model_number, activate_in_store, is_shippable, is_download, is_subscription_item, subscription_bill_period, is_giftcard, is_donation, inquiry_mode, catalog_mode, is_preorder_type, is_restaurant_type' . ( self::ready() ? ', product_kind, product_kind_label' : '' );
			if ( '' === $q ) {
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT $cols FROM ec_product WHERE 1 = 1" . self::not_drafts() . ' ORDER BY product_id DESC LIMIT %d', 8 ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- fixed column names and SQL.
			} else {
				$like = '%' . $wpdb->esc_like( $q ) . '%';
				$kept = '%' . $wpdb->esc_like( esc_html( $q ) ) . '%';
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT $cols FROM ec_product WHERE ( title LIKE %s OR title LIKE %s OR model_number LIKE %s )" . self::not_drafts() . ' ORDER BY ( title = %s ) DESC, ( title LIKE %s ) DESC, product_id DESC LIMIT %d', $like, $kept, $like, $q, $wpdb->esc_like( $q ) . '%', max( 1, min( 50, (int) $limit ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- fixed column names and SQL.
			}
			$out = array();
			foreach ( (array) $rows as $row ) {
				$name  = self::plain( $row->title );
				$words = self::row_kind_words( $row );
				$out[] = array(
					'id'   => (int) $row->product_id,
					/* translators: %d: a product id. */
					'name' => '' !== $name ? $name : sprintf( __( 'Product %d', 'wp-easycart' ), (int) $row->product_id ),
					'desc' => implode( ' · ', array_filter( array( '' !== $words ? $words : ucfirst( implode( ', ', self::what_words( $row ) ) ), self::plain( $row->model_number ), empty( $row->activate_in_store ) ? __( 'inactive', 'wp-easycart' ) : '' ) ) ),
				);
			}
			return $out;
		}

		/**
		 * The kind Start blank uses: the store's most common kind among its active products, else the kind picked most here, else
		 * a physical item ( general ). On the free plan a kind that needs Pro is passed over.
		 *
		 * @since 6.0.7
		 * @param bool|null $pro Whether Pro is on ( null = this store's plan ).
		 * @return string Kind id.
		 */
		public static function common_kind( $pro = null ) {
			global $wpdb;
			$pro    = null === $pro ? (bool) self::plan()['pro'] : (bool) $pro;
			$usable = function ( $id ) use ( $pro ) {
				$kind = self::kind( (string) $id );
				return $kind && empty( $kind['coming'] ) && ( $pro || ! ( ! empty( $kind['base'] ) || ! empty( $kind['dl'] ) || ! empty( $kind['bills'] ) ) ) && ( empty( $kind['book_only'] ) || self::bookings()['on'] );
			};
			if ( self::ready() ) {
				foreach ( (array) $wpdb->get_col( "SELECT product_kind FROM ec_product WHERE activate_in_store = 1 AND product_kind <> ''" . self::not_drafts() . ' GROUP BY product_kind ORDER BY COUNT(*) DESC, MAX( product_id ) DESC LIMIT 10' ) as $id ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL.
					if ( $usable( $id ) ) {
						return (string) $id;
					}
				}
			}
			$counts = get_option( self::COUNTS_OPTION, array() );
			if ( is_array( $counts ) && ! empty( $counts['kinds'] ) && is_array( $counts['kinds'] ) ) {
				$kinds = $counts['kinds'];
				arsort( $kinds );
				foreach ( array_keys( $kinds ) as $id ) {
					if ( $usable( $id ) ) {
						return (string) $id;
					}
				}
			}
			return 'general';
		}

		/**
		 * The store's usual setups ( D3, worked out each time, nothing saved ): its active products grouped by kind, what they do
		 * and their first category; groups of 2 or more, the biggest first. A click starts from the group's newest product without
		 * its variation sets or modifiers ( Matt's review: a usual product never brings a modifier along; the Variations and
		 * Modifiers steps stay open on the page to add them ). On the free plan groups that need Pro are left out ( Like one of
		 * your products still copies them, saying what was left out ).
		 *
		 * @since 6.0.7
		 * @param int       $limit At most.
		 * @param bool|null $pro   Whether Pro is on ( null = this store's plan ).
		 * @return array list of array( words, count, product_id, setup ( product_setup() without options ) ).
		 */
		public static function usual_groups( $limit = 3, $pro = null ) {
			global $wpdb;
			$pro  = null === $pro ? (bool) self::plan()['pro'] : (bool) $pro;
			$cols = 'product_id, title, is_shippable, is_download, is_subscription_item, subscription_bill_period, is_giftcard, is_donation, inquiry_mode, catalog_mode, is_preorder_type, is_restaurant_type' . ( self::ready() ? ', product_kind, product_kind_label' : '' );
			$rows = (array) $wpdb->get_results( "SELECT $cols FROM ec_product WHERE activate_in_store = 1" . self::not_drafts() . ' ORDER BY product_id DESC LIMIT 1000' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- fixed column names and SQL.
			if ( count( $rows ) < 2 ) {
				return array();
			}
			$ids   = array_map( 'intval', wp_list_pluck( $rows, 'product_id' ) );
			$first = array();
			foreach ( (array) $wpdb->get_results( 'SELECT product_id, category_id FROM ec_categoryitem WHERE product_id IN ( ' . implode( ',', $ids ) . ' ) ORDER BY categoryitem_id ASC' ) as $link ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a list of integers.
				if ( ! isset( $first[ (int) $link->product_id ] ) ) {
					$first[ (int) $link->product_id ] = (int) $link->category_id;
				}
			}
			$groups = array();
			foreach ( $rows as $row ) {
				$kind = self::row_kind( $row );
				$spec = self::kind( $kind );
				if ( ! $pro && ( ! empty( $spec['base'] ) || ! empty( $row->is_download ) || ! empty( $row->is_subscription_item ) ) ) {
					continue;
				}
				$category = isset( $first[ (int) $row->product_id ] ) ? $first[ (int) $row->product_id ] : 0;
				$key      = implode( '|', array( $kind, empty( $row->is_shippable ) ? 0 : 1, empty( $row->is_download ) ? 0 : 1, empty( $row->is_subscription_item ) ? '' : strtoupper( (string) $row->subscription_bill_period ), $category ) );
				if ( ! isset( $groups[ $key ] ) ) {
					$groups[ $key ] = array(
						'count'    => 0,
						'row'      => $row,
						'category' => $category,
					);
				}
				++$groups[ $key ]['count'];
			}
			$groups = array_values(
				array_filter(
					$groups,
					function ( $group ) {
						return $group['count'] >= 2;
					}
				)
			);
			usort(
				$groups,
				function ( $a, $b ) {
					return $b['count'] !== $a['count'] ? $b['count'] - $a['count'] : (int) $b['row']->product_id - (int) $a['row']->product_id;
				}
			);
			$groups = array_slice( $groups, 0, max( 1, (int) $limit ) );
			$cats   = array_filter( wp_list_pluck( $groups, 'category' ) );
			$titles = array();
			if ( $cats ) {
				foreach ( (array) $wpdb->get_results( 'SELECT category_id, category_name FROM ec_category WHERE category_id IN ( ' . implode( ',', array_map( 'intval', $cats ) ) . ' )' ) as $cat ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a list of integers.
					$titles[ (int) $cat->category_id ] = self::plain( $cat->category_name );
				}
			}
			$out = array();
			foreach ( $groups as $group ) {
				$setup = self::product_setup( (int) $group['row']->product_id, $pro, false );
				if ( ! $setup ) {
					continue;
				}
				$words = array_filter(
					array(
						self::row_kind_words( $group['row'] ),
						implode( ', ', self::what_words( $group['row'] ) ),
						isset( $titles[ $group['category'] ] ) ? $titles[ $group['category'] ] : '',
					)
				);
				$out[] = array(
					'words'      => self::capital( implode( ' · ', $words ) ),
					'count'      => (int) $group['count'],
					'product_id' => (int) $group['row']->product_id,
					'setup'      => $setup,
				);
			}
			return $out;
		}

		/**
		 * How a product is set up, for the builder to start from ( D2 ): its kind and label, what it does ( ships, downloads, opens
		 * pages, bills and how often ), its variation sets ( shared ones reused, its own copied with their choices and what they
		 * add ), its modifiers ( shared ones linked, its own copied ), categories, brand, tax, weight and size, how stock is counted,
		 * whether it shows on the store page and takes reviews, and its price as a starting value. Never its name, SKU, photos,
		 * description, page address, stock counts or variation SKUs. What the plan does not have is left out and said ( left ), so
		 * Create never refuses it. Without $options ( Your usual ) no variation set or modifier comes along; stock_auto then says
		 * the product counted stock per variation, so the page counts it that way once variations are added.
		 *
		 * @since 6.0.7
		 * @param int       $product_id Product.
		 * @param bool|null $pro        Whether Pro is on ( null = this store's plan ).
		 * @param bool      $options    Whether its variation sets and modifiers come along.
		 * @return array|null Setup, as the page's state reads it; null for no such product ( or a draft ).
		 */
		public static function product_setup( $product_id, $pro = null, $options = true ) {
			global $wpdb;
			$product_id = (int) $product_id;
			$row        = $product_id > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d' . self::not_drafts(), $product_id ) ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL.
			if ( ! $row ) {
				return null;
			}
			$plan   = self::plan();
			$pro    = null === $pro ? (bool) $plan['pro'] : (bool) $pro;
			$limit  = $pro ? 5 : (int) $plan['limit'];
			$id     = self::row_kind( $row );
			$kind   = self::kind( $id );
			$label  = isset( $row->product_kind_label ) ? self::stored_words( $row->product_kind_label ) : '';
			$base   = isset( $kind['base'] ) ? (string) $kind['base'] : '';
			$ships  = '' === $base && ! empty( $row->is_shippable );
			$dl     = '' === $base && ! empty( $row->is_download );
			$bills  = '' === $base && ! empty( $row->is_subscription_item );
			$period = strtoupper( (string) ( isset( $row->subscription_bill_period ) ? $row->subscription_bill_period : 'M' ) );
			$length = max( 1, (int) ( isset( $row->subscription_bill_length ) ? $row->subscription_bill_length : 1 ) );
			$pay    = $bills ? ( 'Y' === $period ? 'year' : 'month' ) : 'once';
			$opened = ( '' === $base && class_exists( 'wp_easycart_page_access' ) && method_exists( 'wp_easycart_page_access', 'pages_opened_by' ) ) ? wp_easycart_page_access::pages_opened_by( array( $product_id ) ) : array();
			$access = '' === $base && ( ! empty( $kind['access'] ) || ! empty( $opened ) );
			$left   = array();
			$notes  = array();
			if ( $bills && ( $length > 1 || ! in_array( $period, array( 'M', 'Y' ), true ) ) ) {
				$every = function_exists( 'wp_easycart_subscription_period_text' ) ? trim( (string) wp_easycart_subscription_period_text( $length, $period ), '/ ' ) : $length . ' ' . $period;
				/* translators: %s: how often a subscription bills, such as 2 weeks. */
				$notes[] = sprintf( __( 'It bills every %s; this one starts monthly. Change how often it bills in the product editor after.', 'wp-easycart' ), $every );
			}

			/* The plan: what Pro has is left out and said. */
			if ( ! $pro ) {
				if ( '' !== $base ) {
					$left[] = (string) $kind['name'];
				}
				if ( $dl ) {
					$left[] = __( 'The download', 'wp-easycart' );
					$dl     = false;
				}
				if ( $bills ) {
					$left[] = 'year' === $pay ? __( 'Billing every year', 'wp-easycart' ) : __( 'Billing every month', 'wp-easycart' );
					$bills  = false;
					$pay    = 'once';
				}
				if ( '' !== $base || ! empty( $kind['dl'] ) || ! empty( $kind['bills'] ) ) {
					$id    = $ships ? 'x-ships' : ( $access ? 'x-access' : 'x-service' );
					$kind  = self::kind( $id );
					$base  = '';
					$label = '';
				}
			}

			/* Variation sets: shared ones reused as they are, the product's own copied as new lists of its own. */
			$owned = class_exists( 'wp_easycart_product_writer' ) && wp_easycart_product_writer::ready();
			$opts  = array();
			$named = array();
			$saved = array();
			if ( $options && $owned && '' === $base ) {
				for ( $slot = 1; $slot <= 5; $slot++ ) {
					$option_id = isset( $row->{'option_id_' . $slot} ) ? (int) $row->{'option_id_' . $slot} : 0;
					$option    = $option_id > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT option_id, option_name, option_type, owner_product_id FROM ec_option WHERE option_id = %d', $option_id ) ) : null;
					if ( ! $option || ! in_array( (string) $option->option_type, array( 'basic-combo', 'basic-swatch' ), true ) ) {
						continue;
					}
					if ( (int) $option->owner_product_id === $product_id ) {
						$vals = array();
						foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT optionitem_name, optionitem_icon, optionitem_price FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order ASC, optionitem_id ASC LIMIT 100', $option_id ) ) as $item ) {
							$value = self::stored_words( $item->optionitem_name );
							$icon  = (string) $item->optionitem_icon;
							if ( '' !== $value ) {
								$vals[] = array(
									'n' => $value,
									'c' => preg_match( '/^#[0-9a-f]{3,8}$/i', $icon ) ? $icon : '',
									'p' => (float) $item->optionitem_price > 0 ? round( (float) $item->optionitem_price, 2 ) : 0,
								);
							}
						}
						$name = self::stored_words( $option->option_name );
						if ( '' !== $name && $vals ) {
							$opts[]  = array(
								'name'  => $name,
								'style' => 'basic-swatch' === (string) $option->option_type ? 'swatches' : 'dropdown',
								'vals'  => $vals,
							);
							$named[] = self::plain( $option->option_name );
						}
					} elseif ( wp_easycart_product_writer::shared_variation_set( $option_id ) ) {
						$opts[]  = array( 'set' => $option_id );
						$named[] = self::plain( $option->option_name );
						$saved[] = $option_id;
					}
				}
				if ( count( $opts ) > $limit ) {
					$extra = array_slice( $named, $limit );
					$opts  = array_slice( $opts, 0, $limit );
					$kept  = array();
					foreach ( $opts as $option ) {
						if ( ! empty( $option['set'] ) ) {
							$kept[] = (int) $option['set'];
						}
					}
					$saved  = $kept;
					$left[] = sprintf( /* translators: %s: variation set names. */ _n( 'The variation set %s', 'The variation sets %s', count( $extra ), 'wp-easycart' ), implode( ', ', $extra ) );
				}
			}

			/* Modifiers ( Pro ): shared ones linked, the product's own add-ons and questions copied. */
			$mods   = array();
			$addons = array();
			$inputs = array();
			$words  = array();
			if ( $options && $owned && '' === $base ) {
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT o.option_id, o.option_name, o.option_label, o.option_type, o.option_required, o.option_meta, o.owner_product_id FROM ec_option_to_product otp INNER JOIN ec_option o ON o.option_id = otp.option_id WHERE otp.product_id = %d AND o.option_type NOT IN ( 'basic-combo', 'basic-swatch' ) ORDER BY otp.option_order ASC, otp.option_to_product_id ASC", $product_id ) ) as $option ) {
					$name = self::stored_words( $option->option_name );
					$type = (string) $option->option_type;
					if ( (int) $option->owner_product_id !== $product_id ) {
						$mods[]  = (int) $option->option_id;
						$words[] = self::plain( $option->option_name );
						continue;
					}
					if ( in_array( $type, array( 'combo', 'radio', 'checkbox' ), true ) ) {
						$items = array();
						foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT optionitem_name, optionitem_price, optionitem_price_onetime FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order ASC, optionitem_id ASC LIMIT 100', (int) $option->option_id ) ) as $item ) {
							$value = self::stored_words( $item->optionitem_name );
							if ( '' !== $value ) {
								$items[] = array(
									'name'    => $value,
									'price'   => max( 0, round( (float) $item->optionitem_price, 2 ) ),
									'onetime' => max( 0, round( (float) $item->optionitem_price_onetime, 2 ) ),
								);
							}
						}
						if ( '' !== $name && $items ) {
							$addons[] = array(
								'name'     => $name,
								'type'     => $type,
								'required' => empty( $option->option_required ) ? 0 : 1,
								'items'    => $items,
							);
							$words[]  = self::plain( $option->option_name );
						}
					} elseif ( in_array( $type, array( 'text', 'textarea', 'date', 'file' ), true ) ) {
						$meta     = maybe_unserialize( (string) $option->option_meta );
						$asked    = self::stored_words( $option->option_label );
						$inputs[] = array(
							'type'     => $type,
							'label'    => '' !== $asked ? $asked : $name,
							'max'      => is_array( $meta ) && ! empty( $meta['max_length'] ) ? (int) $meta['max_length'] : 0,
							'required' => empty( $option->option_required ) ? 0 : 1,
						);
						$words[]  = '' !== $asked ? self::plain( $option->option_label ) : self::plain( $option->option_name );
					} elseif ( '' !== $name ) {
						/* translators: %s: a modifier's name. */
						$notes[] = sprintf( __( 'Its own modifier “%s” can’t be copied here. Add it in the product editor after.', 'wp-easycart' ), self::plain( $option->option_name ) );
					}
				}
				if ( $mods ) {
					$sets = self::saved_sets( $mods );
					$mods = array_values( array_intersect( $mods, array_map( 'intval', wp_list_pluck( $sets['modifiers'], 'id' ) ) ) );
				}
				if ( ! $pro && ( $mods || $addons || $inputs ) ) {
					/* translators: %s: modifier names. */
					$left[] = sprintf( __( 'Modifiers: %s', 'wp-easycart' ), implode( ', ', array_filter( $words ) ) );
					$mods   = array();
					$addons = array();
					$inputs = array();
				}
			}

			/* Stock: how it is counted, never the counts. */
			$stock = ! empty( $row->use_optionitem_quantity_tracking ) ? 'variant' : ( ! empty( $row->show_stock_quantity ) ? 'total' : 'none' );
			$auto  = ! $options && $pro && 'variant' === $stock;
			if ( 'variant' === $stock && ( ! $pro || ! $opts ) ) {
				if ( ! $pro && $options ) {
					$left[] = __( 'Stock per variation', 'wp-easycart' ); /* without its variations ( Your usual ) there is nothing to count per variation */
				}
				$stock = 'total';
			}

			$categories = self::category_rows( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT c.category_id, c.category_name, c.parent_id, ( SELECT COUNT(*) FROM ec_categoryitem x WHERE x.category_id = c.category_id ) AS uses FROM ec_categoryitem ci INNER JOIN ec_category c ON c.category_id = ci.category_id WHERE ci.product_id = %d ORDER BY ci.categoryitem_id ASC LIMIT 20', $product_id ) ) );
			$brand      = null;
			if ( ! empty( $row->manufacturer_id ) ) {
				$maker = self::plain( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ec_manufacturer WHERE manufacturer_id = %d', (int) $row->manufacturer_id ) ) );
				if ( '' !== $maker ) {
					$brand = array(
						'id'   => (int) $row->manufacturer_id,
						'name' => $maker,
					);
				}
			}
			$size = array();
			foreach ( array( 'length', 'width', 'height' ) as $key ) {
				$size[ $key ] = isset( $row->$key ) ? (float) $row->$key : 0.0;
			}
			$sized   = $ships && max( $size ) > 0 && ! ( 1.0 === $size['length'] && 1.0 === $size['width'] && 1.0 === $size['height'] ); /* 1 × 1 × 1 is the column's default, no size */
			$price   = round( (float) $row->price, 2 );
			$columns = get_object_vars( $row ); /* TIC is the column's name */

			$out = array(
				'id'         => $product_id,
				'title'      => self::plain( $row->title ),
				'kind'       => (string) $id,
				'label'      => $label,
				'ships'      => $ships,
				'dl'         => $dl,
				'access'     => $access,
				'bills'      => $bills,
				'pay'        => $pay,
				'trial'      => $bills && ! empty( $row->trial_period_days ) ? (string) (int) $row->trial_period_days : '',
				'price'      => $price > 0 ? number_format( $price, 2, '.', '' ) : '',
				'phrase'     => 'seasonal' === $base && ! empty( $row->catalog_mode_phrase ) ? self::stored_words( $row->catalog_mode_phrase ) : '',
				'opts'       => $opts,
				'mods'       => $mods,
				'addons'     => $addons,
				'inputs'     => $inputs,
				'saved'      => self::saved_sets( array_merge( $saved, $mods ) ),
				'cats'       => $categories,
				'brand'      => $brand,
				'taxable'    => ! empty( $row->is_taxable ),
				'vat'        => ! isset( $row->vat_rate ) || (float) $row->vat_rate > 0,
				'tax_class'  => isset( $row->tax_class ) && class_exists( 'wp_easycart_tax_classes' ) ? (string) wp_easycart_tax_classes::clean( (string) $row->tax_class ) : 'standard',
				'tic'        => isset( $columns['TIC'] ) ? substr( preg_replace( '/[^A-Za-z0-9]/', '', (string) $columns['TIC'] ), 0, 128 ) : '',
				'weight'     => $ships && isset( $row->weight ) && (float) $row->weight > 0 ? (string) (float) $row->weight : '',
				'length'     => $sized && $size['length'] > 0 ? (string) $size['length'] : '',
				'width'      => $sized && $size['width'] > 0 ? (string) $size['width'] : '',
				'height'     => $sized && $size['height'] > 0 ? (string) $size['height'] : '',
				'own'        => $ships && ! empty( $row->ships_separately ) && isset( $row->package_id ) && -1 === (int) $row->package_id,
				'stock'      => $stock,
				'stock_auto' => $auto,
				'store'      => ! isset( $row->show_on_startup ) || ! empty( $row->show_on_startup ),
				'reviews'    => ! empty( $row->use_customer_reviews ),
				'left'       => $left,
				'notes'      => $notes,
			);
			return apply_filters( 'wp_easycart_product_builder_setup', $out, $row, $pro );
		}

		/* ---- The page ---- */

		/**
		 * Assets, on the builder page only.
		 */
		public static function enqueue() {
			if ( ! self::is_screen() || ! self::can() ) {
				return;
			}
			if ( function_exists( 'wp_enqueue_media' ) ) {
				wp_enqueue_media();
			}
			/* The option set builder ( the slideout every product screen uses ) makes new variation sets and modifiers from the versions step. */
			if ( function_exists( 'wp_easycart_admin' ) && method_exists( wp_easycart_admin(), 'enqueue_option_set_slideout_assets' ) ) {
				wp_easycart_admin()->enqueue_option_set_slideout_assets();
			}
			wp_enqueue_style( 'wp_easycart_product_builder_v2_css', plugins_url( 'wp-easycart/admin/css/product-builder-v2.css', EC_PLUGIN_DIRECTORY ), array(), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_product_builder_v2_js', plugins_url( 'wp-easycart/admin/js/product-builder-v2.js', EC_PLUGIN_DIRECTORY ), array( 'jquery' ), EC_CURRENT_VERSION, true );
			wp_localize_script( 'wp_easycart_product_builder_v2_js', 'wpecBuilder', self::data() );
		}

		/**
		 * The page: a frame the script fills.
		 */
		public static function render() {
			if ( ! self::can() ) {
				echo '<div class="ecv2-wrap"><p>' . esc_html__( 'You do not have permission to add products.', 'wp-easycart' ) . '</p></div>';
				return;
			}
			$text = self::text();
			echo '<div class="ecv2-wrap ecpb" id="ecpb">';
			// The head as the V6 admin draws its pages ( 6.0.7 review, Matt: the top looked plain ): a card with the page's icon, then the
			// progress and a tracker of the steps, which the script fills in.
			echo '<header class="ecpb-head"><div class="ecpb-head-top"><span class="ecpb-head-ico" aria-hidden="true"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5"/><path d="M12 13v8"/><path d="M16.5 5.5 7.5 10.5"/></svg></span>';
			echo '<div class="ecpb-head-t"><nav class="ecpb-crumb" aria-label="' . esc_attr__( 'Breadcrumb', 'wp-easycart' ) . '"><a href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-products&subpage=products' ) ) . '">' . esc_html( $text['crumb'] ) . '</a> <span aria-hidden="true">›</span> <span>' . esc_html( $text['title'] ) . '</span></nav>';
			echo '<h1>' . esc_html( $text['title'] ) . '</h1><p class="ecpb-intro" id="ecpb_intro">' . esc_html( $text['intro'] ) . '</p></div>';
			echo '<div class="ecpb-progress" id="ecpb_progress" aria-live="polite"></div></div>';
			echo '<nav class="ecpb-track" id="ecpb_track" aria-label="' . esc_attr__( 'Steps', 'wp-easycart' ) . '" hidden></nav></header>';
			echo '<div id="ecpb_app" class="ecpb-app" aria-live="off"><p class="ecpb-loading">' . esc_html__( 'Loading…', 'wp-easycart' ) . '</p></div>';
			echo '<noscript><p>' . esc_html__( 'The product builder needs JavaScript.', 'wp-easycart' ) . '</p></noscript>';
			/* the product editor's gallery ( 6.0.9, the product media plan's PR 3 ): the script moves it into the name step */
			if ( class_exists( 'wp_easycart_admin_product_media' ) && method_exists( 'wp_easycart_admin_product_media', 'print_builder' ) ) {
				wp_easycart_admin_product_media::print_builder();
			}
			echo '</div>';
			if ( function_exists( 'wp_easycart_admin' ) && method_exists( wp_easycart_admin(), 'load_new_slideout' ) ) {
				wp_easycart_admin()->load_new_slideout( 'optionset' );
			}
		}

		/* ---- Requests ---- */

		/**
		 * AJAX ecv2_product_builder: do = create | pages | set | sets | cats | taxcodes | describe | names | products | from.
		 */
		public static function ajax() {
			if ( ! ecv2_product_builder_guard() ) {
				wp_send_json_error( array( 'message' => __( 'This page has expired. Reload it and try again.', 'wp-easycart' ) ), 403 );
			}
			$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ecv2_product_builder_guard() checked the nonce.
			if ( 'pages' === $do ) {
				$q = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- as above.
				wp_send_json_success( array( 'pages' => self::pages( $q ) ) );
			}
			if ( 'set' === $do ) {
				/* An option set the option set builder just made ( ecosv2:created ), as the step lists it. */
				$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- as above.
				wp_send_json_success( self::saved_sets( array( $id ) ) );
			}
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_product_builder_guard() checked the nonce.
			if ( 'sets' === $do ) {
				$kind = isset( $_POST['kind'] ) && 'modifiers' === $_POST['kind'] ? 'modifiers' : 'versions';
				wp_send_json_success( self::find_sets( $kind, isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '' ) );
			}
			if ( 'cats' === $do ) {
				wp_send_json_success( array( 'cats' => self::find_categories( isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '' ) ) );
			}
			if ( 'taxcodes' === $do ) {
				wp_send_json_success(
					array(
						'codes' => self::tax_codes(
							isset( $_POST['q'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['q'] ) ) ) : '',
							isset( $_POST['name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['name'] ) ) ) : ''
						),
					)
				);
			}
			if ( 'describe' === $do ) {
				$facts = isset( $_POST['facts'] ) ? json_decode( (string) wp_unslash( $_POST['facts'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; describe() strips every value.
				$text  = self::describe( is_array( $facts ) ? $facts : array() );
				if ( is_wp_error( $text ) ) {
					wp_send_json_error( array( 'message' => $text->get_error_message() ) );
				}
				wp_send_json_success( array( 'text' => $text ) );
			}
			if ( 'names' === $do ) {
				wp_send_json_success(
					self::names(
						isset( $_POST['name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['name'] ) ) ) : '',
						isset( $_POST['sku'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['sku'] ) ) ) : '',
						isset( $_POST['slug'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['slug'] ) ) ) : ''
					)
				);
			}
			if ( 'products' === $do ) {
				/* Quick start: products to copy a setup from, as the seller types. */
				wp_send_json_success( array( 'products' => self::find_products( isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '' ) ) );
			}
			if ( 'from' === $do ) {
				/* Quick start: how one product is set up ( Like one of your products ). */
				$setup = self::product_setup( isset( $_POST['id'] ) ? (int) $_POST['id'] : 0 );
				if ( ! $setup ) {
					wp_send_json_error( array( 'message' => self::text()['qs_copy_failed'] ) );
				}
				wp_send_json_success( $setup );
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			if ( 'create' === $do ) {
				$raw  = isset( $_POST['product'] ) ? wp_unslash( $_POST['product'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- as above; JSON, every value is cleaned in create().
				$data = json_decode( (string) $raw, true );
				if ( ! is_array( $data ) ) {
					wp_send_json_error( array( 'message' => __( 'The product could not be created.', 'wp-easycart' ) ) );
				}
				$result = self::create( $data );
				if ( is_wp_error( $result ) ) {
					wp_send_json_error(
						array(
							'message' => $result->get_error_message(),
							'field'   => (string) $result->get_error_data(),
						)
					);
				}
				wp_send_json_success( $result );
			}
			wp_send_json_error( array( 'message' => __( 'Unknown request.', 'wp-easycart' ) ) );
		}

		/**
		 * Pages and posts that can be limited to buyers, for the members step.
		 *
		 * @param string $q Search words ( '' = the latest ).
		 * @return array list of array( id, title, type, status, own ( its rule asks for more than a product, so it is left alone ) ).
		 */
		public static function pages( $q ) {
			$types = class_exists( 'wp_easycart_page_access' ) ? wp_easycart_page_access::post_types() : array( 'page', 'post' );
			$types = array_values( array_diff( (array) $types, array( 'ec_store' ) ) );
			$args  = array(
				'post_type'      => $types,
				'post_status'    => array( 'publish', 'private', 'draft' ),
				'posts_per_page' => 12,
				'orderby'        => '' === $q ? 'modified' : 'relevance',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			);
			if ( '' !== $q ) {
				$args['s'] = $q;
			}
			$out = array();
			foreach ( get_posts( $args ) as $post ) {
				if ( ! current_user_can( 'edit_post', $post->ID ) ) {
					continue;
				}
				$type  = get_post_type_object( $post->post_type );
				$out[] = array(
					'id'     => (int) $post->ID,
					'title'  => '' !== $post->post_title ? wp_strip_all_tags( $post->post_title ) : __( '( no title )', 'wp-easycart' ),
					'type'   => $type ? (string) $type->labels->singular_name : (string) $post->post_type,
					'status' => (string) $post->post_status,
					'own'    => ! self::rule_takes_product( $post->ID ),
				);
			}
			return $out;
		}

		/**
		 * Whether a post's Limit Access rule can take a product without changing who else gets in: no rule yet, or one where any of
		 * its choices lets a visitor in. A rule that needs all of its choices ( every page set up before 6.0.5 ) would then need the
		 * product too, so it is left alone.
		 *
		 * @param int $post_id Post.
		 * @return bool
		 */
		public static function rule_takes_product( $post_id ) {
			if ( ! class_exists( 'wp_easycart_page_access' ) ) {
				return false;
			}
			$rule   = wp_easycart_page_access::rule( $post_id );
			$others = ! empty( $rule['signed_in'] ) || ! empty( $rule['roles'] ) || ! empty( $rule['users'] );
			if ( 'all' === $rule['match'] && ( $others || ! empty( $rule['products'] ) ) && ! empty( $rule['on'] ) ) {
				return false;
			}
			return true;
		}

		/* ---- Create ---- */

		/**
		 * Make the product.
		 *
		 * @param array $in What the page sent ( see the script's payload() ).
		 * @return array|WP_Error product_id, redirect, title, pages ( limited ), skipped ( pages left alone ).
		 */
		public static function create( $in ) {
			global $wpdb;
			$kind = self::kind( isset( $in['kind'] ) ? (string) $in['kind'] : '' );
			if ( ! $kind ) {
				return new WP_Error( 'wp_easycart_builder_kind', __( 'Say what you’re selling first.', 'wp-easycart' ), 'kind' );
			}
			if ( ! empty( $kind['coming'] ) ) {
				return new WP_Error( 'wp_easycart_builder_kind', wp_strip_all_tags( self::text()['coming_pod'] ), 'kind' );
			}
			$base  = isset( $kind['base'] ) ? (string) $kind['base'] : '';
			$flag  = function ( $key ) use ( $in ) {
				return ! empty( $in[ $key ] );
			};
			$ships = '' === $base ? $flag( 'ships' ) : false;
			$dl    = '' === $base ? $flag( 'dl' ) : false;
			$acc   = '' === $base ? $flag( 'access' ) : false;
			$pay   = ( isset( $in['pay'] ) && in_array( $in['pay'], array( 'once', 'month', 'year' ), true ) ) ? (string) $in['pay'] : 'once';
			$bills = '' === $base ? ( $acc ? 'once' !== $pay : $flag( 'bills' ) ) : false;
			if ( $bills && 'once' === $pay ) {
				$pay = 'month';
			}

			/* Plans: what needs Pro is refused here as the page shows it. */
			$plan    = self::plan();
			$options = self::clean_options( isset( $in['opts'] ) ? $in['opts'] : array() );
			$inputs  = self::clean_inputs( isset( $in['inputs'] ) ? $in['inputs'] : array() );
			$mods    = self::clean_modifiers( isset( $in['mods'] ) ? $in['mods'] : array() );
			$addons  = self::clean_addons( isset( $in['addons'] ) ? $in['addons'] : array() ); /* 6.0.7: add-ons made for the product ( AI assistants ) */
			$stock   = ( isset( $in['stock'] ) && in_array( $in['stock'], array( 'none', 'total', 'variant' ), true ) ) ? (string) $in['stock'] : 'none';
			$images  = array();
			foreach ( array_merge( (array) ( isset( $in['images'] ) ? $in['images'] : array() ), array( isset( $in['image'] ) ? $in['image'] : 0 ) ) as $attachment_id ) {
				$attachment_id = (int) $attachment_id;
				if ( $attachment_id > 0 && ! in_array( $attachment_id, $images, true ) && wp_attachment_is_image( $attachment_id ) ) {
					$images[] = $attachment_id;
				}
			}
			$images = array_slice( $images, 0, 50 );
			/* 6.0.9 ( the product media plan's PR 3 ): the page's photos are the product editor's gallery, sent as it saves them
			   ( tokens, alt text, focus points ) and written by its own save once the product exists */
			$media = isset( $in['media'] ) && is_array( $in['media'] ) && class_exists( 'wp_easycart_admin_product_media' ) ? $in['media'] : null;
			if ( null !== $media ) {
				$images = array();
				$shown  = array_filter( array_map( 'strval', isset( $media['tokens'] ) ? (array) $media['tokens'] : array() ) );
			} else {
				$shown = $images;
			}
			$vimg = self::clean_value_images( isset( $in['vimg'] ) ? $in['vimg'] : array() );
			$vrows  = isset( $in['vrows'] ) ? (array) $in['vrows'] : array();
			if ( ! $vrows && ! empty( $in['vqty'] ) ) {
				$vrows = (array) $in['vqty']; /* the first 6.0.7 builder posted only counts */
			}
			$limit = self::image_limit();
			$needs = $dl || $bills || '' !== $base || $inputs || $mods || $addons || count( $options ) > $plan['limit'] || 'variant' === $stock || ( $limit && count( $shown ) > $limit ) || $vimg || self::variant_rows_used( $vrows );
			if ( $needs && ! $plan['pro'] ) {
				/* The refusal names what needs Pro: the kind, else the first feature asked for. */
				$text = self::text();
				$what = sprintf( $text['selling'], self::kind_name( $kind, $in ) );
				if ( ! ( $dl || $bills || '' !== $base ) ) {
					if ( $limit && count( $shown ) > $limit ) {
						$what = sprintf( $text['photo_more_than'], $limit );
					} elseif ( $vimg ) {
						$what = $text['photo_each_lock'];
					} elseif ( self::variant_rows_used( $vrows ) || 'variant' === $stock ) {
						$what = $text['vt_lock'];
					} elseif ( count( $options ) > $plan['limit'] ) {
						$what = $text['opt_third'];
					} elseif ( $mods || $addons ) {
						$what = $text['mods_lock'];
					} elseif ( $inputs ) {
						$what = $text['inputs_lock'];
					}
				}
				return new WP_Error( 'wp_easycart_builder_plan', sprintf( $text['lock'], $what, $plan['plan'] ), 'kind' );
			}
			/* 6.0.8: a booking product, while bookings are on; a kind that is only a booking needs them. */
			$booking = isset( $in['booking'] ) ? self::clean_booking( $in['booking'], $kind ) : null;
			if ( ! self::bookings()['on'] ) {
				$booking = null; /* an appointment, a class or tickets sell as they did before 6.0.8 */
				if ( ! empty( $kind['book_only'] ) ) {
					$text = self::text();
					return new WP_Error( 'wp_easycart_builder_plan', 'off' === self::bookings()['state'] ? $text['book_need_on'] : ( 'update' === self::bookings()['state'] ? $text['book_update'] : sprintf( $text['lock'], sprintf( $text['selling'], self::kind_name( $kind, $in ) ), $plan['plan'] ) ), 'kind' );
				}
			} elseif ( ! empty( $kind['book_only'] ) && ! $booking ) {
				$booking = self::clean_booking( array(), $kind );
			}
			if ( $booking ) {
				$stock  = 'none'; /* places come from the booking settings */
				$inputs = array(); /* the day and time come from the calendar, not a box to type in */
			}
			if ( count( $options ) > 5 ) {
				$options = array_slice( $options, 0, 5 );
			}

			$name = isset( $in['name'] ) ? trim( sanitize_text_field( (string) $in['name'] ) ) : '';
			if ( '' === $name ) {
				return new WP_Error( 'wp_easycart_builder_name', __( 'Give the product a name.', 'wp-easycart' ), 'name' );
			}
			$money = function ( $value ) {
				$value = str_replace( ',', '.', preg_replace( '/[^0-9.,\-]/', '', (string) $value ) );
				return max( 0, (float) $value );
			};
			$price = $money( isset( $in['price'] ) ? $in['price'] : 0 );
			if ( ! empty( $kind['free'] ) ) {
				$price = 0;
			}
			$amounts = array();
			if ( 'giftcard' === $base ) {
				foreach ( (array) ( isset( $in['amounts'] ) ? $in['amounts'] : array() ) as $amount ) {
					$amount = $money( $amount );
					if ( $amount > 0 ) {
						$amounts[ (string) $amount ] = $amount;
					}
				}
				sort( $amounts, SORT_NUMERIC );
				$amounts = array_slice( array_values( $amounts ), 0, 12 );
				if ( ! $amounts ) {
					return new WP_Error( 'wp_easycart_builder_amounts', __( 'Add at least one amount.', 'wp-easycart' ), 'amounts' );
				}
				$price = $amounts[0];
			}
			if ( 'donation' === $base ) {
				$price = $money( isset( $in['min'] ) ? $in['min'] : 0 );
			}

			$row = array(
				'product_id'        => 0,
				'title'             => $name,
				'price'             => $price,
				'list_price'        => $money( isset( $in['compare'] ) ? $in['compare'] : 0 ),
				'is_shippable'      => $ships ? 1 : 0,
				'is_taxable'        => ! isset( $in['taxable'] ) || ! empty( $in['taxable'] ) ? 1 : 0,
				'activate_in_store' => ! isset( $in['active'] ) || ! empty( $in['active'] ) ? 1 : 0,
				'extra'             => array(
					'show_on_startup' => ! isset( $in['store'] ) || ! empty( $in['store'] ) ? 1 : 0,
				),
			);
			if ( isset( $in['sku'] ) && '' !== trim( (string) $in['sku'] ) ) {
				$row['model_number'] = (string) $in['sku'];
			}
			/* 6.0.7: the brand, by id or by name ( found in any case, else made; AI assistants ). */
			if ( ! empty( $in['brand_id'] ) && $wpdb->get_var( $wpdb->prepare( 'SELECT manufacturer_id FROM ec_manufacturer WHERE manufacturer_id = %d', (int) $in['brand_id'] ) ) ) {
				$row['manufacturer_id'] = (int) $in['brand_id'];
			} elseif ( isset( $in['brand'] ) && '' !== trim( (string) $in['brand'] ) ) {
				$brand = wp_easycart_product_writer::manufacturer( (string) $in['brand'] );
				if ( ! is_wp_error( $brand ) ) {
					$row['manufacturer_id'] = (int) $brand;
				}
			}
			$description = self::description_html( isset( $in['desc'] ) ? sanitize_textarea_field( (string) $in['desc'] ) : '' );
			if ( '' !== $description ) {
				$row['description'] = $description; /* the writer cleans it as the product editor saves it */
			}
			if ( isset( $in['reviews'] ) ) {
				$row['extra']['use_customer_reviews'] = empty( $in['reviews'] ) ? 0 : 1;
			}
			if ( $limit && $images ) {
				/* The free plan's image slots ( image1, image2 ) hold addresses, as the product editor's Media panel saves them. */
				foreach ( array_slice( $images, 0, $limit ) as $at => $attachment_id ) {
					$url = wp_get_attachment_url( $attachment_id );
					if ( $url ) {
						$row['extra'][ 'image' . ( $at + 1 ) ] = esc_url_raw( $url );
					}
				}
			}
			if ( isset( $in['slug'] ) && '' !== sanitize_title( (string) $in['slug'] ) ) {
				$row['post_slug'] = sanitize_title( (string) $in['slug'] ); /* the page address the seller edited ( WordPress keeps it unique ) */
			}
			if ( $ships ) {
				foreach ( array( 'weight', 'length', 'width', 'height' ) as $key ) {
					if ( isset( $in[ $key ] ) && '' !== (string) $in[ $key ] ) {
						$row[ $key ] = $money( $in[ $key ] );
					}
				}
				if ( ! empty( $in['own'] ) ) {
					$row['extra']['ships_separately'] = 1;
					$row['extra']['package_id']       = -1;
				}
			}

			/* Stock: a total, or one count for each variation ( Pro ). */
			if ( 'total' === $stock ) {
				$row['show_stock_quantity'] = 1;
				$row['stock_quantity']      = max( 0, (int) ( isset( $in['qty'] ) ? $in['qty'] : 0 ) );
			} elseif ( 'variant' === $stock && $options ) {
				$row['use_optionitem_quantity_tracking'] = 1;
			} else {
				/* Not counted: said, since ec_product.show_stock_quantity defaults to 1, which with no stock read as sold out. */
				$row['show_stock_quantity'] = 0;
			}

			/* What each kind adds. */
			if ( $dl ) {
				$row['extra']['is_download'] = 1;
				$file                        = isset( $in['file'] ) ? esc_url_raw( (string) $in['file'] ) : '';
				if ( '' !== $file ) {
					$row['extra']['download_file_name'] = $file;
				}
				$row['extra']['maximum_downloads_allowed']  = max( 0, (int) ( isset( $in['downloads'] ) ? $in['downloads'] : 0 ) );
				$row['extra']['download_timelimit_seconds'] = max( 0, (int) ( isset( $in['days'] ) ? $in['days'] : 0 ) ) * DAY_IN_SECONDS;
			}
			if ( $bills ) {
				$row['extra']['is_subscription_item']            = 1;
				$row['extra']['subscription_bill_length']        = 1;
				$row['extra']['subscription_bill_period']        = 'year' === $pay ? 'Y' : 'M';
				$row['extra']['trial_period_days']               = max( 0, min( 730, (int) ( isset( $in['trial'] ) ? $in['trial'] : 0 ) ) );
				$row['extra']['subscription_shipping_recurring'] = $ships ? 1 : 0;
			}
			if ( $booking ) {
				$row['is_shippable']             = 0;
				$row['extra']['is_booking_type'] = 1;
				/* D12: leisure, stays, rentals, catering and events on a set date ( EU Art. 16(l) ), while Settings › Bookings says so ( PR 4d ). */
				if ( ! empty( $kind['exempt'] ) && ( ! method_exists( 'wp_easycart_bookings', 'eu_exempt_default' ) || wp_easycart_bookings::eu_exempt_default() ) ) {
					$row['extra']['no_withdrawal'] = 1;
				}
			}
			$when  = isset( $in['when'] ) ? trim( sanitize_text_field( (string) $in['when'] ) ) : '';
			$where = isset( $in['where'] ) ? trim( sanitize_text_field( (string) $in['where'] ) ) : '';
			if ( ! empty( $kind['event'] ) && ( '' !== $when || '' !== $where ) ) {
				$parts                    = array_filter( array( $when, $where ) );
				$row['short_description'] = '<p>' . esc_html( implode( ' · ', $parts ) ) . '</p>';
				$lines                    = array();
				$text                     = self::text();
				if ( '' !== $when ) {
					$lines[] = $text['event_when'] . ': ' . $when;
				}
				if ( '' !== $where ) {
					$lines[] = $text['event_where'] . ': ' . $where;
				}
				$row['extra']['order_completed_email_note'] = implode( "\n", $lines );
			}
			if ( ! empty( $kind['custom'] ) && isset( $in['weeks'] ) && (int) $in['weeks'] > 0 ) {
				/* translators: %d: weeks. */
				$row['short_description'] = '<p>' . esc_html( sprintf( _n( 'Made to order: ships in %d week.', 'Made to order: ships in %d weeks.', (int) $in['weeks'], 'wp-easycart' ), (int) $in['weeks'] ) ) . '</p>';
			}
			if ( ! empty( $kind['release'] ) ) {
				$row['extra']['allow_backorders'] = 1;
				$from                             = isset( $in['release'] ) ? trim( sanitize_text_field( (string) $in['release'] ) ) : '';
				if ( '' !== $from ) {
					$row['extra']['backorder_fill_date'] = $from;
				}
				if ( 'variant' !== $stock ) {
					$row['show_stock_quantity'] = 1;
					$row['stock_quantity']      = 'total' === $stock ? $row['stock_quantity'] : 0;
				}
			}
			$base_flags = array(
				'giftcard'   => 'is_giftcard',
				'donation'   => 'is_donation',
				'inquiry'    => 'inquiry_mode',
				'seasonal'   => 'catalog_mode',
				'preorder'   => 'is_preorder_type',
				'restaurant' => 'is_restaurant_type',
			);
			if ( isset( $base_flags[ $base ] ) ) {
				$row['extra'][ $base_flags[ $base ] ] = 1;
				$row['is_shippable']                  = 0;
			}
			if ( 'seasonal' === $base ) {
				$phrase                              = isset( $in['phrase'] ) ? trim( sanitize_text_field( (string) $in['phrase'] ) ) : '';
				$row['extra']['catalog_mode_phrase'] = '' !== $phrase ? $phrase : self::text()['season_eg'];
			}

			/* Tax: the store's way decides what the page asked. */
			if ( isset( $in['tax_class'] ) && class_exists( 'wp_easycart_tax_classes' ) && wp_easycart_tax_classes::ready() ) {
				$row['extra']['tax_class'] = wp_easycart_tax_classes::clean( (string) $in['tax_class'] );
			}
			if ( isset( $in['vat'] ) ) {
				$row['extra']['vat_rate'] = empty( $in['vat'] ) ? 0 : 1;
			}
			if ( isset( $in['tic'] ) && '' !== trim( (string) $in['tic'] ) ) {
				$row['extra']['TIC'] = substr( preg_replace( '/[^A-Za-z0-9]/', '', (string) $in['tic'] ), 0, 128 );
			}

			/* The kind ( D19 ). */
			if ( self::ready() ) {
				$row['extra']['product_kind']       = substr( (string) $kind['id'], 0, 40 );
				$label                              = isset( $in['label'] ) ? trim( sanitize_text_field( (string) $in['label'] ) ) : '';
				$row['extra']['product_kind_label'] = function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 100 ) : substr( $label, 0, 100 );
			}

			$product_id = wp_easycart_product_writer::save( $row );
			if ( is_wp_error( $product_id ) ) {
				$code = $product_id->get_error_code();
				return new WP_Error( $code, $product_id->get_error_message(), false !== strpos( $code, 'model_number' ) ? 'sku' : 'name' );
			}

			/* Versions: the product's own option sets, then its variations. */
			$sets = array();
			if ( 'giftcard' === $base && count( $amounts ) > 1 ) {
				$items = array();
				foreach ( $amounts as $amount ) {
					$items[] = array(
						'key'   => (string) $amount,
						'name'  => wp_strip_all_tags( function_exists( 'wp_easycart_admin_money_text' ) ? wp_easycart_admin_money_text( $amount ) : (string) $amount ),
						'price' => 0, /* 6.0.7: each amount is a variation with its own price ( gift_card_prices() ), so the list reads "$50.00", not "$50.00 ( +$25.00 )" */
					);
				}
				$sets[] = array(
					'name'  => self::text()['gc_title'],
					'label' => self::text()['gc_title'],
					'type'  => 'basic-combo',
					'items' => $items,
				);
			}
			foreach ( $options as $option ) {
				if ( ! empty( $option['set'] ) ) {
					$sets[] = array( 'option_id' => (int) $option['set'] ); /* one of the store's saved option sets, as it is */
					continue;
				}
				$items = array();
				foreach ( $option['vals'] as $val ) {
					$items[] = array(
						'key'    => $val['n'],
						'name'   => $val['n'],
						'swatch' => 'swatches' === $option['style'] && '' !== $val['c'] ? $val['c'] : null,
						'price'  => isset( $val['p'] ) ? (float) $val['p'] : 0,
					);
				}
				$sets[] = array(
					'name'  => $option['name'],
					'label' => $option['name'],
					'type'  => 'swatches' === $option['style'] ? 'basic-swatch' : 'basic-combo',
					'items' => $items,
				);
			}
			$problems = array();
			if ( $sets ) {
				$saved = wp_easycart_product_writer::save_options( $product_id, array_slice( $sets, 0, 5 ) );
				if ( is_wp_error( $saved ) ) {
					$problems[] = $saved->get_error_message();
				} else {
					if ( 'giftcard' === $base && count( $amounts ) > 1 && ! empty( $saved['items'][1] ) ) {
						self::gift_card_prices( $product_id, $saved['items'][1], $amounts );
					}
					if ( $vrows && $plan['pro'] ) {
						self::variant_rows( $product_id, $vrows, $stock );
					}
				}
			}
			foreach ( $inputs as $input ) {
				$made = wp_easycart_product_writer::add_owned_input( $product_id, $input );
				if ( is_wp_error( $made ) ) {
					$problems[] = $made->get_error_message();
				}
			}
			$linked_once = array();
			foreach ( $mods as $mod ) {
				$linked = wp_easycart_product_writer::attach_modifier( $product_id, $mod, isset( $linked_once[ $mod ] ) );
				if ( is_wp_error( $linked ) ) {
					$problems[] = $linked->get_error_message();
				} else {
					$linked_once[ $mod ] = true;
				}
			}
			foreach ( $addons as $addon ) {
				$made = wp_easycart_product_writer::add_owned_modifier( $product_id, $addon );
				if ( is_wp_error( $made ) ) {
					$problems[] = $made->get_error_message();
				} elseif ( ! empty( $addon['share'] ) ) {
					wp_easycart_product_writer::share_set( $made, $product_id );
				}
			}

			/* Photos ( Pro: a gallery, and photos for each choice of the first option ) and categories. */
			if ( ! $limit && ( $images || $vimg ) ) {
				$by_item = $vimg ? self::value_images( $product_id, $vimg ) : null;
				wp_easycart_product_writer::set_images( $product_id, $images, $by_item ? $by_item : null );
			}
			/* the page's gallery ( PR 3 ): saved as the product editor saves it, after photos for each choice ( it leaves them as they are ) */
			if ( null !== $media && ( ! empty( $media['tokens'] ) || ! empty( $media['alts'] ) || ! empty( $media['focus'] ) ) ) {
				$saved = wp_easycart_admin_product_media::save( $product_id, array_intersect_key( $media, array_flip( array( 'tokens', 'alts', 'focus' ) ) ) );
				if ( is_wp_error( $saved ) ) {
					$problems[] = $saved->get_error_message();
				}
			}
			$categories = array_filter( array_map( 'intval', (array) ( isset( $in['cats'] ) ? $in['cats'] : array() ) ) );
			foreach ( array_slice( (array) ( isset( $in['new_cats'] ) ? $in['new_cats'] : array() ), 0, 10 ) as $new_name ) {
				$new_name = trim( sanitize_text_field( (string) $new_name ) );
				if ( '' === $new_name ) {
					continue;
				}
				$category_id = wp_easycart_product_writer::category( $new_name );
				if ( ! is_wp_error( $category_id ) && $category_id ) {
					$categories[] = (int) $category_id;
				}
			}
			if ( $categories ) {
				wp_easycart_product_writer::set_categories( $product_id, array_values( array_unique( $categories ) ) );
			}

			/* Members-only pages: a Limit Access rule naming the product on each. */
			$limited = array();
			$skipped = array();
			if ( $acc && class_exists( 'wp_easycart_page_access' ) ) {
				foreach ( array_slice( array_filter( array_map( 'intval', (array) ( isset( $in['pages'] ) ? $in['pages'] : array() ) ) ), 0, 50 ) as $post_id ) {
					if ( ! current_user_can( 'edit_post', $post_id ) || ! get_post( $post_id ) ) {
						continue;
					}
					if ( ! self::rule_takes_product( $post_id ) ) {
						$skipped[] = $post_id;
						continue;
					}
					self::limit_page( $post_id, $product_id );
					$limited[] = $post_id;
				}
				if ( current_user_can( 'publish_pages' ) ) {
					foreach ( array_slice( (array) ( isset( $in['new_pages'] ) ? $in['new_pages'] : array() ), 0, 20 ) as $title ) {
						$title = trim( sanitize_text_field( (string) $title ) );
						if ( '' === $title ) {
							continue;
						}
						$post_id = wp_insert_post(
							array(
								'post_type'    => 'page',
								'post_status'  => 'publish',
								'post_title'   => $title,
								'post_content' => '<!-- wp:paragraph --><p>' . esc_html__( 'Write what members get here. Only buyers can open this page.', 'wp-easycart' ) . '</p><!-- /wp:paragraph -->',
							),
							true
						);
						if ( ! is_wp_error( $post_id ) && $post_id ) {
							self::limit_page( (int) $post_id, $product_id );
							$limited[] = (int) $post_id;
						}
					}
				}
			}

			self::record_kind( (string) $kind['id'], isset( $in['how'] ) ? sanitize_key( (string) $in['how'] ) : '' );
			if ( isset( $in['start'] ) ) {
				/* The page says how it was started ( D4 ); the AI assistants' create-product sends none. */
				self::remember_start( sanitize_key( (string) $in['start'] ), isset( $in['from'] ) ? (int) $in['from'] : 0 );
			}
			if ( $booking ) {
				/**
				 * A booking product was made in the product builder: WP EasyCart PRO writes its booking settings.
				 *
				 * @since 6.0.8
				 * @param int   $product_id Product.
				 * @param array $booking    clean_booking()'s answer.
				 * @param array $kind       The kind.
				 */
				do_action( 'wp_easycart_product_builder_booking', $product_id, $booking, $kind );
			}
			do_action( 'wp_easycart_product_builder_created', $product_id, $kind, $in );

			$then = isset( $in['then'] ) ? sanitize_key( (string) $in['then'] ) : 'list';
			if ( $booking && 'another' !== $then ) {
				/* Its times, hours and prices are set in the product's Booking settings next. */
				$redirect = admin_url( 'admin.php?page=wp-easycart-products&subpage=products&ec_admin_form_action=edit&section=behavior&product_id=' . (int) $product_id );
			} elseif ( 'edit' === $then ) {
				$redirect = admin_url( 'admin.php?page=wp-easycart-products&subpage=products&ec_admin_form_action=edit&product_id=' . (int) $product_id );
			} elseif ( 'another' === $then ) {
				$redirect = self::url( array( 'wpec_created' => (int) $product_id ) );
			} else {
				$redirect = admin_url( 'admin.php?page=wp-easycart-products&subpage=products&orderby=product_id&order=desc&wpec_created=' . (int) $product_id );
			}
			return array(
				'product_id' => (int) $product_id,
				'title'      => $name,
				'redirect'   => $redirect,
				'pages'      => $limited,
				'skipped'    => $skipped,
				'problems'   => $problems,
			);
		}

		/**
		 * The kind's name for a message: the seller's words, else the kind's.
		 *
		 * @param array $kind Kind.
		 * @param array $in   Request.
		 * @return string
		 */
		private static function kind_name( $kind, $in ) {
			$label = isset( $in['label'] ) ? trim( sanitize_text_field( (string) $in['label'] ) ) : '';
			return '' !== $label ? $label : (string) $kind['name'];
		}

		/**
		 * Options as the page sent them, checked: at most five, each with a name and at least one value.
		 *
		 * @param mixed $raw Options.
		 * @return array list of array( name, style, vals => list of array( n, c ) ).
		 */
		public static function clean_options( $raw ) {
			$out = array();
			foreach ( (array) $raw as $option ) {
				if ( ! is_array( $option ) ) {
					continue;
				}
				if ( ! empty( $option['set'] ) ) {
					/* One of the store's saved variation sets ( 6.0.7 ): kept only while it is one. */
					$saved = class_exists( 'wp_easycart_product_writer' ) && method_exists( 'wp_easycart_product_writer', 'shared_variation_set' ) ? wp_easycart_product_writer::shared_variation_set( (int) $option['set'] ) : null;
					if ( $saved ) {
						$out[] = array(
							'set'   => (int) $saved['shared'],
							'name'  => $saved['name'],
							'style' => 'dropdown',
							'vals'  => array(),
						);
					}
					continue;
				}
				$name = isset( $option['name'] ) ? trim( sanitize_text_field( (string) $option['name'] ) ) : '';
				$vals = array();
				foreach ( isset( $option['vals'] ) ? (array) $option['vals'] : array() as $val ) {
					$val = is_array( $val ) ? $val : array( 'n' => $val );
					$n   = isset( $val['n'] ) ? trim( sanitize_text_field( (string) $val['n'] ) ) : '';
					$c   = isset( $val['c'] ) ? (string) sanitize_hex_color( (string) $val['c'] ) : '';
					$p   = isset( $val['p'] ) ? str_replace( ',', '.', trim( (string) $val['p'] ) ) : ''; /* what the choice adds to the price ( create-product; the page sends none ) */
					if ( '' !== $n ) {
						$vals[] = array(
							'n' => $n,
							'c' => $c,
							'p' => ( is_numeric( $p ) && (float) $p > 0 ) ? round( (float) $p, 2 ) : 0,
						);
					}
				}
				if ( '' === $name || ! $vals ) {
					continue;
				}
				$out[] = array(
					'name'  => $name,
					'style' => ( isset( $option['style'] ) && 'swatches' === $option['style'] ) ? 'swatches' : 'dropdown',
					'vals'  => array_slice( $vals, 0, 100 ),
				);
			}
			return $out;
		}

		/**
		 * The saved modifiers to attach ( Pro ), checked: shared, not variation sets, in the order given. A modifier picked twice is
		 * kept twice ( 6.0.8: the product page shows each copy ); callers that want each once pass a unique list.
		 *
		 * @param mixed $raw Option set ids.
		 * @return array Option set ids.
		 */
		public static function clean_modifiers( $raw ) {
			$ids = array_values( array_filter( array_map( 'intval', array_slice( (array) $raw, 0, 20 ) ) ) );
			if ( ! $ids ) {
				return array();
			}
			$saved = self::saved_sets( array_values( array_unique( $ids ) ) );
			return array_values( array_intersect( $ids, array_map( 'intval', wp_list_pluck( $saved['modifiers'], 'id' ) ) ) );
		}

		/**
		 * A gift card's amounts as variations ( 6.0.7, Matt's café run: the list read "$50.00 ( +$25.00 per item )" ): each variation of an
		 * amount costs that amount, plus what the product's other variation sets' choices add ( a variation's price replaces both ).
		 *
		 * @since 6.0.7
		 * @param int   $product_id Product.
		 * @param array $item_map   The amounts set's choices, key ( the amount ) => optionitem_id ( save_options()'s items[1] ).
		 * @param array $amounts    Amounts.
		 * @return int Variations priced.
		 */
		public static function gift_card_prices( $product_id, $item_map, $amounts ) {
			global $wpdb;
			$by_item = array();
			foreach ( $amounts as $amount ) {
				if ( isset( $item_map[ (string) $amount ] ) ) {
					$by_item[ (int) $item_map[ (string) $amount ] ] = (float) $amount;
				}
			}
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT optionitem_id_1, optionitem_id_2, optionitem_id_3, optionitem_id_4, optionitem_id_5 FROM ec_optionitemquantity WHERE product_id = %d', (int) $product_id ), ARRAY_A );
			$adds = array();
			$ids  = array();
			foreach ( $rows as $row ) {
				for ( $slot = 2; $slot <= 5; $slot++ ) {
					if ( (int) $row[ 'optionitem_id_' . $slot ] > 0 ) {
						$ids[] = (int) $row[ 'optionitem_id_' . $slot ];
					}
				}
			}
			if ( $ids ) {
				foreach ( (array) $wpdb->get_results( 'SELECT optionitem_id, optionitem_price FROM ec_optionitem WHERE optionitem_id IN ( ' . implode( ',', array_unique( $ids ) ) . ' )' ) as $item ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
					$adds[ (int) $item->optionitem_id ] = (float) $item->optionitem_price;
				}
			}
			$variants = array();
			foreach ( $rows as $row ) {
				$first = (int) $row['optionitem_id_1'];
				if ( ! isset( $by_item[ $first ] ) ) {
					continue;
				}
				$price = $by_item[ $first ]; /* a variation's price replaces the product's and the choices' adds, so the other sets' adds go in it */
				$items = array();
				for ( $slot = 1; $slot <= 5; $slot++ ) {
					$items[ $slot ] = (int) $row[ 'optionitem_id_' . $slot ];
					if ( $slot > 1 && isset( $adds[ $items[ $slot ] ] ) ) {
						$price += $adds[ $items[ $slot ] ];
					}
				}
				$variants[] = array(
					'items' => $items,
					'price' => round( $price, 2 ),
				);
			}
			if ( $variants ) {
				wp_easycart_product_writer::save_variants( $product_id, $variants );
			}
			return count( $variants );
		}

		/**
		 * Add-ons made for the product ( Pro; 6.0.7, AI assistants' create-product ), checked: a name, the type and choices with what
		 * each adds to the price.
		 *
		 * @since 6.0.7
		 * @param mixed $raw list of array( name, type ( combo | radio | checkbox ), required, share, items => list of array( name, price, onetime ) ).
		 * @return array list of array( name, type, required, items => list of array( name, price, onetime ), share ).
		 */
		public static function clean_addons( $raw ) {
			$out = array();
			foreach ( array_slice( (array) $raw, 0, 10 ) as $addon ) {
				if ( ! is_array( $addon ) ) {
					continue;
				}
				$name  = isset( $addon['name'] ) ? trim( sanitize_text_field( (string) $addon['name'] ) ) : '';
				$items = array();
				foreach ( isset( $addon['items'] ) ? array_slice( (array) $addon['items'], 0, 100 ) : array() as $item ) {
					$item   = is_array( $item ) ? $item : array( 'name' => $item );
					$choice = isset( $item['name'] ) ? trim( sanitize_text_field( (string) $item['name'] ) ) : '';
					if ( '' === $choice ) {
						continue;
					}
					$items[] = array(
						'name'    => $choice,
						'price'   => isset( $item['price'] ) ? max( 0, round( (float) $item['price'], 2 ) ) : 0,
						'onetime' => isset( $item['onetime'] ) ? max( 0, round( (float) $item['onetime'], 2 ) ) : 0,
					);
				}
				if ( '' === $name || ! $items ) {
					continue;
				}
				$out[] = array(
					'name'     => $name,
					'type'     => ( isset( $addon['type'] ) && in_array( $addon['type'], array( 'combo', 'radio', 'checkbox' ), true ) ) ? (string) $addon['type'] : 'combo',
					'required' => empty( $addon['required'] ) ? 0 : 1,
					'items'    => $items,
					'share'    => empty( $addon['share'] ) ? 0 : 1, /* saved to the store's modifiers for other products to add */
				);
			}
			return $out;
		}

		/**
		 * What customers type or upload ( Pro ), checked.
		 *
		 * @param mixed $raw Inputs.
		 * @return array list of array( type, label, max_length, required ).
		 */
		public static function clean_inputs( $raw ) {
			$out = array();
			foreach ( array_slice( (array) $raw, 0, 6 ) as $input ) {
				if ( ! is_array( $input ) ) {
					continue;
				}
				$type  = isset( $input['type'] ) ? sanitize_key( (string) $input['type'] ) : '';
				$label = isset( $input['label'] ) ? trim( sanitize_text_field( (string) $input['label'] ) ) : '';
				if ( ! in_array( $type, array( 'text', 'textarea', 'date', 'file' ), true ) || '' === $label ) {
					continue;
				}
				$out[] = array(
					'type'       => $type,
					'label'      => $label,
					'max_length' => isset( $input['max'] ) ? max( 0, (int) $input['max'] ) : ( isset( $input['max_length'] ) ? max( 0, (int) $input['max_length'] ) : 0 ),
					'required'   => empty( $input['required'] ) ? 0 : 1,
				);
			}
			return $out;
		}

		/**
		 * Add a product to a post's Limit Access rule and turn the rule on.
		 *
		 * @param int $post_id    Post.
		 * @param int $product_id Product.
		 */
		private static function limit_page( $post_id, $product_id ) {
			$rule               = wp_easycart_page_access::rule( $post_id );
			$rule['products'][] = (int) $product_id;
			$rule['products']   = array_values( array_unique( array_map( 'intval', $rule['products'] ) ) );
			$rule['on']         = true;
			if ( ! empty( $rule['legacy'] ) ) {
				$rule['match'] = 'any';
			}
			wp_easycart_page_access::save_rule( $post_id, $rule );
		}

		/* ---- What sellers pick ( D20 ) ---- */

		/**
		 * Count a kind picked and how it was found ( never what was typed ).
		 *
		 * @param string $kind Kind id.
		 * @param string $how  pick | search | thing | guide | closest, or a quick start: copy ( like one of your products ) | usual | blank.
		 */
		public static function record_kind( $kind, $how ) {
			$counts = get_option( self::COUNTS_OPTION, array() );
			$counts = is_array( $counts ) ? $counts : array();
			foreach ( array( 'kinds', 'how' ) as $key ) {
				if ( ! isset( $counts[ $key ] ) || ! is_array( $counts[ $key ] ) ) {
					$counts[ $key ] = array();
				}
			}
			$kind                     = substr( sanitize_key( $kind ), 0, 40 );
			$how                      = in_array( $how, array( 'pick', 'search', 'thing', 'guide', 'closest', 'copy', 'usual', 'blank' ), true ) ? $how : 'pick';
			$counts['kinds'][ $kind ] = ( isset( $counts['kinds'][ $kind ] ) ? (int) $counts['kinds'][ $kind ] : 0 ) + 1;
			$counts['how'][ $how ]    = ( isset( $counts['how'][ $how ] ) ? (int) $counts['how'][ $how ] : 0 ) + 1;
			update_option( self::COUNTS_OPTION, $counts, false );
		}
	}

	wp_easycart_admin_product_builder::init();

endif;

if ( ! function_exists( 'ecv2_product_builder_guard' ) ) {
	/**
	 * The builder's requests: someone who may make products, with the page's nonce.
	 *
	 * @return bool
	 */
	function ecv2_product_builder_guard() {
		if ( ! wp_easycart_admin_product_builder::can() ) {
			return false;
		}
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		return (bool) wp_verify_nonce( $nonce, wp_easycart_admin_product_builder::NONCE );
	}
}
