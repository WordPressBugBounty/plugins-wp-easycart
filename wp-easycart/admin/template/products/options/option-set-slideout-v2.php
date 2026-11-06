<?php
/**
 * WP EasyCart — the option builder window ( V2; the Create Option Set slideout until 6.0.7 ).
 *
 * One window makes, picks and changes option sets ( 6.0.7, plan and D1–D9: https://claude.ai/artifact/PKnM67TKbwkAus7YGRfqcQ ).
 * option-set-slideout-v2.js sets data-mode on #ecosv2_box:
 *   new   make a set: how shoppers choose, what each choice does, its name and choices. From the Option sets list it is saved for
 *         every product; from a product it asks who uses it ( #ecosv2_scope: only this product or the store's option sets ).
 *   pick  from a product: "Use one you already have" ( #ecosv2_pick ), the store's sets with their choices and how many products
 *         use each.
 *   edit  from a product: change one of its options; a set other products use asks who the change is for ( #ecosv2_for ).
 * Beside the form ( .ecosv2-side ): the product page preview and what the change does ( #ecosv2_impact ).
 * data-origin product | standalone, as before. Every id the older slideout had is kept.
 *
 * Types:
 *   free  → basic-combo ( Dropdown ), basic-swatch ( Swatches )
 *   PRO   → modifiers: text, textarea, number, file, radio, checkbox, grid,
 *           date, dimensions1, dimensions2; and 6.0.5 combo / swatch: Dropdown and
 *           Swatches whose choices add to the item ( #ecosv2_kind, "What each choice
 *           does" ) instead of making variations
 *
 * @since 6.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$is_pro     = ( '' === apply_filters( 'wp_easycart_admin_lock_icon', 'locked' ) );
/* 6.0.5: the store's symbol and weight unit ( ec_option_currency_symbol and ec_option_weight_unit are never saved ). */
$currency   = function_exists( 'wp_easycart_admin_money_format' ) ? wp_easycart_admin_money_format()['symbol'] : (string) get_option( 'ec_option_currency', '$' );
$weight_u   = function_exists( 'wp_easycart_admin_weight_unit' ) ? wp_easycart_admin_weight_unit() : 'lb';
$lock_svg   = '<svg class="ecosv2-lock-icon" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="3" y="7" width="10" height="7" rx="1.5"/><path d="M5 7V5a3 3 0 016 0v2"/></svg>';

