<?php
/**
 * One launch checklist row ( 6.0.7: shared by checklist.php and the checklist's AJAX, which draws a row again after Mark as done / Undo ).
 * Expects: $it ( one get_checklist() item ).
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$wpec_ci_cls = 'ecwz-ci' . ( $it['done'] ? ' is-done' : '' ) . ( ! empty( $it['marked'] ) ? ' is-marked' : '' ) . ( ! empty( $it['featured'] ) && ! $it['done'] ? ' is-feat' : '' );
?>
<div class="<?php echo esc_attr( $wpec_ci_cls ); ?>" data-ci="<?php echo esc_attr( $it['key'] ); ?>">
	<span class="ecwz-ck" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3"><path d="M5 13l4 4L19 7"/></svg></span>
	<span class="ecwz-ci-t"><?php echo esc_html( $it['label'] ); ?><small><?php echo esc_html( $it['sub'] ); ?></small></span>
	<?php if ( ! $it['done'] ) { ?>
		<?php if ( ! empty( $it['action_js'] ) ) { ?>
		<a class="ecwz-btn ecwz-btn-sm<?php echo ! empty( $it['featured'] ) ? ' ecwz-btn-primary' : ''; ?>" href="<?php echo esc_url( $it['action_url'] ); ?>" onclick="<?php echo esc_attr( $it['action_js'] ); ?>"><?php echo esc_html( $it['action_label'] ); ?></a>
		<?php } else { ?>
		<a class="ecwz-btn ecwz-btn-sm<?php echo ! empty( $it['featured'] ) ? ' ecwz-btn-primary' : ''; ?>" href="<?php echo esc_url( $it['action_url'] ); ?>"<?php if ( ! empty( $it['target'] ) ) { echo ' target="' . esc_attr( $it['target'] ) . '" rel="noopener noreferrer"'; } ?>><?php echo esc_html( $it['action_label'] ); ?></a>
		<?php } ?>
		<?php /* 6.0.7: every item can be marked as done by hand ( a menu built another way, pages linked elsewhere, a check that can't see it ). */ ?>
		<button type="button" class="ecwz-btn ecwz-btn-sm ecwz-btn-ghost ecwz-mark" onclick="wpEasyCartWizard.markItem( this, '<?php echo esc_js( $it['key'] ); ?>', 'mark' ); return false;"><?php esc_html_e( 'Mark as done', 'wp-easycart' ); ?></button>
		<?php if ( ! empty( $it['optional'] ) ) { ?>
		<button type="button" class="ecwz-btn ecwz-btn-sm ecwz-btn-ghost ecwz-dismiss" title="<?php esc_attr_e( 'Hide this item', 'wp-easycart' ); ?>" aria-label="<?php esc_attr_e( 'Hide this item', 'wp-easycart' ); ?>" onclick="wpEasyCartWizard.dismissItem( this, '<?php echo esc_js( $it['key'] ); ?>' ); return false;">&times;</button>
		<?php } ?>
	<?php } elseif ( ! empty( $it['marked'] ) ) { ?>
		<span class="ecwz-ci-marked"><?php esc_html_e( 'Marked as done', 'wp-easycart' ); ?></span>
		<button type="button" class="ecwz-btn ecwz-btn-sm ecwz-btn-ghost ecwz-unmark" onclick="wpEasyCartWizard.markItem( this, '<?php echo esc_js( $it['key'] ); ?>', 'unmark' ); return false;"><?php esc_html_e( 'Undo', 'wp-easycart' ); ?></button>
	<?php } ?>
</div>
