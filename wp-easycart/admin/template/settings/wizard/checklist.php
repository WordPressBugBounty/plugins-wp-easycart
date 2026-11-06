<?php
/**
 * Launch checklist partial.
 * Expects: $items ( from get_checklist() ), $context ( 'wizard' | 'settings' | 'status' ).
 * Include via wp_easycart_admin_setup_wizard()->render_checklist( $context ).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$visible = array();
$done_n  = 0;
foreach ( $items as $it ) {
	if ( $it['dismissed'] ) {
		continue;
	}
	$visible[] = $it;
	if ( $it['done'] ) {
		$done_n++;
	}
}
$total = count( $visible );
$pct   = $total ? round( $done_n / $total * 100 ) : 100;
?>
<div class="ecwz-chk" id="ecwz_checklist" data-context="<?php echo esc_attr( $context ); ?>">
	<div class="ecwz-chk-head">
		<b><?php esc_html_e( 'Launch checklist', 'wp-easycart' ); ?></b>
		<div class="ecwz-progress"><i style="width:<?php echo esc_attr( $pct ); ?>%"></i></div>
		<?php /* 6.0.7: data-of holds the same words for the script's recount. */ ?>
		<small data-of="<?php echo esc_attr( __( '%1$d of %2$d', 'wp-easycart' ) ); ?>"><?php echo esc_html( sprintf( __( '%1$d of %2$d', 'wp-easycart' ), $done_n, $total ) ); ?></small>
	</div>
	<?php
	foreach ( $visible as $it ) {
		include EC_PLUGIN_DIRECTORY . '/admin/template/settings/wizard/checklist-row.php';
	}
	?>
	<div class="ecwz-chk-foot">
		<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
		<span>
		<?php
		/* 6.0.6 ( FREE #510 ): say where the list really is ( Store Status and the Settings home, while items remain; never a count in the menu ). One span: the footer is a flex row. */
		if ( 'status' === $context ) {
			/* translators: %s: a link to the setup wizard, "setup wizard". */
			printf( esc_html__( 'From the %s. It stays here and on the Settings page until every item is done.', 'wp-easycart' ), '<a href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=setup-wizard&step=5' ) ) . '">' . esc_html__( 'setup wizard', 'wp-easycart' ) . '</a>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts.
		} elseif ( 'settings' === $context ) {
			esc_html_e( 'Also on Store Status until every item is done.', 'wp-easycart' );
		} else {
			esc_html_e( 'Stays on Store Status and the Settings page until every item is done.', 'wp-easycart' );
		}
		?>
		</span>
	</div>
</div>