$icons = array(
	'basic-combo'  => '<rect x="3" y="6" width="18" height="12" rx="2"/><path d="M8 12h5M16 11l1.5 1.5L16 14"/>',
	'basic-swatch' => '<circle cx="8" cy="9" r="3.5"/><circle cx="16" cy="9" r="3.5"/><circle cx="12" cy="16" r="3.5"/>',
	'text'         => '<path d="M4 7h16M4 12h10M4 17h7"/>',
	'textarea'     => '<rect x="4" y="5" width="16" height="14" rx="2"/><path d="M8 10h8M8 14h5"/>',
	'number'       => '<path d="M5 9h14M5 15h14M10 4L8 20M16 4l-2 16"/>',
	'file'         => '<path d="M12 16V4M7 9l5-5 5 5M4 20h16"/>',
	'radio'        => '<circle cx="7" cy="8" r="3"/><circle cx="7" cy="16" r="3"/><circle cx="7" cy="8" r="1" fill="currentColor"/><path d="M13 8h7M13 16h7"/>',
	'checkbox'     => '<rect x="4" y="5" width="6" height="6" rx="1.5"/><path d="M5.5 8l1.5 1.5L9.5 6.5M4 15h6M13 8h7M13 16h7"/>',
	'grid'         => '<rect x="4" y="4" width="16" height="16" rx="2"/><path d="M4 12h16M12 4v16"/>',
	'date'         => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10h16M8 3v4M16 3v4"/>',
	'dimensions1'  => '<path d="M4 20L20 4M4 20h6M4 20v-6M20 4h-6M20 4v6"/>',
	'dimensions2'  => '<path d="M4 20L20 4M4 20h6M4 20v-6M20 4h-6M20 4v6M9 15l1-1"/>',
);
$free_types = array(
	'basic-combo'  => array( __( 'Dropdown', 'wp-easycart' ), __( 'One pick from a list', 'wp-easycart' ) ),
	'basic-swatch' => array( __( 'Swatches', 'wp-easycart' ), __( 'Tap a chip or photo', 'wp-easycart' ) ),
);
$pro_types = array(
	'text'        => array( __( 'Text field', 'wp-easycart' ), __( 'Single line', 'wp-easycart' ) ),
	'textarea'    => array( __( 'Text area', 'wp-easycart' ), __( 'Multi-line', 'wp-easycart' ) ),
	'number'      => array( __( 'Number', 'wp-easycart' ), __( 'Min · max · step', 'wp-easycart' ) ),
	'file'        => array( __( 'File upload', 'wp-easycart' ), __( 'Artwork, photos', 'wp-easycart' ) ),
	'radio'       => array( __( 'Radio group', 'wp-easycart' ), __( 'One visible pick', 'wp-easycart' ) ),
	'checkbox'    => array( __( 'Checkboxes', 'wp-easycart' ), __( 'Pick several', 'wp-easycart' ) ),
	'grid'        => array( __( 'Quantity grid', 'wp-easycart' ), __( 'Qty per choice', 'wp-easycart' ) ),
	'date'        => array( __( 'Date', 'wp-easycart' ), __( 'Pickup, event…', 'wp-easycart' ) ),
	'dimensions1' => array( __( 'Dimensions', 'wp-easycart' ), __( 'Whole inches', 'wp-easycart' ) ),
	'dimensions2' => array( __( 'Dimensions, fine', 'wp-easycart' ), __( 'Sub-inch', 'wp-easycart' ) ),
);
$type_hints = array(
	'basic-combo'  => __( 'A dropdown of variations: every choice can carry its own SKU suffix, price, weight and stock.', 'wp-easycart' ),
	/* 6.0.5: Dropdown and Swatches as modifiers ( Matt: the builder should ask; option types combo / swatch ). */
	'combo'        => __( 'A dropdown modifier: every choice can add to the price or weight, with no stock of its own.', 'wp-easycart' ),
	'swatch'       => __( 'Swatches as a modifier: each chip can add to the price or weight, with no stock of its own. Give each chip a color or a photo.', 'wp-easycart' ),
	'basic-swatch' => $is_pro ? __( 'Swatches show as chips; give each chip a color or a photo.', 'wp-easycart' ) : sprintf( /* translators: %s: plan name ( Pro/Premium, Pro or Premium ). */ __( 'Swatches show as chips; give each chip a color. Photo swatches come with %s.', 'wp-easycart' ), wp_easycart_admin_edition::plan_name() ),
	'text'         => __( 'A modifier: shoppers type something. It can add a price but never changes stock.', 'wp-easycart' ),
	'textarea'     => __( 'Multi-line text for longer messages or instructions.', 'wp-easycart' ),
	'number'       => __( 'A numeric input with optional minimum, maximum and step.', 'wp-easycart' ),
	'file'         => __( 'Shoppers upload a file with their order — artwork, a photo, a document.', 'wp-easycart' ),
	'radio'        => __( 'Like a dropdown, but every choice is visible at once.', 'wp-easycart' ),
	'checkbox'     => __( 'Shoppers can tick several choices; each has its own price.', 'wp-easycart' ),
	'grid'         => __( 'A quantity box per choice — e.g. 3 small, 2 large — in one line item.', 'wp-easycart' ),
	'date'         => __( 'A date picker, for pickup or event dates.', 'wp-easycart' ),
	'dimensions1'  => __( 'Width × height in whole inches, priced per unit area.', 'wp-easycart' ),
	'dimensions2'  => __( 'Width × height with fractions of an inch, priced per unit area.', 'wp-easycart' ),
);

