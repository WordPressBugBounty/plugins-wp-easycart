<?php
/**
 * WP EasyCart: the design panel store managers see on store pages ( 6.0.9, Matt: "modernize the slide out editor, it is so
 * old looking. It would be nice to be able to clear a page as well to revert to the settings default" ).
 *
 * One panel for every storefront page that had the old slide-out editor: the store page and a category's page ( kind
 * store: this page's card style, quick view, columns and photo heights, which ec_pageoption keeps per page, the store's
 * colours, and the photo effects of the products shown ), a product page ( kind details ) and the cart, its checkout steps
 * and the subscription page ( kind cart: the store's columns and text colour ). It saves through the AJAX actions the old
 * panel used, so a store's copy of a template that still prints the old panel keeps working. New: a page's own settings
 * can be cleared, so it follows the store's again ( `reset()`, AJAX `ec_ajax_reset_page_options` ), and closing the panel
 * never saves ( it asks ).
 *
 * @package wp-easycart
 * @since 6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_page_editor' ) ) :

	/**
	 * The storefront design panel.
	 */
	class wp_easycart_page_editor {

		/**
		 * The settings a store page keeps for itself ( ec_pageoption.option_type ), which `reset()` clears.
		 */
		const KEYS = array(
			'product_type',
			'use_quickview',
			'dynamic_image_sizing',
			'columns_desktop',
			'image_height_desktop',
			'columns_laptop',
			'image_height_laptop',
			'columns_tablet_wide',
			'image_height_tablet_wide',
			'columns_tablet',
			'image_height_tablet',
			'columns_smartphone',
			'image_height_smartphone',
		);

		/**
		 * The products' order arranged for this page ( Manually Arrange Products ), cleared only when asked.
		 */
		const ORDER_KEY = 'product_order';

		/**
		 * What a store page shows when neither the page nor the store chose ( the template's own fallbacks ).
		 */
		const FALLBACK_COLUMNS = array(
			'desktop'     => 3,
			'laptop'      => 3,
			'tablet_wide' => 2,
			'tablet'      => 2,
			'smartphone'  => 1,
		);

		/**
		 * The photo heights a store page uses when neither the page nor the store chose.
		 */
		const FALLBACK_HEIGHTS = array(
			'desktop'     => '205px',
			'laptop'      => '205px',
			'tablet_wide' => '275px',
			'tablet'      => '250px',
			'smartphone'  => '225px',
		);

		/**
		 * Whether the panel was printed on this request ( once a page ).
		 *
		 * @var bool
		 */
		private static $printed = false;

		/**
		 * Whether the card design panel was printed on this request ( once a page ).
		 *
		 * @var bool
		 */
		private static $card_printed = false;

		/**
		 * Whether the arrange window was printed on this request ( once a page ).
		 *
		 * @var bool
		 */
		private static $order_printed = false;

		/**
		 * Whether this person sees the panel: a store manager, unless Settings › Design hides the live editor.
		 *
		 * @return bool
		 */
		public static function can() {
			if ( ! function_exists( 'current_user_can' ) || ! ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_manager' ) ) ) {
				return false;
			}
			return ! get_option( 'ec_option_hide_live_editor' );
		}

		/**
		 * The screen sizes, widest first, with their words ( the store's breakpoints in head_content.php ).
		 *
		 * @return array key => array( name, range ).
		 */
		public static function sizes() {
			return array(
				'desktop'     => array( __( 'Desktop', 'wp-easycart' ), __( '1140px and wider', 'wp-easycart' ) ),
				'laptop'      => array( __( 'Laptop', 'wp-easycart' ), __( '990 to 1139px', 'wp-easycart' ) ),
				'tablet_wide' => array( __( 'Tablet', 'wp-easycart' ), __( '768 to 989px', 'wp-easycart' ) ),
				'tablet'      => array( __( 'Large phone', 'wp-easycart' ), __( '481 to 767px', 'wp-easycart' ) ),
				'smartphone'  => array( __( 'Phone', 'wp-easycart' ), __( '480px and narrower', 'wp-easycart' ) ),
			);
		}

		/**
		 * The store card styles ( product_type 1–6 ) with their names and what sets each apart.
		 *
		 * @return array type => array( name, words ).
		 */
		public static function types() {
			return array(
				1 => array( __( 'Classic', 'wp-easycart' ), __( 'A full-width button under the price', 'wp-easycart' ) ),
				2 => array( __( 'Minimal', 'wp-easycart' ), __( 'Left-aligned, with a small button', 'wp-easycart' ) ),
				3 => array( __( 'Reveal', 'wp-easycart' ), __( 'The button slides in as shoppers point at a card', 'wp-easycart' ) ),
				4 => array( __( 'Price and button', 'wp-easycart' ), __( 'The price beside the button', 'wp-easycart' ) ),
				5 => array( __( 'Rise', 'wp-easycart' ), __( 'The button rises from the bottom as shoppers point at a card', 'wp-easycart' ) ),
				6 => array( __( 'List', 'wp-easycart' ), __( 'One product a row, its photo beside the details', 'wp-easycart' ) ),
			);
		}

		/**
		 * The photo hover effects ( image_hover_type ) in the order the product editor offers them.
		 *
		 * @return array id => words.
		 */
		public static function hovers() {
			return array(
				3  => __( 'Lighten', 'wp-easycart' ),
				8  => __( 'Brighten', 'wp-easycart' ),
				7  => __( 'Grey to color', 'wp-easycart' ),
				5  => __( 'Grow', 'wp-easycart' ),
				6  => __( 'Shrink', 'wp-easycart' ),
				2  => __( 'Crossfade', 'wp-easycart' ),
				1  => __( 'Flip', 'wp-easycart' ),
				9  => __( 'Slide', 'wp-easycart' ),
				10 => __( 'Flipbook', 'wp-easycart' ),
				4  => __( 'None', 'wp-easycart' ),
			);
		}

		/**
		 * The photo frames ( image_effect_type ).
		 *
		 * @return array key => words.
		 */
		public static function frames() {
			return array(
				'none'   => __( 'No frame', 'wp-easycart' ),
				'border' => __( 'Border', 'wp-easycart' ),
				'shadow' => __( 'Shadow', 'wp-easycart' ),
			);
		}

		/**
		 * What every store page without settings of its own shows ( Settings › Design's defaults ).
		 *
		 * @return array key => value, as KEYS ( heights with px ).
		 */
		public static function store_values() {
			$type   = (string) get_option( 'ec_option_default_product_type' );
			$values = array(
				'product_type'         => ( '' !== $type && (int) $type >= 1 && (int) $type <= 6 ) ? (string) (int) $type : '1',
				'use_quickview'        => get_option( 'ec_option_default_quick_view' ) ? '1' : '0',
				'dynamic_image_sizing' => get_option( 'ec_option_default_dynamic_sizing' ) ? '1' : '0',
			);
			foreach ( self::FALLBACK_COLUMNS as $size => $columns ) {
				$saved                             = (int) get_option( 'ec_option_default_' . $size . '_columns' );
				$height                            = (string) get_option( 'ec_option_default_' . $size . '_image_height' );
				$values[ 'columns_' . $size ]      = (string) ( $saved > 0 ? $saved : $columns );
				$values[ 'image_height_' . $size ] = ( '' !== $height ) ? $height : self::FALLBACK_HEIGHTS[ $size ];
			}
			return $values;
		}

		/**
		 * The settings a page chose for itself.
		 *
		 * @param object|array|null $page_options ec_db::get_page_options() of the page.
		 * @return array key => value, only the KEYS the page saved.
		 */
		public static function own_values( $page_options ) {
			$own = array();
			if ( ! is_object( $page_options ) ) {
				return $own;
			}
			foreach ( self::KEYS as $key ) {
				if ( isset( $page_options->{$key} ) && '' !== (string) $page_options->{$key} ) {
					$own[ $key ] = (string) $page_options->{$key};
				}
			}
			return $own;
		}

		/**
		 * What the page shows: its own settings, else the store's.
		 *
		 * @param object|array|null $page_options ec_db::get_page_options() of the page.
		 * @return array key => value.
		 */
		public static function page_values( $page_options ) {
			return array_merge( self::store_values(), self::own_values( $page_options ) );
		}

		/**
		 * The store's settings in a few words ( "Classic cards · 3 columns on desktop · Quick view off" ).
		 *
		 * @param array|null $values store_values() ( null: read them ).
		 * @return string
		 */
		public static function summary( $values = null ) {
			$values = is_array( $values ) ? $values : self::store_values();
			$types  = self::types();
			$type   = isset( $types[ (int) $values['product_type'] ] ) ? $types[ (int) $values['product_type'] ][0] : $types[1][0];
			$parts  = array(
				/* translators: %s: a store card style such as Classic. */
				sprintf( __( '%s cards', 'wp-easycart' ), $type ),
				/* translators: %d: how many columns. */
				sprintf( _n( '%d column on desktop', '%d columns on desktop', (int) $values['columns_desktop'], 'wp-easycart' ), (int) $values['columns_desktop'] ),
				'1' === (string) $values['use_quickview'] ? __( 'Quick view on', 'wp-easycart' ) : __( 'Quick view off', 'wp-easycart' ),
			);
			return implode( ' · ', $parts );
		}

		/**
		 * Clear a page's own settings, so it shows the store's again.
		 *
		 * @param int  $post_id The page.
		 * @param bool $order   Also forget the product order arranged for it.
		 * @return int The settings removed.
		 */
		public static function reset( $post_id, $order = false ) {
			global $wpdb;
			$post_id = (int) $post_id;
			if ( $post_id <= 0 ) {
				return 0;
			}
			$keys = self::KEYS;
			if ( $order ) {
				$keys[] = self::ORDER_KEY;
			}
			$marks   = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
			$removed = $wpdb->query( $wpdb->prepare( "DELETE FROM ec_pageoption WHERE post_id = %d AND option_type IN ( {$marks} )", array_merge( array( $post_id ), $keys ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the placeholders are built from the count of keys.
			wp_cache_delete( 'wpeasycart-get-page-options-' . $post_id, 'wpeasycart-page-options' );
			do_action( 'wpeasycart_page_options_updated' );
			/**
			 * A page's own design settings were cleared ( it shows the store's again ).
			 *
			 * @since 6.0.9
			 *
			 * @param int   $post_id The page.
			 * @param array $keys    The ec_pageoption types cleared.
			 */
			do_action( 'wp_easycart_page_options_reset', $post_id, $keys );
			return (int) $removed;
		}

		/**
		 * The launcher button and the panel's head ( once a page ).
		 *
		 * @param string $kind  store | details | cart.
		 * @param string $title The panel's title.
		 * @param array  $data  data-* attributes for the panel ( name => value ).
		 * @return bool Whether it was opened ( false: already printed on this page ).
		 */
		private static function open( $kind, $title, $data ) {
			if ( self::$printed ) {
				return false;
			}
			self::$printed = true;
			self::enqueue();
			$words = array(
				'saving'    => __( 'Saving…', 'wp-easycart' ),
				'saved'     => __( 'Saved for this page.', 'wp-easycart' ),
				'savedAll'  => __( 'Saved. Every store page without settings of its own now looks like this.', 'wp-easycart' ),
				'savedSite' => __( 'Saved.', 'wp-easycart' ),
				'reloading' => __( 'Saved. Reloading the page…', 'wp-easycart' ),
				'failed'    => __( 'That didn’t save. Check that you’re still signed in, then try again.', 'wp-easycart' ),
				'unsaved'   => __( 'Not saved yet', 'wp-easycart' ),
				'resetting' => __( 'Going back to the store’s settings…', 'wp-easycart' ),
				'applying'  => __( 'Applying…', 'wp-easycart' ),
				'applied'   => __( 'Applied to the products on this page.', 'wp-easycart' ),
				'pickOne'   => __( 'Choose a hover effect or a frame first.', 'wp-easycart' ),
				'now'       => __( 'You’re seeing this', 'wp-easycart' ),
			);
			$attrs = '';
			foreach ( array_merge(
				array(
					'kind'  => $kind,
					'ajax'  => admin_url( 'admin-ajax.php' ),
					'words' => wp_json_encode( $words ),
				),
				$data
			) as $name => $value ) {
				$attrs .= ' data-' . $name . '="' . esc_attr( $value ) . '"';
			}
			?>
<button type="button" id="wpec_pe_launch" class="wpec-pe-launch" aria-controls="wpec_pe" aria-expanded="false"><?php self::icon( 'sliders' ); ?><span><?php esc_html_e( 'Page design', 'wp-easycart' ); ?></span></button>
<aside id="wpec_pe" class="wpec-pe" role="dialog" aria-labelledby="wpec_pe_title" hidden<?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each value escaped above. ?>>
	<div class="wpec-pe-head">
		<div class="wpec-pe-titles">
			<h2 id="wpec_pe_title" tabindex="-1"><?php echo esc_html( $title ); ?></h2>
			<p><?php esc_html_e( 'Only store managers see this panel.', 'wp-easycart' ); ?></p>
		</div>
		<button type="button" class="wpec-pe-x" data-pe="close" aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>"><?php self::icon( 'close' ); ?></button>
	</div>
	<div class="wpec-pe-body">
			<?php
			return true;
		}

		/**
		 * The panel's foot ( the save buttons and their words ) and its end.
		 *
		 * @param array $buttons array( action, words, primary ) in order.
		 */
		private static function close( $buttons ) {
			?>
	</div>
	<div class="wpec-pe-foot">
		<p class="wpec-pe-note" role="status" aria-live="polite"></p>
		<div class="wpec-pe-ask" hidden>
			<p><?php esc_html_e( 'You have changes that aren’t saved.', 'wp-easycart' ); ?></p>
			<div class="wpec-pe-row">
				<button type="button" class="wpec-pe-btn is-primary" data-pe="ask-save"><?php esc_html_e( 'Save', 'wp-easycart' ); ?></button>
				<button type="button" class="wpec-pe-btn" data-pe="discard"><?php esc_html_e( 'Discard changes', 'wp-easycart' ); ?></button>
				<button type="button" class="wpec-pe-btn is-quiet" data-pe="keep"><?php esc_html_e( 'Keep editing', 'wp-easycart' ); ?></button>
			</div>
		</div>
		<div class="wpec-pe-actions">
			<?php foreach ( $buttons as $button ) { ?>
			<button type="button" class="wpec-pe-btn<?php echo ! empty( $button[2] ) ? ' is-primary' : ''; ?>" data-pe="<?php echo esc_attr( $button[0] ); ?>"><?php echo esc_html( $button[1] ); ?></button>
			<?php } ?>
		</div>
	</div>
</aside>
			<?php
		}

		/**
		 * The store page's and a category's panel.
		 *
		 * @param array $args post_id, page_options ( ec_db::get_page_options() ), products ( the model numbers shown ),
		 *                    preview_url ( the device preview ), sortable ( Manually Arrange Products is on the page ).
		 */
		public static function print_store( $args ) {
			$args     = wp_parse_args(
				$args,
				array(
					'post_id'      => 0,
					'page_options' => null,
					'products'     => array(),
					'preview_url'  => '',
					'sortable'     => false,
				)
			);
			$post_id  = (int) $args['post_id'];
			$own      = self::own_values( $args['page_options'] );
			$values   = self::page_values( $args['page_options'] );
			$store    = self::store_values();
			$products = array_values( array_filter( array_map( 'strval', (array) $args['products'] ) ) );
			$order    = is_object( $args['page_options'] ) && isset( $args['page_options']->{self::ORDER_KEY} ) && '' !== (string) $args['page_options']->{self::ORDER_KEY};
			$colors   = self::colors();
			$opened   = self::open(
				'store',
				__( 'Store page design', 'wp-easycart' ),
				array(
					'post-id'       => $post_id,
					'own'           => count( $own ),
					'store'         => wp_json_encode( $store ),
					'products'      => wp_json_encode( $products ),
					'nonce-save'    => wp_create_nonce( 'wp-easycart-save-page-options' ),
					'nonce-default' => wp_create_nonce( 'wp-easycart-save-page-default-options' ),
					'nonce-reset'   => wp_create_nonce( 'wp-easycart-reset-page-options' ),
					'nonce-mass'    => wp_create_nonce( 'wp-easycart-mass-save-product-options' ),
				)
			);
			if ( ! $opened ) {
				return;
			}
			?>
		<div class="wpec-pe-status<?php echo $own ? ' is-own' : ''; ?>" id="wpec_pe_status">
			<?php if ( $post_id <= 0 ) { ?>
			<p class="wpec-pe-status-text"><strong><?php esc_html_e( 'This page uses your store’s settings', 'wp-easycart' ); ?></strong><span><?php esc_html_e( 'It can’t keep settings of its own. Changes here go to every store page.', 'wp-easycart' ); ?></span></p>
			<?php } else { ?>
			<p class="wpec-pe-status-text" data-when="own"><strong><?php esc_html_e( 'This page has its own settings', 'wp-easycart' ); ?></strong><span><?php esc_html_e( 'Changes to your store’s settings don’t reach it.', 'wp-easycart' ); ?></span></p>
			<p class="wpec-pe-status-text" data-when="store"><strong><?php esc_html_e( 'This page uses your store’s settings', 'wp-easycart' ); ?></strong><span><?php echo esc_html( self::summary( $store ) ); ?></span></p>
			<button type="button" class="wpec-pe-btn is-small" data-pe="reset-ask" data-when="own"><?php self::icon( 'undo' ); ?><?php esc_html_e( 'Use the store’s settings', 'wp-easycart' ); ?></button>
			<div class="wpec-pe-confirm" id="wpec_pe_confirm" hidden>
				<p>
					<?php
					/* translators: %s: the store's settings in a few words ( "Classic cards · 3 columns on desktop · Quick view off" ). */
					echo esc_html( sprintf( __( 'This page goes back to your store’s settings: %s.', 'wp-easycart' ), self::summary( $store ) ) );
					?>
				</p>
				<?php if ( $order ) { ?>
				<label class="wpec-pe-check"><input type="checkbox" id="wpec_pe_reset_order" /><span><?php esc_html_e( 'Also forget the product order arranged for this page', 'wp-easycart' ); ?></span></label>
				<?php } ?>
				<div class="wpec-pe-row">
					<button type="button" class="wpec-pe-btn is-primary" data-pe="reset"><?php esc_html_e( 'Use the store’s settings', 'wp-easycart' ); ?></button>
					<button type="button" class="wpec-pe-btn is-quiet" data-pe="reset-cancel"><?php esc_html_e( 'Cancel', 'wp-easycart' ); ?></button>
				</div>
			</div>
			<?php } ?>
		</div>

		<section class="wpec-pe-sec" aria-labelledby="wpec_pe_h_cards">
			<h3 id="wpec_pe_h_cards"><?php esc_html_e( 'Card style', 'wp-easycart' ); ?></h3>
			<div class="wpec-pe-types" role="radiogroup" aria-labelledby="wpec_pe_h_cards">
				<?php
				foreach ( self::types() as $type => $words ) {
					$on = (int) $values['product_type'] === $type;
					?>
				<button type="button" class="wpec-pe-type<?php echo $on ? ' is-on' : ''; ?>" role="radio" aria-checked="<?php echo $on ? 'true' : 'false'; ?>" tabindex="<?php echo $on ? '0' : '-1'; ?>" data-type="<?php echo esc_attr( $type ); ?>" title="<?php echo esc_attr( $words[1] ); ?>"><?php self::card_drawing( $type ); ?><span><?php echo esc_html( $words[0] ); ?></span></button>
				<?php } ?>
			</div>
			<p class="wpec-pe-hint" id="wpec_pe_type_hint"><?php echo esc_html( self::types()[ (int) $values['product_type'] ][1] ?? '' ); ?></p>
			<select id="ec_page_options_product_type" class="wpec-pe-hidden" aria-hidden="true" tabindex="-1">
				<?php foreach ( self::types() as $type => $words ) { ?>
				<option value="<?php echo esc_attr( $type ); ?>"<?php selected( (int) $values['product_type'], $type ); ?>><?php echo esc_html( $words[0] ); ?></option>
				<?php } ?>
			</select>
			<div class="wpec-pe-switchrow">
				<span id="wpec_pe_qv_label"><strong><?php esc_html_e( 'Quick view', 'wp-easycart' ); ?></strong><span><?php esc_html_e( 'A button on each card that opens the product in a window', 'wp-easycart' ); ?></span></span>
				<button type="button" class="wpec-pe-switch" role="switch" aria-checked="<?php echo '1' === $values['use_quickview'] ? 'true' : 'false'; ?>" aria-labelledby="wpec_pe_qv_label" data-pe="quickview"><span></span></button>
				<select id="ec_page_options_quick_view" class="wpec-pe-hidden" aria-hidden="true" tabindex="-1">
					<option value="1"<?php selected( $values['use_quickview'], '1' ); ?>>1</option>
					<option value="0"<?php selected( $values['use_quickview'], '0' ); ?>>0</option>
				</select>
			</div>
		</section>

		<section class="wpec-pe-sec" aria-labelledby="wpec_pe_h_cols">
			<h3 id="wpec_pe_h_cols"><?php esc_html_e( 'Columns and photos', 'wp-easycart' ); ?></h3>
			<div class="wpec-pe-seg" role="radiogroup" aria-label="<?php esc_attr_e( 'Photo height', 'wp-easycart' ); ?>">
				<button type="button" role="radio" data-fit="1" aria-checked="<?php echo '1' === $values['dynamic_image_sizing'] ? 'true' : 'false'; ?>" tabindex="<?php echo '1' === $values['dynamic_image_sizing'] ? '0' : '-1'; ?>"><?php esc_html_e( 'Each photo its own height', 'wp-easycart' ); ?></button>
				<button type="button" role="radio" data-fit="0" aria-checked="<?php echo '1' === $values['dynamic_image_sizing'] ? 'false' : 'true'; ?>" tabindex="<?php echo '1' === $values['dynamic_image_sizing'] ? '-1' : '0'; ?>"><?php esc_html_e( 'Same height', 'wp-easycart' ); ?></button>
			</div>
			<select id="ec_page_option_dynamic_image_sizing" class="wpec-pe-hidden" aria-hidden="true" tabindex="-1">
				<option value="0"<?php selected( $values['dynamic_image_sizing'], '0' ); ?>>0</option>
				<option value="1"<?php selected( $values['dynamic_image_sizing'], '1' ); ?>>1</option>
			</select>
			<div class="wpec-pe-sizes" data-fit="<?php echo esc_attr( $values['dynamic_image_sizing'] ); ?>" role="table" aria-labelledby="wpec_pe_h_cols">
				<div class="wpec-pe-size is-head" role="row">
					<span role="columnheader"><?php esc_html_e( 'Screen', 'wp-easycart' ); ?></span>
					<span role="columnheader"><?php esc_html_e( 'Columns', 'wp-easycart' ); ?></span>
					<span role="columnheader" class="wpec-pe-hcol"><?php esc_html_e( 'Photo height', 'wp-easycart' ); ?></span>
				</div>
				<?php foreach ( self::sizes() as $size => $words ) { ?>
				<div class="wpec-pe-size" role="row" data-size="<?php echo esc_attr( $size ); ?>">
					<span role="rowheader" class="wpec-pe-sizename"><?php self::icon( 'screen-' . $size ); ?><span><strong><?php echo esc_html( $words[0] ); ?></strong><small><?php echo esc_html( $words[1] ); ?></small><em class="wpec-pe-now"><?php esc_html_e( 'You’re seeing this', 'wp-easycart' ); ?></em></span></span>
					<span role="cell">
						<select id="ec_page_options_columns_<?php echo esc_attr( $size ); ?>" class="wpec-pe-select" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: a screen size such as Desktop. */ __( 'Columns on %s', 'wp-easycart' ), $words[0] ) ); ?>">
							<?php for ( $columns = 1; $columns <= 5; $columns++ ) { ?>
							<option value="<?php echo esc_attr( $columns ); ?>"<?php selected( (int) $values[ 'columns_' . $size ], $columns ); ?>><?php echo esc_html( $columns ); ?></option>
							<?php } ?>
						</select>
					</span>
					<span role="cell" class="wpec-pe-hcol">
						<span class="wpec-pe-px"><input type="number" min="50" max="2000" step="5" id="ec_page_options_image_height_<?php echo esc_attr( $size ); ?>" value="<?php echo esc_attr( (int) $values[ 'image_height_' . $size ] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: a screen size such as Desktop. */ __( 'Photo height on %s, in pixels', 'wp-easycart' ), $words[0] ) ); ?>" /><span aria-hidden="true">px</span></span>
					</span>
				</div>
				<?php } ?>
			</div>
		</section>

			<?php self::print_colors( $colors ); ?>

		<section class="wpec-pe-sec" aria-labelledby="wpec_pe_h_photos">
			<h3 id="wpec_pe_h_photos"><?php esc_html_e( 'Photos of the products on this page', 'wp-easycart' ); ?></h3>
			<p class="wpec-pe-hint">
				<?php
				/* translators: %d: how many products the page shows. */
				echo esc_html( sprintf( _n( 'Set the hover effect or frame of the %d product shown here. Each product keeps it everywhere it shows.', 'Set the hover effect or frame of the %d products shown here. Each product keeps it everywhere it shows.', count( $products ), 'wp-easycart' ), count( $products ) ) );
				?>
			</p>
			<div class="wpec-pe-fields">
				<label class="wpec-pe-field"><span><?php esc_html_e( 'Hover effect', 'wp-easycart' ); ?></span>
					<select id="ec_product_image_hover_type" class="wpec-pe-select" data-pe-skip="1">
						<option value=""><?php esc_html_e( 'Keep each product’s', 'wp-easycart' ); ?></option>
						<?php foreach ( self::hovers() as $id => $words ) { ?>
						<option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $words ); ?></option>
						<?php } ?>
					</select>
				</label>
				<label class="wpec-pe-field"><span><?php esc_html_e( 'Frame', 'wp-easycart' ); ?></span>
					<select id="ec_product_image_effect_type" class="wpec-pe-select" data-pe-skip="1">
						<option value=""><?php esc_html_e( 'Keep each product’s', 'wp-easycart' ); ?></option>
						<?php foreach ( self::frames() as $key => $words ) { ?>
						<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $words ); ?></option>
						<?php } ?>
					</select>
				</label>
			</div>
			<div class="wpec-pe-row">
				<button type="button" class="wpec-pe-btn" data-pe="apply"<?php disabled( ! $products ); ?>>
					<?php
					/* translators: %d: how many products the page shows. */
					echo esc_html( sprintf( _n( 'Apply to %d product', 'Apply to %d products', count( $products ), 'wp-easycart' ), count( $products ) ) );
					?>
				</button>
				<span class="wpec-pe-said" id="wpec_pe_apply_said" role="status" aria-live="polite"></span>
			</div>
		</section>

			<?php
			$links = array();
			if ( $args['sortable'] && $post_id > 0 ) {
				$links[] = array( 'arrange', __( 'Arrange the products on this page', 'wp-easycart' ), '', 'arrange' );
			}
			self::print_more( $links, $args['preview_url'] );
			$buttons = array();
			if ( $post_id > 0 ) {
				$buttons[] = array( 'save', __( 'Save for this page', 'wp-easycart' ), true );
				$buttons[] = array( 'default', __( 'Use on every store page', 'wp-easycart' ), false );
			} else {
				$buttons[] = array( 'default', __( 'Save for every store page', 'wp-easycart' ), true );
			}
			self::close( $buttons );
		}

		/**
		 * A product page's panel: the store's colours, columns and text colour ( for every product page ).
		 *
		 * @param array $args preview_url.
		 */
		public static function print_details( $args ) {
			$args   = wp_parse_args( $args, array( 'preview_url' => '' ) );
			$opened = self::open(
				'details',
				__( 'Product page design', 'wp-easycart' ),
				array( 'nonce-save' => wp_create_nonce( 'wp-easycart-save-product-details-options' ) )
			);
			if ( ! $opened ) {
				return;
			}
			self::print_store_wide( __( 'These settings apply to every product page.', 'wp-easycart' ) );
			self::print_colors( self::colors() );
			self::print_layout(
				'ec_option_details_columns_',
				array( __( 'Photo beside details', 'wp-easycart' ), __( 'Photo above details', 'wp-easycart' ) )
			);
			self::print_text_color();
			self::print_more( array(), $args['preview_url'] );
			self::close( array( array( 'save', __( 'Save for every product page', 'wp-easycart' ), true ) ) );
		}

		/**
		 * The cart's, its checkout steps' and the subscription page's panel: the store's columns and text colour.
		 *
		 * @param array $args preview_url.
		 */
		public static function print_cart( $args ) {
			$args   = wp_parse_args( $args, array( 'preview_url' => '' ) );
			$opened = self::open(
				'cart',
				__( 'Cart and checkout design', 'wp-easycart' ),
				array( 'nonce-save' => wp_create_nonce( 'wp-easycart-save-cart-options' ) )
			);
			if ( ! $opened ) {
				return;
			}
			self::print_store_wide( __( 'These settings apply to your cart and checkout.', 'wp-easycart' ) );
			self::print_layout(
				'ec_option_cart_columns_',
				array( __( 'Totals beside items', 'wp-easycart' ), __( 'Totals below items', 'wp-easycart' ) )
			);
			self::print_text_color();
			self::print_more( array(), $args['preview_url'] );
			self::close( array( array( 'save', __( 'Save', 'wp-easycart' ), true ) ) );
		}

		/**
		 * The store's colours ( every store page ).
		 *
		 * @return array main, second ( #RRGGBB ).
		 */
		private static function colors() {
			$main   = (string) get_option( 'ec_option_details_main_color' );
			$second = (string) get_option( 'ec_option_details_second_color' );
			return array(
				'main'   => preg_match( '/^#[0-9A-Fa-f]{6}$/', $main ) ? strtoupper( $main ) : '#222222',
				'second' => preg_match( '/^#[0-9A-Fa-f]{6}$/', $second ) ? strtoupper( $second ) : '#666666',
			);
		}

		/**
		 * A status line for a panel whose settings are the whole store's.
		 *
		 * @param string $words What they apply to.
		 */
		private static function print_store_wide( $words ) {
			?>
		<div class="wpec-pe-status is-site">
			<p class="wpec-pe-status-text"><strong><?php esc_html_e( 'Store-wide settings', 'wp-easycart' ); ?></strong><span><?php echo esc_html( $words ); ?></span></p>
		</div>
			<?php
		}

		/**
		 * The colours section.
		 *
		 * @param array $colors colors().
		 */
		private static function print_colors( $colors ) {
			?>
		<section class="wpec-pe-sec" aria-labelledby="wpec_pe_h_colors">
			<h3 id="wpec_pe_h_colors"><?php esc_html_e( 'Store colors', 'wp-easycart' ); ?> <span class="wpec-pe-chip"><?php esc_html_e( 'Every page', 'wp-easycart' ); ?></span></h3>
			<p class="wpec-pe-hint"><?php esc_html_e( 'Buttons, prices and links across your store. They show once you save and the page reloads.', 'wp-easycart' ); ?></p>
			<div class="wpec-pe-colors">
				<label class="wpec-pe-color"><input type="color" id="ec_option_details_main_color" value="<?php echo esc_attr( $colors['main'] ); ?>" /><span><strong><?php esc_html_e( 'Main color', 'wp-easycart' ); ?></strong><code><?php echo esc_html( $colors['main'] ); ?></code></span></label>
				<label class="wpec-pe-color"><input type="color" id="ec_option_details_second_color" value="<?php echo esc_attr( $colors['second'] ); ?>" /><span><strong><?php esc_html_e( 'Second color', 'wp-easycart' ); ?></strong><code><?php echo esc_html( $colors['second'] ); ?></code></span></label>
			</div>
		</section>
			<?php
		}

		/**
		 * One or two columns per screen size ( a product page or the cart ).
		 *
		 * @param string $prefix The options' names before the size ( ec_option_details_columns_ ).
		 * @param array  $words  The words for two columns, then for one.
		 */
		private static function print_layout( $prefix, $words ) {
			$fallback = array(
				'desktop'     => 2,
				'laptop'      => 2,
				'tablet_wide' => 1,
				'tablet'      => 1,
				'smartphone'  => 1,
			);
			?>
		<section class="wpec-pe-sec" aria-labelledby="wpec_pe_h_layout">
			<h3 id="wpec_pe_h_layout"><?php esc_html_e( 'Layout by screen size', 'wp-easycart' ); ?></h3>
			<div class="wpec-pe-sizes is-layout" role="table" aria-labelledby="wpec_pe_h_layout">
				<?php
				foreach ( self::sizes() as $size => $names ) {
					$saved = (string) get_option( $prefix . $size );
					$value = ( '' !== $saved && (int) $saved > 0 ) ? (int) $saved : $fallback[ $size ];
					?>
				<div class="wpec-pe-size" role="row" data-size="<?php echo esc_attr( $size ); ?>">
					<span role="rowheader" class="wpec-pe-sizename"><?php self::icon( 'screen-' . $size ); ?><span><strong><?php echo esc_html( $names[0] ); ?></strong><small><?php echo esc_html( $names[1] ); ?></small><em class="wpec-pe-now"><?php esc_html_e( 'You’re seeing this', 'wp-easycart' ); ?></em></span></span>
					<span role="cell">
						<select id="<?php echo esc_attr( $prefix . $size ); ?>" class="wpec-pe-select" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: a screen size such as Desktop. */ __( 'Layout on %s', 'wp-easycart' ), $names[0] ) ); ?>">
							<option value="2"<?php selected( $value, 2 ); ?>><?php echo esc_html( $words[0] ); ?></option>
							<option value="1"<?php selected( $value, 1 ); ?>><?php echo esc_html( $words[1] ); ?></option>
						</select>
					</span>
				</div>
				<?php } ?>
			</div>
		</section>
			<?php
		}

		/**
		 * Dark or white words ( ec_option_use_dark_bg: for a theme with a dark background ).
		 */
		private static function print_text_color() {
			$dark = get_option( 'ec_option_use_dark_bg' ) ? '1' : '0';
			?>
		<section class="wpec-pe-sec" aria-labelledby="wpec_pe_h_text">
			<h3 id="wpec_pe_h_text"><?php esc_html_e( 'Text color', 'wp-easycart' ); ?> <span class="wpec-pe-chip"><?php esc_html_e( 'Every page', 'wp-easycart' ); ?></span></h3>
			<div class="wpec-pe-seg" role="radiogroup" aria-labelledby="wpec_pe_h_text">
				<button type="button" role="radio" data-dark="0" aria-checked="<?php echo '0' === $dark ? 'true' : 'false'; ?>" tabindex="<?php echo '0' === $dark ? '0' : '-1'; ?>"><?php esc_html_e( 'Dark, for a light background', 'wp-easycart' ); ?></button>
				<button type="button" role="radio" data-dark="1" aria-checked="<?php echo '1' === $dark ? 'true' : 'false'; ?>" tabindex="<?php echo '1' === $dark ? '0' : '-1'; ?>"><?php esc_html_e( 'White, for a dark background', 'wp-easycart' ); ?></button>
			</div>
			<select id="ec_option_use_dark_bg" class="wpec-pe-hidden" aria-hidden="true" tabindex="-1">
				<option value="0"<?php selected( $dark, '0' ); ?>>0</option>
				<option value="1"<?php selected( $dark, '1' ); ?>>1</option>
			</select>
		</section>
			<?php
		}

		/**
		 * The links at the panel's end.
		 *
		 * @param array  $links       array( action, words, url, icon ) printed first.
		 * @param string $preview_url The device preview.
		 */
		private static function print_more( $links, $preview_url ) {
			if ( '' !== (string) $preview_url ) {
				// 6.0.9-card-design-effects: a window on this page ( it opened ?previewholder=true in a new tab, blank on some sites ).
				$links[] = array( 'devices', __( 'Preview on a phone or tablet', 'wp-easycart' ), '', 'devices' );
			}
			$links[] = array( '', __( 'All design settings', 'wp-easycart' ), admin_url( 'admin.php?page=wp-easycart-settings&subpage=design' ), 'settings' );
			$links[] = array( '', __( 'Hide this panel', 'wp-easycart' ), admin_url( 'admin.php?page=wp-easycart-settings&subpage=design&highlight=ec_option_hide_live_editor' ), 'hide' );
			?>
		<section class="wpec-pe-sec wpec-pe-more" aria-label="<?php esc_attr_e( 'More', 'wp-easycart' ); ?>">
			<ul>
				<?php foreach ( $links as $link ) { ?>
				<li>
					<?php if ( '' !== $link[0] ) { ?>
					<button type="button" class="wpec-pe-link" data-pe="<?php echo esc_attr( $link[0] ); ?>"><?php self::icon( $link[3] ); ?><span><?php echo esc_html( $link[1] ); ?></span></button>
					<?php } else { ?>
					<a class="wpec-pe-link" href="<?php echo esc_url( $link[2] ); ?>" target="_blank" rel="noopener"><?php self::icon( $link[3] ); ?><span><?php echo esc_html( $link[1] ); ?></span><span class="wpec-pe-sr"><?php esc_html_e( '( opens in a new tab )', 'wp-easycart' ); ?></span></a>
					<?php } ?>
				</li>
				<?php } ?>
			</ul>
		</section>
			<?php
			if ( '' !== (string) $preview_url ) {
				self::print_devices( $preview_url );
			}
		}

		/**
		 * The screens the device preview offers ( key => words, icon, width, height in CSS pixels ).
		 *
		 * @return array
		 */
		public static function devices() {
			$devices = array(
				'phone'       => array( __( 'Phone', 'wp-easycart' ), 'screen-smartphone', 390, 844 ),
				'phone-side'  => array( __( 'Phone, sideways', 'wp-easycart' ), 'phone-side', 844, 390 ),
				'tablet'      => array( __( 'Tablet', 'wp-easycart' ), 'screen-tablet_wide', 820, 1180 ),
				'tablet-side' => array( __( 'Tablet, sideways', 'wp-easycart' ), 'screen-tablet', 1180, 820 ),
			);
			/**
			 * The screens the page design panel's device preview offers.
			 *
			 * @since 6.0.9
			 * @param array $devices key => array( words, icon, width, height ).
			 */
			return apply_filters( 'wp_easycart_page_editor_devices', $devices );
		}

		/**
		 * The address the device preview shows: the page being viewed, as shoppers see it ( preview=true: no store manager tools;
		 * wpec_device: no admin bar ). The script builds it again from the browser's own address, so a permalink that differs from the
		 * address in use ( another scheme or host, a page builder's template ) never decides it.
		 *
		 * @param string $url The page ( the older ?previewholder=true address is taken apart ).
		 * @return string
		 */
		public static function device_url( $url ) {
			$url = remove_query_arg( array( 'previewholder', 'preview', 'wpec_device' ), (string) $url );
			return add_query_arg(
				array(
					'preview'     => 'true',
					'wpec_device' => '1',
				),
				$url
			);
		}

		/**
		 * No admin bar in the device preview's frame ( shoppers never see it, and it took a phone's first 46px ).
		 *
		 * @param bool $show Whether WordPress shows it.
		 * @return bool
		 */
		public static function device_admin_bar( $show ) {
			return isset( $_GET['wpec_device'] ) ? false : $show; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		}

		/**
		 * The device preview ( a modal <dialog>, moved to <body> by the script ): this page in a frame at a phone's or a tablet's
		 * size, scaled to fit the window.
		 *
		 * @param string $preview_url The page.
		 */
		private static function print_devices( $preview_url ) {
			$devices = self::devices();
			if ( empty( $devices ) ) {
				return;
			}
			$url   = self::device_url( $preview_url );
			$words = array(
				'loading' => __( 'Loading the page…', 'wp-easycart' ),
				'slow'    => __( 'Still loading. If it stays empty, open it in a new tab.', 'wp-easycart' ),
				'blocked' => __( 'Your site didn’t show the page here. Open it in a new tab.', 'wp-easycart' ),
				/* translators: 1: width, 2: height, in pixels. */
				'size'    => __( '%1$d × %2$d', 'wp-easycart' ),
				/* translators: %d: how much smaller the screen is drawn, such as 64%. */
				'scaled'  => __( 'shown at %d%%', 'wp-easycart' ),
			);
			$first = true;
			?>
<dialog id="wpec_pv" class="wpec-pv" aria-labelledby="wpec_pv_title" aria-describedby="wpec_pv_desc" data-url="<?php echo esc_url( $url ); ?>" data-words="<?php echo esc_attr( wp_json_encode( $words ) ); ?>">
	<div class="wpec-pe-head">
		<div class="wpec-pe-titles">
			<h2 id="wpec_pv_title" tabindex="-1"><?php esc_html_e( 'Preview on a phone or tablet', 'wp-easycart' ); ?></h2>
			<p id="wpec_pv_desc"><?php esc_html_e( 'This page as shoppers see it, as last saved.', 'wp-easycart' ); ?></p>
		</div>
		<button type="button" class="wpec-pe-x" data-pv="close" aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>"><?php self::icon( 'close' ); ?></button>
	</div>
	<div class="wpec-pv-bar">
		<div class="wpec-pv-devices" role="radiogroup" aria-label="<?php esc_attr_e( 'Screen', 'wp-easycart' ); ?>">
			<?php foreach ( $devices as $key => $device ) { ?>
			<button type="button" class="wpec-pv-device" role="radio" aria-checked="<?php echo $first ? 'true' : 'false'; ?>" tabindex="<?php echo $first ? '0' : '-1'; ?>" data-device="<?php echo esc_attr( $key ); ?>" data-w="<?php echo esc_attr( (int) $device[2] ); ?>" data-h="<?php echo esc_attr( (int) $device[3] ); ?>"><?php self::icon( $device[1] ); ?><span><?php echo esc_html( $device[0] ); ?></span></button>
				<?php
				$first = false;
			}
			?>
		</div>
		<span class="wpec-pv-size" id="wpec_pv_size"></span>
		<a class="wpec-pv-tab" id="wpec_pv_tab" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php self::icon( 'external' ); ?><span><?php esc_html_e( 'Open in a new tab', 'wp-easycart' ); ?></span></a>
	</div>
	<p class="wpec-pv-unsaved" id="wpec_pv_unsaved" hidden><?php self::icon( 'info' ); ?><span><?php esc_html_e( 'Your changes in the panel aren’t saved yet, so they don’t show here.', 'wp-easycart' ); ?></span></p>
	<div class="wpec-pv-stage" id="wpec_pv_stage">
		<div class="wpec-pv-screen" id="wpec_pv_screen"></div>
		<p class="wpec-pv-wait" id="wpec_pv_wait" role="status"></p>
	</div>
</dialog>
			<?php
		}

		/**
		 * Forget the product order arranged for a page ( it sorts as the store does again ).
		 *
		 * @param int $post_id The page.
		 * @return int The rows removed.
		 */
		public static function forget_order( $post_id ) {
			global $wpdb;
			$post_id = (int) $post_id;
			if ( $post_id <= 0 ) {
				return 0;
			}
			$removed = $wpdb->query( $wpdb->prepare( 'DELETE FROM ec_pageoption WHERE post_id = %d AND option_type = %s', $post_id, self::ORDER_KEY ) );
			wp_cache_delete( 'wpeasycart-get-page-options-' . $post_id, 'wpeasycart-page-options' );
			do_action( 'wpeasycart_page_options_updated' );
			/** This action is documented in reset(). */
			do_action( 'wp_easycart_page_options_reset', $post_id, array( self::ORDER_KEY ) );
			return (int) $removed;
		}

		/**
		 * The badge shapes ( tag_type ) with their names, as the product editor's Design section names them.
		 *
		 * @return array shape => words.
		 */
		public static function badge_shapes() {
			return array(
				0 => __( 'No badge', 'wp-easycart' ),
				1 => __( 'Round', 'wp-easycart' ),
				2 => __( 'Square', 'wp-easycart' ),
				3 => __( 'Diagonal', 'wp-easycart' ),
				4 => __( 'Text only', 'wp-easycart' ),
			);
		}

		/**
		 * What a card's gear hands the card design panel: the product's own card settings as saved.
		 *
		 * @param object      $product  An ec_product.
		 * @param string|null $saved_fg The badge words' colour as saved ( ec_product.php draws a readable one in its place ).
		 * @return array
		 */
		public static function card_data( $product, $saved_fg = null ) {
			$hover = (int) $product->image_hover_type;
			$frame = (string) $product->image_effect_type;
			$shape = (int) $product->tag_type;
			$clean = array( 'wp_easycart_product_badge', 'clean_color' );
			$bg    = is_callable( $clean ) ? call_user_func( $clean, $product->tag_bg_color ) : (string) $product->tag_bg_color;
			$fg    = is_callable( $clean ) ? call_user_func( $clean, null !== $saved_fg ? $saved_fg : $product->tag_text_color ) : (string) $product->tag_text_color;
			$count = 0;
			if ( isset( $product->images ) && is_object( $product->images ) ) {
				$images = $product->images->product_images;
				if ( is_array( $images ) ) {
					$count = count( array_filter( $images ) );
				} elseif ( '' !== (string) $images ) {
					$count = count( array_filter( explode( ',', (string) $images ) ) );
				}
				if ( 0 === $count ) {
					foreach ( array( 'image1', 'image2', 'image3', 'image4', 'image5' ) as $slot ) {
						if ( '' !== (string) $product->images->{$slot} ) {
							++$count;
						}
					}
				}
			}
			$second = $count >= 2 || ( isset( $product->images->use_optionitem_images ) && $product->images->use_optionitem_images );
			return array(
				'model'  => (string) $product->model_number,
				'title'  => wp_strip_all_tags( function_exists( 'wp_easycart_language' ) ? wp_easycart_language()->convert_text( $product->title ) : (string) $product->title ),
				'hover'  => ( $hover >= 1 && $hover <= 10 ) ? $hover : 4,
				'frame'  => in_array( $frame, array( 'none', 'border', 'shadow' ), true ) ? $frame : 'none',
				'shape'  => ( $shape >= 0 && $shape <= 4 ) ? $shape : 0,
				'text'   => (string) $product->tag_text,
				'bg'     => '' !== $bg ? $bg : '#000000',
				'fg'     => '' !== $fg ? $fg : '#FFFFFF',
				'second' => $second ? 1 : 0,
				'edit'   => admin_url( 'admin.php?page=wp-easycart-products&subpage=products&product_id=' . (int) $product->product_id . '&ec_admin_form_action=edit&section=design' ),
			);
		}

		/**
		 * A store card's design button ( on the card's photo ) and, the first time, the card design panel.
		 *
		 * @param object      $product  An ec_product.
		 * @param string|null $saved_fg The badge words' colour as saved.
		 */
		public static function print_card_gear( $product, $saved_fg = null ) {
			if ( ! self::can() ) {
				return;
			}
			$data = self::card_data( $product, $saved_fg );
			/* translators: %s: a product's name. */
			$label = sprintf( __( 'Card design: %s', 'wp-easycart' ), $data['title'] );
			?>
<button type="button" class="wpec-pc-gear" data-wpec-pc="<?php echo esc_attr( wp_json_encode( $data ) ); ?>" aria-controls="wpec_pc" aria-haspopup="dialog" aria-label="<?php echo esc_attr( $label ); ?>" title="<?php echo esc_attr( $label ); ?>"><?php self::icon( 'brush' ); ?></button>
			<?php
			self::print_card_panel();
		}

		/**
		 * The card design panel ( once a page ).
		 */
		private static function print_card_panel() {
			if ( self::$card_printed ) {
				return;
			}
			self::$card_printed = true;
			self::enqueue();
			$words  = array(
				'saving'    => __( 'Saving…', 'wp-easycart' ),
				'saved'     => __( 'Saved.', 'wp-easycart' ),
				'failed'    => __( 'That didn’t save. Check that you’re still signed in, then try again.', 'wp-easycart' ),
				'unsaved'   => __( 'Not saved yet', 'wp-easycart' ),
				/* translators: %d: how many characters the badge's words have. */
				'count'     => __( '%d of about 20 characters', 'wp-easycart' ),
				'countNone' => __( 'Short reads best: up to about 20 characters', 'wp-easycart' ),
				/* translators: %d: how many characters the badge's words have. */
				'countLong' => __( '%d characters: a long badge covers the photo', 'wp-easycart' ),
				'readable'  => __( 'Easy to read', 'wp-easycart' ),
				'hard'      => __( 'Hard to read', 'wp-easycart' ),
				'useBlack'  => __( 'Use black words', 'wp-easycart' ),
				'useWhite'  => __( 'Use white words', 'wp-easycart' ),
				'classy'    => __( 'Text only sits on the photo itself, in the words’ color: pick one that reads on the photo.', 'wp-easycart' ),
				'noBadge'   => __( 'This product shows no badge.', 'wp-easycart' ),
				/* translators: %s: a hover effect such as Flip. */
				'second'    => __( '%s shows the product’s second photo, and it has only one, so its card stays still.', 'wp-easycart' ),
				/* translators: 1: the product being edited, 2: the product whose design button was pressed. */
				'askSwitch' => __( 'Save your changes to “%1$s” before you open “%2$s”?', 'wp-easycart' ),
				'askClose'  => __( 'You have changes that aren’t saved.', 'wp-easycart' ),
			);
			$in_use = class_exists( 'wp_easycart_product_badge' ) ? wp_easycart_product_badge::in_use( 0, 6 ) : array();
			$taken  = array();
			foreach ( $in_use as $row ) {
				$taken[] = strtolower( $row['text'] );
			}
			$ideas = array( __( 'New', 'wp-easycart' ), __( 'Best seller', 'wp-easycart' ), __( 'Limited edition', 'wp-easycart' ), __( 'Back soon', 'wp-easycart' ), __( 'Handmade', 'wp-easycart' ), __( 'Gift idea', 'wp-easycart' ) );
			/** This filter is documented in admin/inc/wp_easycart_admin_product_badge.php. */
			$ideas = array_slice(
				array_values(
					array_filter(
						array_map( 'trim', array_map( 'strval', (array) apply_filters( 'wp_easycart_admin_product_badge_ideas', $ideas ) ) ),
						function ( $idea ) use ( $taken ) {
							return '' !== $idea && ! in_array( strtolower( $idea ), $taken, true );
						}
					)
				),
				0,
				6
			);
			?>
<aside id="wpec_pc" class="wpec-pc" role="dialog" aria-labelledby="wpec_pc_title" aria-describedby="wpec_pc_product" hidden data-ajax="<?php echo esc_attr( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp-easycart-save-product-options' ) ); ?>" data-shape="<?php echo esc_attr( class_exists( 'wp_easycart_product_badge' ) ? wp_easycart_product_badge::default_shape() : 1 ); ?>" data-words="<?php echo esc_attr( wp_json_encode( $words ) ); ?>">
	<div class="wpec-pe-head">
		<div class="wpec-pe-titles">
			<h2 id="wpec_pc_title" tabindex="-1"><?php esc_html_e( 'Card design', 'wp-easycart' ); ?></h2>
			<p id="wpec_pc_product"></p>
		</div>
		<button type="button" class="wpec-pe-x" data-pc="close" aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>"><?php self::icon( 'close' ); ?></button>
	</div>
	<div class="wpec-pe-body">
		<section class="wpec-pe-sec" aria-labelledby="wpec_pc_h_badge">
			<h3 id="wpec_pc_h_badge"><?php esc_html_e( 'Badge', 'wp-easycart' ); ?></h3>
			<label class="wpec-pe-field" for="wpec_pc_text"><span><?php esc_html_e( 'Words', 'wp-easycart' ); ?></span></label>
			<input type="text" id="wpec_pc_text" class="wpec-pe-input" maxlength="60" autocomplete="off" aria-describedby="wpec_pc_count" placeholder="<?php esc_attr_e( 'Such as New or Sale', 'wp-easycart' ); ?>" />
			<p class="wpec-pe-hint" id="wpec_pc_count"></p>
			<?php if ( $in_use || $ideas ) { ?>
			<div class="wpec-pc-chips">
				<?php if ( $in_use ) { ?>
				<div class="wpec-pc-chiprow" role="group" aria-labelledby="wpec_pc_h_used">
					<span class="wpec-pc-chiplabel" id="wpec_pc_h_used"><?php esc_html_e( 'In your store', 'wp-easycart' ); ?></span>
					<?php foreach ( $in_use as $row ) { ?>
					<button type="button" class="wpec-pc-chip" data-pc-text="<?php echo esc_attr( $row['text'] ); ?>"><?php echo esc_html( $row['label'] ); ?></button>
					<?php } ?>
				</div>
				<?php } ?>
				<?php if ( $ideas ) { ?>
				<div class="wpec-pc-chiprow" role="group" aria-labelledby="wpec_pc_h_ideas">
					<span class="wpec-pc-chiplabel" id="wpec_pc_h_ideas"><?php esc_html_e( 'Ideas', 'wp-easycart' ); ?></span>
					<?php foreach ( $ideas as $idea ) { ?>
					<button type="button" class="wpec-pc-chip" data-pc-text="<?php echo esc_attr( $idea ); ?>"><?php echo esc_html( $idea ); ?></button>
					<?php } ?>
				</div>
				<?php } ?>
			</div>
			<?php } ?>
			<div class="wpec-pc-shapes" role="radiogroup" aria-label="<?php esc_attr_e( 'Badge shape', 'wp-easycart' ); ?>">
				<?php foreach ( self::badge_shapes() as $shape => $name ) { ?>
				<button type="button" class="wpec-pc-shape" role="radio" aria-checked="false" tabindex="-1" data-shape="<?php echo esc_attr( $shape ); ?>"><?php self::badge_drawing( $shape ); ?><span><?php echo esc_html( $name ); ?></span></button>
				<?php } ?>
			</div>
			<div class="wpec-pe-colors" data-pc-colors>
				<label class="wpec-pe-color"><input type="color" id="wpec_pc_bg" /><span><strong><?php esc_html_e( 'Badge', 'wp-easycart' ); ?></strong><code></code></span></label>
				<label class="wpec-pe-color"><input type="color" id="wpec_pc_fg" /><span><strong><?php esc_html_e( 'Words', 'wp-easycart' ); ?></strong><code></code></span></label>
			</div>
			<p class="wpec-pc-ratio" id="wpec_pc_ratio"><span id="wpec_pc_ratio_text"></span><button type="button" class="wpec-pc-fix" id="wpec_pc_fix" hidden></button></p>
		</section>

		<section class="wpec-pe-sec" aria-labelledby="wpec_pc_h_photo">
			<h3 id="wpec_pc_h_photo"><?php esc_html_e( 'Photo', 'wp-easycart' ); ?></h3>
			<p class="wpec-pe-hint"><?php esc_html_e( 'Point at the card to see its hover effect.', 'wp-easycart' ); ?></p>
			<span class="wpec-pc-label" id="wpec_pc_h_hover"><?php esc_html_e( 'Hover effect', 'wp-easycart' ); ?></span>
			<div class="wpec-pc-hovers" role="radiogroup" aria-labelledby="wpec_pc_h_hover">
				<?php
				$second = class_exists( 'wp_easycart_product_badge' ) ? wp_easycart_product_badge::SECOND_PHOTO : array( 1, 2, 9, 10 );
				foreach ( self::hovers() as $id => $name ) {
					?>
				<button type="button" class="wpec-pc-hover" role="radio" aria-checked="false" tabindex="-1" data-hover="<?php echo esc_attr( $id ); ?>"<?php echo in_array( (int) $id, $second, true ) ? ' data-second="1"' : ''; ?>><span><?php echo esc_html( $name ); ?></span>
					<?php
					if ( in_array( (int) $id, $second, true ) ) {
						?>
					<small><?php esc_html_e( '2nd photo', 'wp-easycart' ); ?></small><?php } ?></button>
				<?php } ?>
			</div>
			<p class="wpec-pc-warn" id="wpec_pc_second" hidden></p>
			<span class="wpec-pc-label" id="wpec_pc_h_frame"><?php esc_html_e( 'Frame', 'wp-easycart' ); ?></span>
			<div class="wpec-pe-seg" role="radiogroup" aria-labelledby="wpec_pc_h_frame">
				<?php foreach ( self::frames() as $key => $name ) { ?>
				<button type="button" role="radio" aria-checked="false" tabindex="-1" data-frame="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( 'none' === $key ? __( 'None', 'wp-easycart' ) : $name ); ?></button>
				<?php } ?>
			</div>
		</section>

		<section class="wpec-pe-sec wpec-pe-more" aria-label="<?php esc_attr_e( 'More', 'wp-easycart' ); ?>">
			<ul>
				<li><a class="wpec-pe-link" id="wpec_pc_edit" href="#" target="_blank" rel="noopener"><?php self::icon( 'external' ); ?><span><?php esc_html_e( 'Open in the product editor', 'wp-easycart' ); ?></span><span class="wpec-pe-sr"><?php esc_html_e( '( opens in a new tab )', 'wp-easycart' ); ?></span></a></li>
				<li><a class="wpec-pe-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=design' ) ); ?>" target="_blank" rel="noopener"><?php self::icon( 'settings' ); ?><span><?php esc_html_e( 'All design settings', 'wp-easycart' ); ?></span><span class="wpec-pe-sr"><?php esc_html_e( '( opens in a new tab )', 'wp-easycart' ); ?></span></a></li>
			</ul>
		</section>
	</div>
	<div class="wpec-pe-foot">
		<p class="wpec-pe-note" role="status" aria-live="polite"></p>
		<div class="wpec-pe-ask" hidden>
			<p id="wpec_pc_ask_text"><?php esc_html_e( 'You have changes that aren’t saved.', 'wp-easycart' ); ?></p>
			<div class="wpec-pe-row">
				<button type="button" class="wpec-pe-btn is-primary" data-pc="ask-save"><?php esc_html_e( 'Save', 'wp-easycart' ); ?></button>
				<button type="button" class="wpec-pe-btn" data-pc="discard"><?php esc_html_e( 'Discard changes', 'wp-easycart' ); ?></button>
				<button type="button" class="wpec-pe-btn is-quiet" data-pc="keep"><?php esc_html_e( 'Keep editing', 'wp-easycart' ); ?></button>
			</div>
		</div>
		<div class="wpec-pe-actions">
			<button type="button" class="wpec-pe-btn" data-pc="cancel"><?php esc_html_e( 'Cancel', 'wp-easycart' ); ?></button>
			<button type="button" class="wpec-pe-btn is-primary" data-pc="save"><?php esc_html_e( 'Save', 'wp-easycart' ); ?></button>
		</div>
	</div>
</aside>
			<?php
		}

		/**
		 * The store's sort orders by their number ( ec_filter::get_order_by_query() ), for the arrange window's note.
		 *
		 * @return array number => words.
		 */
		private static function sort_names() {
			return array(
				1 => __( 'Price, low to high', 'wp-easycart' ),
				2 => __( 'Price, high to low', 'wp-easycart' ),
				3 => __( 'Name, A to Z', 'wp-easycart' ),
				4 => __( 'Name, Z to A', 'wp-easycart' ),
				5 => __( 'Newest first', 'wp-easycart' ),
				6 => __( 'Best rated', 'wp-easycart' ),
				7 => __( 'Most viewed', 'wp-easycart' ),
				8 => __( 'Oldest first', 'wp-easycart' ),
			);
		}

		/**
		 * Whether shoppers see an arranged order, in words ( '' while the store sorts by Default order ).
		 *
		 * @return string
		 */
		public static function arrange_note() {
			$sort = (int) get_option( 'ec_option_default_store_filter' );
			if ( $sort <= 0 ) {
				return '';
			}
			$names = self::sort_names();
			$name  = isset( $names[ $sort ] ) ? $names[ $sort ] : __( 'another order', 'wp-easycart' );
			if ( get_option( 'ec_option_show_sort_box' ) && get_option( 'ec_option_product_filter_0' ) ) {
				/* translators: %s: a sort order such as Price, low to high. */
				return sprintf( __( 'Your store sorts by %s first, so shoppers see this order only when they choose Default order in the sort menu.', 'wp-easycart' ), $name );
			}
			/* translators: %s: a sort order such as Price, low to high. */
			return sprintf( __( 'Shoppers don’t see this order yet: your store sorts by %s, and its sort menu doesn’t offer Default order.', 'wp-easycart' ), $name );
		}

		/**
		 * The window that arranges the products of a store page or a category ( once a page ).
		 *
		 * @param array $args post_id, rows ( the page's products in the order they show: get_products_no_limit() ),
		 *                    page_options ( ec_db::get_page_options() ).
		 */
		public static function print_arrange( $args ) {
			if ( self::$order_printed || ! self::can() ) {
				return;
			}
			$args    = wp_parse_args(
				$args,
				array(
					'post_id'      => 0,
					'rows'         => array(),
					'page_options' => null,
				)
			);
			$post_id = (int) $args['post_id'];
			$rows    = is_array( $args['rows'] ) ? $args['rows'] : array();
			if ( $post_id <= 0 ) {
				return;
			}
			self::$order_printed = true;
			self::enqueue();
			$has_order = is_object( $args['page_options'] ) && isset( $args['page_options']->{self::ORDER_KEY} ) && '' !== (string) $args['page_options']->{self::ORDER_KEY} && '[]' !== (string) $args['page_options']->{self::ORDER_KEY};
			$note      = self::arrange_note();
			$words     = array(
				'saving'   => __( 'Saving…', 'wp-easycart' ),
				'failed'   => __( 'That didn’t save. Check that you’re still signed in, then try again.', 'wp-easycart' ),
				'unsaved'  => __( 'Not saved yet', 'wp-easycart' ),
				'clearing' => __( 'Going back to the store’s order…', 'wp-easycart' ),
				'reload'   => __( 'Saved. Reloading the page…', 'wp-easycart' ),
				/* translators: 1: a product's name, 2: its place, 3: how many products. */
				'moved'    => __( '%1$s moved to %2$d of %3$d.', 'wp-easycart' ),
				/* translators: %d: how many products. */
				'found'    => __( '%d found', 'wp-easycart' ),
				'none'     => __( 'No product matches.', 'wp-easycart' ),
			);
			$thumbs    = class_exists( 'wp_easycart_product_image' ) && method_exists( 'wp_easycart_product_image', 'main_url' );
			?>
<dialog id="wpec_po" class="wpec-po" aria-labelledby="wpec_po_title" aria-describedby="wpec_po_desc" data-ajax="<?php echo esc_attr( admin_url( 'admin-ajax.php' ) ); ?>" data-post-id="<?php echo esc_attr( $post_id ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp-easycart-save-product-order' ) ); ?>" data-nonce-reset="<?php echo esc_attr( wp_create_nonce( 'wp-easycart-reset-page-options' ) ); ?>" data-words="<?php echo esc_attr( wp_json_encode( $words ) ); ?>" data-has-order="<?php echo $has_order ? '1' : '0'; ?>">
	<div class="wpec-pe-head">
		<div class="wpec-pe-titles">
			<h2 id="wpec_po_title" tabindex="-1"><?php esc_html_e( 'Arrange products', 'wp-easycart' ); ?></h2>
			<p id="wpec_po_desc"><?php esc_html_e( 'The order shoppers see on this page when it’s sorted by Default order.', 'wp-easycart' ); ?></p>
		</div>
		<button type="button" class="wpec-pe-x" data-po="close" aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>"><?php self::icon( 'close' ); ?></button>
	</div>
			<?php if ( '' !== $note ) { ?>
	<p class="wpec-po-warn"><?php self::icon( 'info' ); ?><span><?php echo esc_html( $note ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=products&highlight=ec_option_default_store_filter' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Change the default sort', 'wp-easycart' ); ?><span class="wpec-pe-sr"><?php esc_html_e( '( opens in a new tab )', 'wp-easycart' ); ?></span></a></span></p>
	<?php } ?>
	<div class="wpec-po-tools">
			<?php if ( count( $rows ) > 8 ) { ?>
		<label class="wpec-po-find"><?php self::icon( 'search' ); ?><span class="wpec-pe-sr"><?php esc_html_e( 'Find a product', 'wp-easycart' ); ?></span><input type="search" id="wpec_po_find" autocomplete="off" placeholder="<?php esc_attr_e( 'Find a product', 'wp-easycart' ); ?>" aria-describedby="wpec_po_found" /></label>
		<span class="wpec-po-found" id="wpec_po_found" aria-live="polite"></span>
		<?php } ?>
		<label class="wpec-po-start"><span><?php esc_html_e( 'Start from', 'wp-easycart' ); ?></span>
			<select id="wpec_po_start" class="wpec-pe-select">
				<option value=""><?php esc_html_e( 'Choose an order…', 'wp-easycart' ); ?></option>
				<option value="az"><?php esc_html_e( 'Name, A to Z', 'wp-easycart' ); ?></option>
				<option value="za"><?php esc_html_e( 'Name, Z to A', 'wp-easycart' ); ?></option>
				<option value="low"><?php esc_html_e( 'Price, low to high', 'wp-easycart' ); ?></option>
				<option value="high"><?php esc_html_e( 'Price, high to low', 'wp-easycart' ); ?></option>
				<option value="new"><?php esc_html_e( 'Newest first', 'wp-easycart' ); ?></option>
				<option value="old"><?php esc_html_e( 'Oldest first', 'wp-easycart' ); ?></option>
			</select>
		</label>
	</div>
	<p class="wpec-po-help" id="wpec_po_keys"><?php esc_html_e( 'Drag a product by its handle, or use its arrows. With the handle focused, the Up and Down keys move it, Home and End to the top or bottom.', 'wp-easycart' ); ?></p>
	<ol class="wpec-po-list" id="wpec_po_list">
			<?php
			$at = 0;
			foreach ( $rows as $row ) {
				$row   = (array) $row;
				$model = isset( $row['model_number'] ) ? (string) $row['model_number'] : '';
				if ( '' === $model ) {
					continue;
				}
				++$at;
				$title = wp_strip_all_tags( function_exists( 'wp_easycart_language' ) ? wp_easycart_language()->convert_text( isset( $row['title'] ) ? $row['title'] : '' ) : (string) $row['title'] );
				$thumb = '';
				if ( $thumbs ) {
					$photo_row = $row;
					/* One query a page: per-option pictures are left to the product's own ( option_rows would ask once a product ). */
					$thumb = (string) wp_easycart_product_image::main_url( (object) $photo_row, 'thumbnail', array() );
				}
				?>
		<li class="wpec-po-row" data-model="<?php echo esc_attr( $model ); ?>" data-title="<?php echo esc_attr( $title ); ?>" data-price="<?php echo esc_attr( isset( $row['price'] ) ? (float) $row['price'] : 0 ); ?>" data-id="<?php echo esc_attr( isset( $row['product_id'] ) ? (int) $row['product_id'] : 0 ); ?>">
			<button type="button" class="wpec-po-handle" aria-describedby="wpec_po_keys" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: a product's name. */ __( 'Move %s', 'wp-easycart' ), $title ) ); ?>"><?php self::icon( 'grip' ); ?></button>
			<span class="wpec-po-pos" aria-hidden="true"><?php echo esc_html( $at ); ?></span>
				<?php if ( '' !== $thumb ) { ?>
			<img class="wpec-po-thumb" src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy" decoding="async" width="40" height="40" />
			<?php } else { ?>
			<span class="wpec-po-thumb is-empty" aria-hidden="true"></span>
			<?php } ?>
			<span class="wpec-po-name"><strong><?php echo esc_html( $title ); ?></strong><small><?php echo esc_html( $model ); ?></small></span>
			<span class="wpec-po-moves">
				<button type="button" data-po="top" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: a product's name. */ __( 'Move %s to the top', 'wp-easycart' ), $title ) ); ?>" title="<?php esc_attr_e( 'To the top', 'wp-easycart' ); ?>"><?php self::icon( 'top' ); ?></button>
				<button type="button" data-po="up" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: a product's name. */ __( 'Move %s up', 'wp-easycart' ), $title ) ); ?>" title="<?php esc_attr_e( 'Up', 'wp-easycart' ); ?>"><?php self::icon( 'up' ); ?></button>
				<button type="button" data-po="down" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: a product's name. */ __( 'Move %s down', 'wp-easycart' ), $title ) ); ?>" title="<?php esc_attr_e( 'Down', 'wp-easycart' ); ?>"><?php self::icon( 'down' ); ?></button>
			</span>
		</li>
			<?php } ?>
	</ol>
	<p class="wpec-po-none" id="wpec_po_none" hidden><?php esc_html_e( 'No product matches.', 'wp-easycart' ); ?></p>
	<p class="wpec-pe-sr" id="wpec_po_live" aria-live="assertive"></p>
	<div class="wpec-pe-foot">
		<p class="wpec-pe-note" role="status" aria-live="polite"></p>
		<div class="wpec-pe-ask" id="wpec_po_clear_ask" hidden>
			<p><?php esc_html_e( 'This page goes back to sorting its products as your store does.', 'wp-easycart' ); ?></p>
			<div class="wpec-pe-row">
				<button type="button" class="wpec-pe-btn is-primary" data-po="clear"><?php esc_html_e( 'Clear the arranged order', 'wp-easycart' ); ?></button>
				<button type="button" class="wpec-pe-btn is-quiet" data-po="clear-cancel"><?php esc_html_e( 'Keep it', 'wp-easycart' ); ?></button>
			</div>
		</div>
		<div class="wpec-pe-ask" id="wpec_po_close_ask" hidden>
			<p><?php esc_html_e( 'You have changes that aren’t saved.', 'wp-easycart' ); ?></p>
			<div class="wpec-pe-row">
				<button type="button" class="wpec-pe-btn is-primary" data-po="ask-save"><?php esc_html_e( 'Save order', 'wp-easycart' ); ?></button>
				<button type="button" class="wpec-pe-btn" data-po="discard"><?php esc_html_e( 'Discard changes', 'wp-easycart' ); ?></button>
				<button type="button" class="wpec-pe-btn is-quiet" data-po="keep"><?php esc_html_e( 'Keep editing', 'wp-easycart' ); ?></button>
			</div>
		</div>
		<div class="wpec-pe-actions">
			<?php if ( $has_order ) { ?>
			<button type="button" class="wpec-pe-btn is-quiet wpec-po-clearbtn" data-po="clear-ask"><?php self::icon( 'undo' ); ?><?php esc_html_e( 'Use the store’s order', 'wp-easycart' ); ?></button>
			<?php } ?>
			<button type="button" class="wpec-pe-btn" data-po="close"><?php esc_html_e( 'Cancel', 'wp-easycart' ); ?></button>
			<button type="button" class="wpec-pe-btn is-primary" data-po="save"><?php esc_html_e( 'Save order', 'wp-easycart' ); ?></button>
		</div>
	</div>
</dialog>
			<?php
		}

		/**
		 * The button in the store page's sort bar that opens the arrange window.
		 */
		public static function print_arrange_button() {
			if ( ! self::can() ) {
				return;
			}
			?>
<div class="ec_product_admin_reorder_button_holder wpec-po-holder"><button type="button" class="wpec-po-open" aria-haspopup="dialog" aria-controls="wpec_po"><?php self::icon( 'arrange' ); ?><span><?php esc_html_e( 'Arrange products', 'wp-easycart' ); ?></span></button></div>
			<?php
		}

		/**
		 * A drawing of a badge shape on a card.
		 *
		 * @param int $shape 0–4.
		 */
		private static function badge_drawing( $shape ) {
			$shapes = array(
				0 => '<path d="M20 12l24 24M44 12L20 36" class="x"/>',
				1 => '<circle cx="46" cy="12" r="8" class="b"/>',
				2 => '<rect x="10" y="7" width="18" height="8" rx="1" class="b"/>',
				3 => '<path d="M36 4h10l14 14v10z" class="b"/>',
				4 => '<rect x="10" y="8" width="20" height="4" rx="2" class="t"/>',
			);
			echo '<svg class="wpec-pc-badgedraw" viewBox="0 0 64 44" aria-hidden="true" focusable="false"><rect x="4" y="4" width="56" height="36" rx="4" class="p"/>' . $shapes[ isset( $shapes[ $shape ] ) ? $shape : 0 ] . '</svg>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup.
		}
		/**
		 * A drawing of a store card style.
		 *
		 * @param int $type 1–6.
		 */
		private static function card_drawing( $type ) {
			$shapes = array(
				1 => '<rect x="10" y="7" width="44" height="18" rx="2" class="p"/><rect x="21" y="29" width="22" height="3" rx="1.5"/><rect x="26" y="34" width="12" height="3" rx="1.5" class="m"/><rect x="10" y="40" width="44" height="5" rx="1.5" class="b"/>',
				2 => '<rect x="10" y="7" width="44" height="18" rx="2" class="p"/><rect x="10" y="29" width="24" height="3" rx="1.5"/><rect x="10" y="34" width="12" height="3" rx="1.5" class="m"/><rect x="10.5" y="39.5" width="19" height="6" rx="1.5" class="o"/>',
				3 => '<rect x="10" y="7" width="44" height="18" rx="2" class="p"/><rect x="21" y="29" width="22" height="3" rx="1.5"/><rect x="26" y="34" width="12" height="3" rx="1.5" class="m"/><rect x="10.5" y="39.5" width="43" height="5" rx="1.5" class="d"/><path d="M32 38v-2" class="a"/>',
				4 => '<rect x="10" y="7" width="44" height="18" rx="2" class="p"/><rect x="18" y="29" width="28" height="3" rx="1.5"/><rect x="10" y="40" width="14" height="3" rx="1.5" class="m"/><rect x="32" y="38" width="22" height="7" rx="1.5" class="b"/>',
				5 => '<rect x="10" y="7" width="44" height="26" rx="2" class="p"/><rect x="10.5" y="27.5" width="43" height="5" rx="1.5" class="d"/><rect x="21" y="36" width="22" height="3" rx="1.5"/><rect x="26" y="41" width="12" height="3" rx="1.5" class="m"/>',
				6 => '<rect x="8" y="8" width="18" height="34" rx="2" class="p"/><rect x="30" y="9" width="24" height="3" rx="1.5"/><rect x="30" y="15" width="12" height="3" rx="1.5" class="m"/><rect x="30" y="21" width="22" height="2" rx="1" class="t"/><rect x="30" y="25" width="18" height="2" rx="1" class="t"/><rect x="30" y="36" width="16" height="6" rx="1.5" class="b"/>',
			);
			echo '<svg class="wpec-pe-card" viewBox="0 0 64 52" aria-hidden="true" focusable="false"><rect x="2.5" y="2.5" width="59" height="47" rx="4" class="f"/>' . $shapes[ isset( $shapes[ $type ] ) ? $type : 1 ] . '</svg>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup.
		}

		/**
		 * A line icon in the words' color.
		 *
		 * @param string $name The icon.
		 */
		private static function icon( $name ) {
			$paths = array(
				'sliders'            => '<path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/>',
				'close'              => '<path d="M6 6l12 12M18 6L6 18"/>',
				'undo'               => '<path d="M9 14L4 9l5-5"/><path d="M4 9h11a5 5 0 0 1 0 10h-3"/>',
				'screen-desktop'     => '<rect x="3" y="4" width="18" height="12" rx="1.5"/><path d="M9 20h6M12 16v4"/>',
				'screen-laptop'      => '<rect x="5" y="5" width="14" height="10" rx="1.5"/><path d="M3 19h18"/>',
				'screen-tablet_wide' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M11 18h2"/>',
				'screen-tablet'      => '<rect x="3" y="7" width="18" height="10" rx="2"/><path d="M18 11v2"/>',
				'screen-smartphone'  => '<rect x="7" y="3" width="10" height="18" rx="2"/><path d="M11 18h2"/>',
				'phone-side'         => '<rect x="3" y="8" width="18" height="9" rx="2"/><path d="M18 11.5v2"/>',
				'arrange'            => '<path d="M8 4v16M4 8l4-4 4 4M16 20V4M12 16l4 4 4-4"/>',
				'devices'            => '<rect x="3" y="5" width="13" height="10" rx="1.5"/><rect x="15" y="9" width="6" height="11" rx="1.5"/><path d="M6 19h6"/>',
				'settings'           => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M4.9 19.1L7 17M17 7l2.1-2.1"/>',
				'hide'               => '<path d="M3 3l18 18"/><path d="M10.6 5.1A10 10 0 0 1 12 5c5 0 9 4.5 10 7a13 13 0 0 1-3.2 4.2M6.6 6.6C4.4 8 2.8 10.2 2 12c1 2.5 5 7 10 7a9.9 9.9 0 0 0 5.4-1.6"/>',
				'brush'              => '<path d="M14.5 4.5l5 5L10 19H5v-5z"/><path d="M12.5 6.5l5 5"/>',
				'external'           => '<path d="M14 4h6v6M20 4l-9 9"/><path d="M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
				'grip'               => '<circle cx="9" cy="6" r="1.2"/><circle cx="15" cy="6" r="1.2"/><circle cx="9" cy="12" r="1.2"/><circle cx="15" cy="12" r="1.2"/><circle cx="9" cy="18" r="1.2"/><circle cx="15" cy="18" r="1.2"/>',
				'up'                 => '<path d="M6 15l6-6 6 6"/>',
				'down'               => '<path d="M6 9l6 6 6-6"/>',
				'top'                => '<path d="M5 5h14M7 14l5-5 5 5M12 9v11"/>',
				'search'             => '<circle cx="11" cy="11" r="6"/><path d="M20 20l-4.5-4.5"/>',
				'info'               => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
			);
			if ( ! isset( $paths[ $name ] ) ) {
				return;
			}
			echo '<svg class="wpec-pe-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup.
		}

		/**
		 * The panel's styles and script ( only when it prints ).
		 */
		public static function enqueue() {
			wp_enqueue_style( 'wpeasycart_page_editor_css', plugins_url( 'wp-easycart/design/theme/base-responsive-v3/ec-page-editor.css', EC_PLUGIN_DIRECTORY ), array(), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wpeasycart_page_editor_js', plugins_url( 'wp-easycart/design/theme/base-responsive-v3/ec-page-editor.js', EC_PLUGIN_DIRECTORY ), array( 'jquery' ), EC_CURRENT_VERSION, true );
		}
	}

	/* 6.0.9-card-design-effects: the device preview's frame shows no admin bar. */
	add_filter( 'show_admin_bar', array( 'wp_easycart_page_editor', 'device_admin_bar' ), 99 );

endif;