if ( ! function_exists( 'ecosv2_tile' ) ) :
function ecosv2_tile( $type, $label, $desc, $icon_path, $on = false, $locked = false ) {
	$cls = 'ecosv2-tile' . ( $on ? ' is-on' : '' ) . ( $locked ? ' is-locked' : '' );
	$click = $locked ? 'ecdv2_upsell( { context: \'products\', feature: \'modifiers\' } ); return false;' : 'ecosv2_set_type( this );';
	echo '<button type="button" class="' . esc_attr( $cls ) . '" data-type="' . esc_attr( $type ) . '" onclick="' . $click . '">';
	if ( $locked ) {
		echo '<span class="ecosv2-pill">' . esc_html( wp_easycart_admin_edition::badge( 'pro' ) ) . '</span>';
	}
	echo '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">' . $icon_path . '</svg>';
	echo '<strong>' . esc_html( $label ) . '</strong><span>' . esc_html( $desc ) . '</span>';
	echo '</button>';
}
endif;
?>
<div class="ecosv2-overlay" id="ecosv2_box" data-origin="standalone" data-mode="new" data-type="basic-combo" data-pro="<?php echo $is_pro ? '1' : '0'; ?>" data-type-hints="<?php echo esc_attr( wp_json_encode( $type_hints ) ); ?>" style="display:none;">
<div class="ecosv2" role="dialog" aria-modal="true" aria-labelledby="ecosv2_title">
	<input type="hidden" id="wp_easycart_optionset_quick_edit_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wp-easycart-optionset-quick-edit' ) ); ?>" />
	<div class="ecosv2-loader" id="ecosv2_loader"><span class="ecosv2-spinner"></span></div>

	<header class="ecosv2-header">
		<div class="ecosv2-header-text">
			<button type="button" class="ecosv2-back" id="ecosv2_back_product" data-origin-only="product" onclick="ecosv2_close();" hidden>
				<svg viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M7.5 2.5L4 6l3.5 3.5"/></svg><?php esc_html_e( 'Back to product', 'wp-easycart' ); ?>
			</button>
			<div class="ecosv2-eyebrow"><span id="ecosv2_eyebrow"><?php esc_html_e( 'New option set', 'wp-easycart' ); ?></span><?php if ( $is_pro ) : ?><span class="ecosv2-pill ecosv2-pill-active"><?php echo esc_html( wp_easycart_admin_edition::badge( 'pro' ) ); ?></span><?php endif; ?></div>
			<div class="ecosv2-title-row">
				<h2 class="ecosv2-title" id="ecosv2_title"><?php esc_html_e( 'Create an option set', 'wp-easycart' ); ?></h2>
				<span class="ecosv2-tags" id="ecosv2_tags"></span>
			</div>
			<div class="ecosv2-sub">
				<span data-origin-only="product" id="ecosv2_sub_product"></span>
				<span data-origin-only="standalone" id="ecosv2_sub_standalone"><?php esc_html_e( 'Reusable on any product — size, color, flavor, anything with a fixed list of choices.', 'wp-easycart' ); ?></span>
			</div>
		</div>
		<button type="button" class="ecosv2-x" onclick="ecosv2_close();" aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>"><svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 4l8 8M12 4l-8 8"/></svg></button>
	</header>

	<div class="ecosv2-body">
	<div class="ecosv2-main">

		<?php /* 6.0.7: from a product, use one the store has or make a new one ( the New category window's choice cards ). */ ?>
		<div class="ecosv2-paths" id="ecosv2_paths" role="radiogroup" aria-label="<?php esc_attr_e( 'How to add it', 'wp-easycart' ); ?>" hidden>
			<button type="button" class="ecosv2-path" role="radio" aria-checked="true" data-mode="pick"><span class="ecosv2-dot" aria-hidden="true"></span><span><b><?php esc_html_e( 'Use one you already have', 'wp-easycart' ); ?></b><small><?php esc_html_e( 'Your option sets and modifiers, as they are. A shared one stays shared.', 'wp-easycart' ); ?></small></span></button>
			<button type="button" class="ecosv2-path" role="radio" aria-checked="false" data-mode="new"><span class="ecosv2-dot" aria-hidden="true"></span><span><b><?php esc_html_e( 'Make a new one', 'wp-easycart' ); ?></b><small><?php esc_html_e( 'Pick how shoppers choose, name it and add its choices.', 'wp-easycart' ); ?></small></span></button>
		</div>

		<!-- ======================== USE ONE YOU HAVE ===================== -->
		<section class="ecosv2-section" id="ecosv2_pick">
			<div class="ecosv2-pick-bar">
				<label class="screen-reader-text" for="ecosv2_pick_q"><?php esc_html_e( 'Search option sets and modifiers', 'wp-easycart' ); ?></label>
				<input type="search" class="ecv2-input" id="ecosv2_pick_q" autocomplete="off" placeholder="<?php esc_attr_e( 'Search option sets, modifiers or choices', 'wp-easycart' ); ?>" />
				<div class="ecosv2-pills" id="ecosv2_pick_kinds" role="group" aria-label="<?php esc_attr_e( 'Show', 'wp-easycart' ); ?>">
					<button type="button" data-kind="all" aria-pressed="true"><?php esc_html_e( 'All', 'wp-easycart' ); ?> <span></span></button>
					<button type="button" data-kind="variation" aria-pressed="false"><?php esc_html_e( 'Variation sets', 'wp-easycart' ); ?> <span></span></button>
					<button type="button" data-kind="modifier" aria-pressed="false"><?php esc_html_e( 'Modifiers', 'wp-easycart' ); ?> <span></span></button>
				</div>
			</div>
			<p class="ecosv2-note" id="ecosv2_pick_hint"></p>
			<div class="ecosv2-pick-list" id="ecosv2_pick_list" aria-live="polite"></div>
			<button type="button" class="ecv2-btn ecv2-btn-sm" id="ecosv2_pick_more" hidden><?php esc_html_e( 'Show more', 'wp-easycart' ); ?></button>
		</section>

		<div id="ecosv2_build">
		<!-- ============================ TYPE ============================ -->
		<section class="ecosv2-section" id="ecosv2_type_sec">
			<div class="ecosv2-section-head"><?php esc_html_e( 'How shoppers choose', 'wp-easycart' ); ?></div>
			<div class="ecosv2-tiles">
				<?php foreach ( $free_types as $t => $l ) { ecosv2_tile( $t, $l[0], $l[1], $icons[ $t ], 'basic-combo' === $t ); } ?>
				<?php if ( ! $is_pro ) : ?>
					<?php ecosv2_tile( 'text', __( 'Text field', 'wp-easycart' ), __( 'Engraving, a name…', 'wp-easycart' ), $icons['text'], false, true ); ?>
					<?php ecosv2_tile( 'checkbox', __( 'Checkboxes', 'wp-easycart' ), __( 'Gift wrap, a card…', 'wp-easycart' ), $icons['checkbox'], false, true ); ?>
				<?php endif; ?>
			</div>
			<?php /* 6.0.5: a Dropdown or Swatches set makes variations ( basic-combo / basic-swatch ) or adds to the item as a modifier
			   ( combo / swatch, Pro ). Shown only while one of those two tiles is chosen ( option-set-slideout-v2.js render() ). */ ?>
			<fieldset class="ecosv2-kind" id="ecosv2_kind">
				<legend class="ecosv2-kind-head"><?php esc_html_e( 'What each choice does', 'wp-easycart' ); ?></legend>
				<div class="ecosv2-kind-opts">
					<label class="ecosv2-kind-opt is-on">
						<input type="radio" name="ecosv2_kind" value="variation" checked="checked" />
						<span class="ecosv2-kind-text"><strong><?php esc_html_e( 'Makes a variation', 'wp-easycart' ); ?></strong><span><?php esc_html_e( 'Each choice is a version of the product, with its own SKU, price, weight and stock. Up to 5 variation sets per product.', 'wp-easycart' ); ?></span></span>
					</label>
					<label class="ecosv2-kind-opt<?php echo $is_pro ? '' : ' is-locked'; ?>">
						<input type="radio" name="ecosv2_kind" value="modifier" />
						<span class="ecosv2-kind-text"><strong><?php esc_html_e( 'Adds to the item (modifier)', 'wp-easycart' ); ?></strong><span><?php esc_html_e( 'Each choice can add to the price or weight, with no stock of its own. It can be optional, and other choices can show or hide it.', 'wp-easycart' ); ?></span></span>
						<?php if ( ! $is_pro ) : ?><span class="ecosv2-pill"><?php echo esc_html( wp_easycart_admin_edition::badge( 'pro' ) ); ?></span><?php endif; ?>
					</label>
				</div>
			</fieldset>
			<?php if ( $is_pro ) : ?>
			<div class="ecosv2-tiles-head"><?php esc_html_e( 'Modifiers — they ask for something or add to the price; they don’t make variations', 'wp-easycart' ); ?></div>
			<div class="ecosv2-tiles">
				<?php foreach ( $pro_types as $t => $l ) { ecosv2_tile( $t, $l[0], $l[1], $icons[ $t ] ); } ?>
			</div>
			<?php endif; ?>
			<div class="ecosv2-hint ecosv2-type-hint" id="ecosv2_type_hint"><?php echo esc_html( $type_hints['basic-combo'] ); ?></div>
		</section>

		<!-- =========================== NAMING =========================== -->
		<section class="ecosv2-section">
			<div class="ecosv2-section-head"><?php esc_html_e( 'Name it', 'wp-easycart' ); ?></div>
			<div class="ecosv2-grid3 ecosv2-names">
				<div class="ecosv2-f">
					<label for="ecosv2_name"><?php esc_html_e( 'Name', 'wp-easycart' ); ?> <span class="ecosv2-req">*</span></label>
					<input type="text" class="ecv2-input" id="ecosv2_name" placeholder="<?php esc_attr_e( 'e.g. Size', 'wp-easycart' ); ?>" />
					<div class="ecosv2-hint" id="ecosv2_name_hint"><?php esc_html_e( 'Type “Size: S, M, L” to fill the choices too.', 'wp-easycart' ); ?></div>
					<div class="ecosv2-hint ecosv2-err" id="ecosv2_name_err" hidden><?php esc_html_e( 'A name is required.', 'wp-easycart' ); ?></div>
				</div>
				<div class="ecosv2-f">
					<label for="ecosv2_label"><?php esc_html_e( 'Label on the product page', 'wp-easycart' ); ?></label>
					<input type="text" class="ecv2-input" id="ecosv2_label" placeholder="<?php esc_attr_e( 'Choose a size', 'wp-easycart' ); ?>" />
					<div class="ecosv2-hint" id="ecosv2_label_hint"><?php esc_html_e( 'Generated from the name — edit to override.', 'wp-easycart' ); ?></div>
				</div>
				<div class="ecosv2-f">
					<label for="ecosv2_cart_label"><?php esc_html_e( 'Name in the cart and on orders', 'wp-easycart' ); ?></label>
					<input type="text" class="ecv2-input" id="ecosv2_cart_label" placeholder="<?php esc_attr_e( 'Size', 'wp-easycart' ); ?>" data-placeholder="<?php esc_attr_e( 'Size', 'wp-easycart' ); ?>" />
					<div class="ecosv2-hint"><?php esc_html_e( 'Empty: the label without words like “Choose a”.', 'wp-easycart' ); ?></div>
				</div>
			</div>
			<?php /* 6.0.7: a set the store already has by this name is offered before a copy is made ( option-set-slideout-v2.js check_name() ). */ ?>
			<div class="ecosv2-match" id="ecosv2_match" hidden>
				<span id="ecosv2_match_text"></span>
				<button type="button" class="ecv2-btn ecv2-btn-sm" id="ecosv2_match_use"></button>
			</div>
		</section>

		<!-- =========================== CHOICES ========================== -->
		<section class="ecosv2-section" id="ecosv2_choices">
			<div class="ecosv2-section-head ecosv2-head-split"><span><?php esc_html_e( 'Choices', 'wp-easycart' ); ?></span><span class="ecosv2-hint" id="ecosv2_count"></span></div>
			<div class="ecosv2-items">
				<div class="ecosv2-irow ecosv2-irow-head">
					<span></span>
					<span class="ecosv2-col-swatch" data-swatch-only><?php esc_html_e( 'Swatch', 'wp-easycart' ); ?></span>
					<span><?php esc_html_e( 'Name', 'wp-easycart' ); ?></span>
					<span><?php esc_html_e( 'SKU ending', 'wp-easycart' ); ?></span>
					<span><?php esc_html_e( 'Adds to price', 'wp-easycart' ); ?></span>
					<span><?php esc_html_e( 'Weight ±', 'wp-easycart' ); ?></span>
					<span></span>
				</div>
				<div id="ecosv2_rows"></div>
				<div class="ecosv2-iadd">
					<button type="button" class="ecv2-btn ecv2-btn-sm" onclick="ecosv2_add_row();">+ <?php esc_html_e( 'Add choice', 'wp-easycart' ); ?></button>
					<button type="button" class="ecosv2-link" onclick="ecosv2_toggle_paste();"><?php esc_html_e( 'Paste a list', 'wp-easycart' ); ?></button>
					<span class="ecosv2-spacer"></span>
					<span class="ecosv2-hint"><?php esc_html_e( 'Drag to reorder · Enter adds the next', 'wp-easycart' ); ?></span>
				</div>
			</div>
			<div class="ecosv2-paste" id="ecosv2_paste" hidden>
				<textarea id="ecosv2_pastebox" class="ecv2-input" rows="4" placeholder="<?php echo esc_attr( "Small\nMedium\nLarge\nX-Large  +2.00" ); ?>"></textarea>
				<div class="ecosv2-paste-actions">
					<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" onclick="ecosv2_do_paste();"><?php esc_html_e( 'Add these', 'wp-easycart' ); ?></button>
					<span class="ecosv2-hint"><?php esc_html_e( 'One per line. Add “+2.00” after a name to set a price bump.', 'wp-easycart' ); ?></span>
				</div>
			</div>

			<?php if ( ! $is_pro ) : ?>
			<button type="button" class="ecosv2-pro-row" onclick="ecdv2_upsell( { context: 'products', feature: 'images' } ); return false;">
				<?php echo $lock_svg; ?>
				<span class="ecosv2-pro-row-text"><strong><?php esc_html_e( 'Swatch photos, default choice, per-choice stock', 'wp-easycart' ); ?></strong><span><?php esc_html_e( 'Show a photo per chip, preselect the most popular choice, and track inventory per combination.', 'wp-easycart' ); ?></span></span>
				<span class="ecosv2-pill"><?php echo esc_html( wp_easycart_admin_edition::badge( 'pro' ) ); ?></span>
			</button>
			<?php else : ?>
			<div class="ecosv2-pro-live">
				<label class="ecosv2-sw"><input type="checkbox" id="ecosv2_preselect" /><span class="ecosv2-knob"></span><?php esc_html_e( 'Preselect the first choice', 'wp-easycart' ); ?></label>
			</div>
			<?php endif; ?>
		</section>

		<?php if ( $is_pro ) : ?>
		<!-- ===================== MODIFIER INPUT SETTINGS ================= -->
		<section class="ecosv2-section" id="ecosv2_modifier" hidden>
			<div class="ecosv2-section-head"><?php esc_html_e( 'Input settings', 'wp-easycart' ); ?></div>
			<div class="ecosv2-grid2" id="ecosv2_input_price_row">
				<div class="ecosv2-f">
					<label for="ecosv2_input_price"><span id="ecosv2_input_price_t" data-input="<?php esc_attr_e( 'Price for this input', 'wp-easycart' ); ?>" data-each="<?php esc_attr_e( 'Price for each 1 entered', 'wp-easycart' ); ?>"><?php esc_html_e( 'Price for this input', 'wp-easycart' ); ?></span> <span class="ecosv2-hint"><?php esc_html_e( 'optional', 'wp-easycart' ); ?></span></label>
					<div class="ecosv2-prefix"><span><?php echo esc_html( $currency ); ?></span><input type="number" step=".01" class="ecv2-input" id="ecosv2_input_price" placeholder="0.00" /></div>
				</div>
			</div>
			<div class="ecosv2-meta" id="ecosv2_meta_num" hidden>
				<div class="ecosv2-grid3">
					<div class="ecosv2-f"><label for="ecosv2_meta_min"><?php esc_html_e( 'Minimum', 'wp-easycart' ); ?></label><input type="text" class="ecv2-input" id="ecosv2_meta_min" placeholder="—" /></div>
					<div class="ecosv2-f"><label for="ecosv2_meta_max"><?php esc_html_e( 'Maximum', 'wp-easycart' ); ?></label><input type="text" class="ecv2-input" id="ecosv2_meta_max" placeholder="—" /></div>
					<div class="ecosv2-f"><label for="ecosv2_meta_step"><?php esc_html_e( 'Step', 'wp-easycart' ); ?></label><input type="text" class="ecv2-input" id="ecosv2_meta_step" placeholder="1" /></div>
				</div>
			</div>
			<div class="ecosv2-meta" id="ecosv2_meta_text" hidden>
				<div class="ecosv2-grid2">
					<div class="ecosv2-f"><label for="ecosv2_meta_min_length"><?php esc_html_e( 'Minimum characters', 'wp-easycart' ); ?></label><input type="text" class="ecv2-input" id="ecosv2_meta_min_length" placeholder="—" /></div>
					<div class="ecosv2-f"><label for="ecosv2_meta_max_length"><?php esc_html_e( 'Maximum characters', 'wp-easycart' ); ?></label><input type="text" class="ecv2-input" id="ecosv2_meta_max_length" placeholder="—" /></div>
				</div>
			</div>
			<div class="ecosv2-pro-live">
				<label class="ecosv2-sw"><input type="checkbox" id="ecosv2_required" /><span class="ecosv2-knob"></span><?php esc_html_e( 'Shoppers must answer', 'wp-easycart' ); ?></label>
				<input type="text" class="ecv2-input ecosv2-reqmsg" id="ecosv2_error_text" placeholder="<?php esc_attr_e( 'Message when left blank, e.g. “Please enter your engraving text”', 'wp-easycart' ); ?>" hidden />
			</div>
		</section>
		<?php endif; ?>

		<?php /* 6.0.7 ( D2 ): made from a product, who uses it. A variation set starts as the product's own, a modifier as the store's. */ ?>
		<section class="ecosv2-section" id="ecosv2_scope" hidden>
			<div class="ecosv2-section-head"><?php esc_html_e( 'Who uses it', 'wp-easycart' ); ?></div>
			<div class="ecosv2-paths" role="radiogroup" aria-label="<?php esc_attr_e( 'Who uses it', 'wp-easycart' ); ?>">
				<button type="button" class="ecosv2-path" role="radio" aria-checked="true" data-scope="own"><span class="ecosv2-dot" aria-hidden="true"></span><span><b id="ecosv2_scope_own_t"><?php esc_html_e( 'Only this product', 'wp-easycart' ); ?></b><small><?php esc_html_e( 'Changes to it never touch another product. You can let other products use it later.', 'wp-easycart' ); ?></small></span></button>
				<button type="button" class="ecosv2-path" role="radio" aria-checked="false" data-scope="shared"><span class="ecosv2-dot" aria-hidden="true"></span><span><b><?php esc_html_e( 'Other products can use it too', 'wp-easycart' ); ?></b><small><?php esc_html_e( 'Saved in your option sets, ready to add to other products. Later changes ask who they’re for.', 'wp-easycart' ); ?></small></span></button>
			</div>
		</section>

		<?php /* 6.0.7 ( D3 ): a set other products use, changed from one product. */ ?>
		<section class="ecosv2-section" id="ecosv2_for" hidden>
			<div class="ecosv2-section-head ecosv2-head-split"><span><?php esc_html_e( 'Who is this change for?', 'wp-easycart' ); ?></span><span class="ecosv2-hint" id="ecosv2_for_count"></span></div>
			<div class="ecosv2-paths" role="radiogroup" aria-label="<?php esc_attr_e( 'Who is this change for', 'wp-easycart' ); ?>">
				<button type="button" class="ecosv2-path" role="radio" aria-checked="true" data-for="all"><span class="ecosv2-dot" aria-hidden="true"></span><span><b id="ecosv2_for_all_t"></b><small><?php esc_html_e( 'It changes everywhere it is used.', 'wp-easycart' ); ?></small></span></button>
				<button type="button" class="ecosv2-path" role="radio" aria-checked="false" data-for="one"><span class="ecosv2-dot" aria-hidden="true"></span><span><b id="ecosv2_for_one_t"></b><small id="ecosv2_for_one_d"></small></span></button>
			</div>
			<details class="ecosv2-products" id="ecosv2_for_list">
				<summary id="ecosv2_for_list_t"></summary>
				<div class="ecosv2-products-names" id="ecosv2_for_names"></div>
			</details>
		</section>

		<?php if ( ! $is_pro ) : ?>
		<section class="ecosv2-section" data-mode-only="new">
			<div class="ecosv2-card">
				<div class="ecosv2-card-head"><span class="ecosv2-pill"><?php echo esc_html( wp_easycart_admin_edition::badge( 'pro' ) ); ?></span><strong><?php esc_html_e( 'Options that do more than pick a size', 'wp-easycart' ); ?></strong></div>
				<ul>
					<li><?php esc_html_e( 'Text, number, date and file-upload fields on any product', 'wp-easycart' ); ?></li>
					<li><?php esc_html_e( 'Checkbox and radio modifiers with their own prices', 'wp-easycart' ); ?></li>
					<li><?php esc_html_e( 'Swatch photos, default choices, conditional show/hide, per-variation stock', 'wp-easycart' ); ?></li>
				</ul>
				<div class="ecosv2-card-actions">
					<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" onclick="ecdv2_upsell( { context: 'products' } ); return false;"><?php esc_html_e( "See what's included", 'wp-easycart' ); ?></button>
					<a class="ecv2-btn ecv2-btn-sm" href="<?php echo esc_url( self_admin_url( 'admin.php?page=wp-easycart-registration' ) ); ?>"><?php esc_html_e( 'Try free for 14 days', 'wp-easycart' ); ?></a>
				</div>
			</div>
		</section>
		<?php endif; ?>
		</div>

	</div>

	<aside class="ecosv2-side" aria-label="<?php esc_attr_e( 'Preview', 'wp-easycart' ); ?>">
		<div class="ecosv2-preview">
			<div class="ecosv2-preview-head"><span><?php esc_html_e( 'On the product page', 'wp-easycart' ); ?></span><span id="ecosv2_preview_meta"></span></div>
			<div class="ecosv2-preview-label" id="ecosv2_preview_label"></div>
			<div id="ecosv2_preview_body"></div>
		</div>
		<?php /* 6.0.7: what Add or Save does ( option-set-slideout-v2.js paint_impact() ). */ ?>
		<div class="ecosv2-impact" id="ecosv2_impact" hidden>
			<div class="ecosv2-preview-head"><span id="ecosv2_impact_t"></span></div>
			<ul class="ecosv2-impact-list" id="ecosv2_impact_list"></ul>
			<p class="ecosv2-share" id="ecosv2_share_note" hidden></p>
		</div>
		<?php /* 6.0.7: from the Option sets list, the products a new set goes on as it is made ( D9; option-set-slideout-v2.js addto_* ). */ ?>
		<section class="ecosv2-addto" id="ecosv2_addto" aria-labelledby="ecosv2_addto_t" hidden>
			<div class="ecosv2-preview-head"><span id="ecosv2_addto_t"><?php esc_html_e( 'Add it to products now', 'wp-easycart' ); ?></span><small><?php esc_html_e( 'optional', 'wp-easycart' ); ?></small></div>
			<input type="search" class="ecv2-input" id="ecosv2_addto_q" autocomplete="off" placeholder="<?php esc_attr_e( 'Find products', 'wp-easycart' ); ?>" aria-label="<?php esc_attr_e( 'Find products to add it to', 'wp-easycart' ); ?>" />
			<div class="ecosv2-addto-chips" id="ecosv2_addto_chips"></div>
			<ul class="ecosv2-addto-list" id="ecosv2_addto_list"></ul>
			<ul class="ecosv2-impact-list" id="ecosv2_addto_imp"></ul>
			<p class="ecosv2-note" id="ecosv2_addto_note"><?php esc_html_e( 'Nothing changes on a product until the set is added to it.', 'wp-easycart' ); ?></p>
		</section>
	</aside>
	</div>

	<footer class="ecosv2-footer">
		<button type="button" class="ecv2-btn ecv2-btn-ghost" id="ecosv2_back" hidden><?php esc_html_e( 'Back', 'wp-easycart' ); ?></button>
		<button type="button" class="ecv2-btn ecv2-btn-ghost" onclick="ecosv2_close();"><?php esc_html_e( 'Cancel', 'wp-easycart' ); ?></button>
		<span class="ecosv2-spacer"></span>
		<button type="button" class="ecv2-btn" id="ecosv2_another" data-origin-only="standalone" onclick="ecosv2_save( 'another' );"><?php esc_html_e( 'Create & add another', 'wp-easycart' ); ?></button>
		<button type="button" class="ecv2-btn ecv2-btn-primary ecosv2-cta" id="ecosv2_cta" onclick="ecosv2_save( 'close' );"><?php esc_html_e( 'Create option set', 'wp-easycart' ); ?></button>
	</footer>
</div>
</div>
<script>jQuery( document.getElementById( 'ecosv2_box' ) ).appendTo( document.body );</script>
