<?php
/**
 * Diagnostics ( Store & Server Status ) — V2.
 *
 * Every check below is unchanged; the legacy .ec_status_* rows are captured,
 * counted for the summary, and restyled ( admin-v2.css ). Sections become
 * cards; passes collapse behind the summary so problems are what you see.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

wp_easycart_admin()->preloader->print_preloader( 'ec_admin_store_status_loader' );
global $wpdb;
$status = new wp_easycart_admin_store_status();
$ecds_is_free = ( '' !== apply_filters( 'wp_easycart_admin_lock_icon', 'locked' ) );

ob_start();
?>
	<div class="ec_admin_settings_input ec_admin_settings_live_payment_section">
		<?php
		///////////////////////////////////////////////
		// Database Status Section
		///////////////////////////////////////////////
		?>
		<div class="ec_status_header"><div class="ec_status_header_text"><?php esc_attr_e( 'Database Status', 'wp-easycart' ); ?></div></div>
		<?php
		/* Database upgrade still running ( 6.0.0 ): say so before listing structure errors it has not fixed yet. */
		$ecds_upgrade_step = method_exists( $status, 'upgrade_in_progress' ) ? $status->upgrade_in_progress() : '';
		if ( '' !== $ecds_upgrade_step ) {
			?>
		<div class="ec_status_subs">
			<div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php echo esc_html( sprintf( /* translators: %s: upgrade step name or number. */ __( 'Database upgrade in progress (step %s)', 'wp-easycart' ), $ecds_upgrade_step ) ); ?></div>
			<span class="ec_status_label"><?php esc_html_e( 'WP EasyCart is still updating its tables. Structure checks below may report missing columns until it finishes; reload this page in a minute.', 'wp-easycart' ); ?></span>
		</div>
			<?php
		}
		/*
		 * 6.0.1: a change the merchant chose to move past. It is not an error — the store works — but it is
		 * still outstanding, so it is said plainly here with a way to try it again once the host has been
		 * spoken to or the statement run by hand.
		 */
		$ecds_skipped = ( class_exists( 'ec_db_manager' ) && method_exists( 'ec_db_manager', 'get_skipped_steps' ) ) ? ec_db_manager::get_skipped_steps() : array();
		if ( ! empty( $ecds_skipped ) ) {
			$ecds_retry_url = wp_nonce_url( admin_url( 'admin.php?page=wp-easycart-status&subpage=store-status&ec_admin_form_action=retry-database-steps' ), 'wp-easycart-action-retry-database-steps', 'wp_easycart_nonce' );
			?>
		<div class="ec_status_subs">
			<div class="ec_status_subtitles"><div class="dashicons-before dashicons-info"></div><?php echo esc_html( sprintf( /* translators: %d: number of database changes skipped. */ _n( '%d database change was skipped', '%d database changes were skipped', count( $ecds_skipped ), 'wp-easycart' ), count( $ecds_skipped ) ) ); ?></div>
			<span class="ec_status_label"><?php esc_html_e( 'You chose to continue without these, so the rest of the update finished. Your store works, but the structure checks below may keep reporting them.', 'wp-easycart' ); ?> <a href="<?php echo esc_url( $ecds_retry_url ); ?>"><?php esc_html_e( 'Try them again', 'wp-easycart' ); ?></a></span>
		</div>
			<?php
		}
		$ecds_recheck_url = method_exists( $status, 'recheck_url' ) ? $status->recheck_url() : '';
		?>
		<?php if( $errors = $status->database_check( ) ){ ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div>
			<span class="ec_status_label"><?php esc_attr_e( 'We have found problems with your WP EasyCart database structure.', 'wp-easycart' ); ?> <a href="admin.php?page=wp-easycart-status&subpage=store-status&ec_admin_form_action=repair-database&wp_easycart_nonce=<?php echo esc_attr( wp_create_nonce( 'wp-easycart-action-repair-database' ) ); ?>"><?php esc_attr_e( 'Click to Repair!', 'wp-easycart' ); ?></a>
			<br />
			<span id="wpeasycart_database_errors_min_status"><?php esc_attr_e( 'For Complete Details', 'wp-easycart' ); ?> <a href="#" onclick="jQuery( '#wpeasycart_database_errors_status' ).show( ); jQuery( '#wpeasycart_database_errors_min_status' ).hide( ); return false;"><?php esc_attr_e( 'Click Here', 'wp-easycart' ); ?></a></span>
			<ul id="wpeasycart_database_errors_status" style="display:none;">
			<?php foreach( $errors as $error ){
				echo '<li>' . esc_attr( $error['error'] ) . '</li>';
			} ?>
			</ul>
			</span>
		</div>

		<?php }else{ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'Your database is currently correctly formatted and not missing any tables or columns.', 'wp-easycart' ); ?><?php if ( '' !== $ecds_recheck_url ) { ?> <a href="<?php echo esc_url( $ecds_recheck_url ); ?>"><?php esc_html_e( 'Check again now', 'wp-easycart' ); ?></a><?php } ?></span></div>

		<?php if( $errors = $status->settings_check() ) { ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'Your settings data is setup.', 'wp-easycart' ); ?></span></div>
		<?php } else { ?>
		<div class='ec_status_error'><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php esc_attr_e( 'Your settings data is missing!', 'wp-easycart' ); ?> <a href="admin.php?page=wp-easycart-status&subpage=store-status&ec_admin_form_action=repair-database-data&wp_easycart_nonce=<?php echo esc_attr( wp_create_nonce( 'wp-easycart-action-repair-database-data' ) ); ?>"><?php esc_attr_e( 'Click to Repair!', 'wp-easycart' ); ?></a></span></div> 
		<?php } ?>

		<?php if( $status->countries_check() ) { ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'Your country data is setup.', 'wp-easycart' ); ?></span></div>
		<?php } else { ?>
		<div class='ec_status_error'><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php esc_attr_e( 'Your country data is missing!', 'wp-easycart' ); ?> <a href="admin.php?page=wp-easycart-status&subpage=store-status&ec_admin_form_action=repair-database-data&wp_easycart_nonce=<?php echo esc_attr( wp_create_nonce( 'wp-easycart-action-repair-database-data' ) ); ?>"><?php esc_attr_e( 'Click to Repair!', 'wp-easycart' ); ?></a></span></div> 
		<?php } ?>

		<?php if( $status->order_status_check() ) { ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'Your order status data is setup.', 'wp-easycart' ); ?></span></div>
		<?php } else { ?>
		<div class='ec_status_error'><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php esc_attr_e( 'Your order status data is missing!', 'wp-easycart' ); ?> <a href="admin.php?page=wp-easycart-status&subpage=store-status&ec_admin_form_action=repair-database-data&wp_easycart_nonce=<?php echo esc_attr( wp_create_nonce( 'wp-easycart-action-repair-database-data' ) ); ?>"><?php esc_attr_e( 'Click to Repair!', 'wp-easycart' ); ?></a></span></div> 
		<?php } ?>

		<?php if( $status->timezone_check() ) { ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'Your timezone data is setup.', 'wp-easycart' ); ?></span></div>
		<?php } else { ?>
		<div class='ec_status_error'><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php esc_attr_e( 'Your timezone data is missing!', 'wp-easycart' ); ?> <a href="admin.php?page=wp-easycart-status&subpage=store-status&ec_admin_form_action=repair-database-data&wp_easycart_nonce=<?php echo esc_attr( wp_create_nonce( 'wp-easycart-action-repair-database-data' ) ); ?>"><?php esc_attr_e( 'Click to Repair!', 'wp-easycart' ); ?></a></span></div> 
		<?php } ?>

		<?php if( $status->state_check() ) { ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'Your state data is setup.', 'wp-easycart' ); ?></span></div>
		<?php } else { ?>
		<div class='ec_status_error'><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php esc_attr_e( 'Your state data is missing!', 'wp-easycart' ); ?> <a href="admin.php?page=wp-easycart-status&subpage=store-status&ec_admin_form_action=repair-database-data&wp_easycart_nonce=<?php echo esc_attr( wp_create_nonce( 'wp-easycart-action-repair-database-data' ) ); ?>"><?php esc_attr_e( 'Click to Repair!', 'wp-easycart' ); ?></a></span></div> 
		<?php } ?>

		<?php if( $status->zone_check() ) { ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'Your shipping zone data is setup.', 'wp-easycart' ); ?></span></div>
		<?php } else { ?>
		<div class='ec_status_error'><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php esc_attr_e( 'Your shipping zone data is missing!', 'wp-easycart' ); ?> <a href="admin.php?page=wp-easycart-status&subpage=store-status&ec_admin_form_action=repair-database-data&wp_easycart_nonce=<?php echo esc_attr( wp_create_nonce( 'wp-easycart-action-repair-database-data' ) ); ?>"><?php esc_attr_e( 'Click to Repair!', 'wp-easycart' ); ?></a></span></div> 
		<?php } ?>

		<?php }?>

		<?php
		/*
		 * 6.0.7 ( FREE #697 ): tables made by later updates in another collation than the store's own ( a store set up years ago ).
		 * MySQL refuses to compare their text with the older tables', so a page joining them shows a database error.
		 */
		$ecds_collation = method_exists( $status, 'collation_check' ) ? $status->collation_check() : array();
		if ( ! empty( $ecds_collation['tables'] ) ) {
			$ecds_collation_from = array();
			foreach ( $ecds_collation['tables'] as $ecds_table => $ecds_row ) {
				$ecds_collation_from[] = $ecds_table . ' ( ' . implode( ', ', array_keys( $ecds_row['collations'] ) ) . ' )';
			}
			$ecds_collation_to = ! empty( $ecds_collation['anchor']['collation'] ) ? $ecds_collation['anchor']['collation'] : '';
			?>
		<div class="ec_status_warning"><div class="dashicons-before dashicons-warning"></div>
			<span class="ec_status_label"><?php
			if ( '' !== $ecds_collation_to ) {
				/* translators: 1: number of database tables, 2: the collation the store's tables use, e.g. utf8mb4_unicode_ci. */
				echo esc_html( sprintf( _n( '%1$d WP EasyCart table compares text in another collation than the rest of your store\'s tables ( %2$s ), so pages that join them can show a database error ( "Illegal mix of collations" ).', '%1$d WP EasyCart tables compare text in another collation than the rest of your store\'s tables ( %2$s ), so pages that join them can show a database error ( "Illegal mix of collations" ).', count( $ecds_collation['tables'] ), 'wp-easycart' ), count( $ecds_collation['tables'] ), $ecds_collation_to ) );
			} else {
				/* translators: %d: number of database tables. */
				echo esc_html( sprintf( _n( '%d WP EasyCart table compares text in another collation than the rest of your store\'s tables.', '%d WP EasyCart tables compare text in another collation than the rest of your store\'s tables.', count( $ecds_collation['tables'] ), 'wp-easycart' ), count( $ecds_collation['tables'] ) ) );
			}
			?> <a href="<?php echo esc_url( $ecds_collation['url'] ); ?>"><?php esc_html_e( 'Match them now', 'wp-easycart' ); ?></a>
			<br /><?php esc_html_e( 'Back up your database first. A large table takes longer, and changes to it wait until it is done, so a quiet time is best.', 'wp-easycart' ); ?>
			<details><summary><?php esc_html_e( 'Show the tables', 'wp-easycart' ); ?></summary><?php echo esc_html( implode( ', ', $ecds_collation_from ) ); ?></details>
			<?php foreach ( $ecds_collation['failed'] as $ecds_table => $ecds_fail ) { ?>
			<br /><?php
				/* translators: 1: database table name, 2: the error MySQL gave. */
				echo esc_html( sprintf( __( 'MySQL could not change %1$s: %2$s', 'wp-easycart' ), $ecds_table, isset( $ecds_fail['error'] ) ? $ecds_fail['error'] : '' ) );
			}
			?></span>
		</div>
			<?php
		}
		?>

		<?php
		///////////////////////////////////////////////
		// Server Status Section
		///////////////////////////////////////////////
		?>

		<div class="ec_status_header"><div class="ec_status_header_text"><?php esc_attr_e( 'Server Settings Status', 'wp-easycart' ); ?></div></div>

		<?php 
		////////////////////////////
		// PHP Versoin Check
		////////////////////////////
		/* 6.0.2: the plugin's own Requires PHP ( was a hard-coded 5.3, compared as a number ). */
		if( ! $status->php_version_ok( ) ){ ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php
			/* translators: 1: minimum PHP version, 2: this site's PHP version. */
			echo esc_html( sprintf( __( 'WP EasyCart needs PHP %1$s or newer, and this site runs PHP %2$s. Ask your web host to update PHP.', 'wp-easycart' ), $status->min_php_version( ), $status->ec_get_php_version( ) ) );
		?></span></div>
		<?php }else{ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php
			/* translators: 1: this site's PHP version, 2: minimum PHP version. */
			echo esc_html( sprintf( __( 'Your PHP version is %1$s, which meets the PHP %2$s minimum.', 'wp-easycart' ), $status->ec_get_php_version( ), $status->min_php_version( ) ) );
		?></span></div>
		<?php } ?>

		<div class="ec_status_subs ec_status_success">
			<strong><?php esc_attr_e( 'Common PHP Settings', 'wp-easycart' ); ?></strong><br />
			<p><?php esc_attr_e( 'These settings are something you should contact your web hosting company regarding installation of modules and PHP setting adjustments.  This is likely not something EasyCart technicians would be able to assist with.', 'wp-easycart' ); ?></p>
			<p><i><strong><?php esc_attr_e( 'Note: EasyCart may operate just fine in some situations with warnings in this section as some modules and settings only affect certain areas or features.  Refer to this section if you begin experiencing problems with EasyCart.', 'wp-easycart' ); ?></strong></i></p>

		<?php
			// ======= Allow URL Fopen =======
			if (ini_get("allow_url_fopen") != "1")
			{
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php esc_attr_e( 'URL fopen disabled', 'wp-easycart' ); ?></div><?php 
			} else {
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-yes"></div><?php esc_attr_e( 'URL fopen enabled', 'wp-easycart' ); ?></div><?php
			}

			// ======= File Uploads =======
			if (ini_get("file_uploads") != "1")
			{
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php esc_attr_e( 'File Uploads disabled', 'wp-easycart' ); ?></div><?php 
			} else {
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-yes"></div><?php esc_attr_e( 'File Uploads enabled', 'wp-easycart' ); ?></div><?php
			}
			// ======= openSSL =======
			$isopenssl = extension_loaded("openssl");
			if (!$isopenssl)
			{
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php esc_attr_e( 'Open SSL Not Installed', 'wp-easycart' ); ?></div><?php 
			} else {
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-yes"></div><?php esc_attr_e( 'Open SSL Installed', 'wp-easycart' ); ?></div><?php
			}
			// ======= Curl =======
			$iscurl = extension_loaded("curl");
			if (!$iscurl)
			{
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php esc_attr_e( 'Curl Not Installed', 'wp-easycart' ); ?></div><?php 
			} else {
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-yes"></div><?php esc_attr_e( 'Curl Installed', 'wp-easycart' ); ?></div><?php
			}
			// ======= GD =======
			$isgd = extension_loaded("gd");
			if (!$isgd)
			{
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php esc_attr_e( 'GD Not Installed', 'wp-easycart' ); ?></div><?php 
			} else {
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-yes"></div><?php esc_attr_e( 'GD Installed', 'wp-easycart' ); ?></div><?php
			}
			// ======= SOAP =======
			$isSOAP = extension_loaded("SOAP");
			if (!$isSOAP)
			{
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php esc_attr_e( 'SOAP Not Installed', 'wp-easycart' ); ?></div><?php 
			} else {
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-yes"></div><?php esc_attr_e( 'SOAP Installed', 'wp-easycart' ); ?></div><?php
			}
			// ======= MySQL =======
			$isMySQL = extension_loaded("MySQL");
			$isMySQLi = extension_loaded("MySQLi");
			if( !$isMySQL && !$isMySQLi )
			{
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php esc_attr_e( 'MySQL Not Installed', 'wp-easycart' ); ?></div><?php 
			} else {
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-yes"></div><?php esc_attr_e( 'MySQL Installed', 'wp-easycart' ); ?></div><?php
			}
			// ======= Max File Upload Size =======
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-yes"></div>
			<?php esc_attr_e( 'Max PHP File Upload Size (Recommended >10M)', 'wp-easycart' ); ?>: <?php echo esc_attr( ini_get( "upload_max_filesize" ) ); ?>
			</div><?php
			// ======= max_execution_time =======
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-yes"></div>
			<?php esc_attr_e( 'Max PHP Execution Time (Recommended >300)', 'wp-easycart' ); ?>: <?php echo esc_attr( ini_get( "max_execution_time" ) ); ?>
			</div><?php
			// ======= memory_limit =======
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-yes"></div>
			<?php esc_attr_e( 'PHP Memory Limit (Recommended >128M)', 'wp-easycart' ); ?>: <?php echo esc_attr( ini_get( "memory_limit" ) ); ?>
			</div><?php
			// ======= post_max_size =======
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-yes"></div>
			<?php esc_attr_e( 'Max PHP Post Size (Recommended >10M)', 'wp-easycart' ); ?>: <?php echo esc_attr( ini_get( "post_max_size" ) ); ?>
			</div><?php
			/*// ======= Output  Buffering =======
			if (ini_get("output_buffering") == 0)
			{
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php esc_attr_e( 'Output Buffering OFF', 'wp-easycart' ); ?></div><?php 
			} if (ini_get("output_buffering") == 1) {
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-yes"></div><?php esc_attr_e( 'Output Buffering ON', 'wp-easycart' ); ?></div><?php
			}
			// ======= oAuth =======
			if (!class_exists( 'OAuth' ))
			{
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php esc_attr_e( 'oAuth Not Installed', 'wp-easycart' ); ?></div><?php 
			} if (class_exists( 'OAuth' )) {
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-yes"></div><?php esc_attr_e( 'oAuth Installed', 'wp-easycart' ); ?></div><?php
			}*/
			// ======= create directory =======
			$to = dirname( __FILE__ ) . "/../../../../testfolder/";
			$success = mkdir( $to, 0777 );
			if( !$success ){
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php esc_attr_e( 'Failed to Create Directories', 'wp-easycart' ); ?></div><?php  
			} else {
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-yes"></div><?php esc_attr_e( 'Success Creating Directories', 'wp-easycart' ); ?></div><?php
			}
			// ======= remove directory =======
			if ($success) {
				$to = dirname( __FILE__ ) . "/../../../../testfolder/";
				$remove = rmdir( $to );
				if( !$remove ){
				?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php esc_attr_e( 'Failed to Remove Directories', 'wp-easycart' ); ?></div><?php 
				} else {
				?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-yes"></div><?php esc_attr_e( 'Success Removing Directories', 'wp-easycart' ); ?></div><?php
				}
			} else {
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php esc_attr_e( 'Failed to Remove Directories', 'wp-easycart' ); ?></div><?php 
			}

			// ======= test file write to plugins directory =======
			$ec_test_php = 'test file write'; 

			$ec_test_filename = dirname( __FILE__ ) . "/../../../../../testfile.php";
			$ec_test_filehandler = fopen($ec_test_filename, 'w');
			if(!$ec_test_filehandler) {
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php esc_attr_e( 'Failed to Open File in Plugin Directory', 'wp-easycart' ); ?></div><?php 
			} else {
				if(!fwrite($ec_test_filehandler, $ec_test_php)) {
				?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php esc_attr_e( 'Failed to Write File to Plugin Directory', 'wp-easycart' ); ?></div><?php 
				} else {
					if(!fclose($ec_test_filehandler)) {
						?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php esc_attr_e( 'Failed to Close File in Plugin Directory', 'wp-easycart' ); ?></div><?php 
						unlink($ec_test_filename);
					} else {
						?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-yes"></div><?php esc_attr_e( 'Success in Writing Files to Plugin Directory', 'wp-easycart' ); ?></div><?php
						unlink($ec_test_filename);
					}
				}
			}

			// ======= permalinks test =======
			if( strstr( get_option( 'permalink_structure' ), '%postname%' ) === FALSE ) {?>
				<div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php esc_attr_e( 'Not using Post Name permalinks, which could have negative effects on your store. Edit this in your Settings -> Permalinks', 'wp-easycart' ); ?></div><?php 
			} else {?>
				<div class="ec_status_subtitles"><div class="dashicons-before dashicons-yes"></div><?php esc_attr_e( 'Post Name permalinks in use', 'wp-easycart' ); ?></div><?php
			}

			// ======= test file write to easycart plugin directory =======
			$ec_test_php = 'test file write'; 

			$ec_test_filename = dirname( __FILE__ ) . "/../../../../testfile.php";
			$ec_test_filehandler = fopen($ec_test_filename, 'w');
			if(!$ec_test_filehandler) {
			?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php esc_attr_e( 'Failed to Open File in EasyCart Directory', 'wp-easycart' ); ?></div><?php 
			} else {
				if(!fwrite($ec_test_filehandler, $ec_test_php)) {
				?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php esc_attr_e( 'Failed to Write File to EasyCart Directory', 'wp-easycart' ); ?></div><?php 
				} else {
					if(!fclose($ec_test_filehandler)) {
						?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php esc_attr_e( 'Failed to Close File in EasyCart Directory', 'wp-easycart' ); ?></div><?php 
						unlink($ec_test_filename);
					} else {
						?><div class="ec_status_subtitles"><div class="dashicons-before dashicons-yes"></div><?php esc_attr_e( 'Success in Writing Files to EasyCart Directory', 'wp-easycart' ); ?></div><?php
						unlink($ec_test_filename);
					}
				}
			}

			// ======= simpleXMLElement =======
			if( !class_exists( 'SimpleXMLElement' ) ){
				$using_live_shipping_with_sxml = false;
				if( $status->ec_using_live_shipping( ) && $status->ec_using_canadapost_shipping( ) && $status->ec_canadapost_shipping_setup( ) ){
					$using_live_shipping_with_sxml = true;
				}else if( $status->ec_using_live_shipping( ) && $status->ec_using_dhl_shipping( ) && $status->ec_dhl_uses_xml( ) && $status->ec_dhl_shipping_setup( ) ){ /* 6.0.2: the MyDHL API answers JSON */
					$using_live_shipping_with_sxml = true;
				}else if( $status->ec_using_live_shipping( ) && $status->ec_using_usps_shipping( ) && $status->ec_usps_shipping_setup( ) ){
					$using_live_shipping_with_sxml = true;
				}else if( $status->ec_using_live_shipping( ) && $status->ec_using_ups_shipping( ) && $status->ec_ups_shipping_setup( ) ){
					$using_live_shipping_with_sxml = true;
				}

				if( $using_live_shipping_with_sxml ){ ?>
				<div class="ec_status_subtitles"><div class="dashicons-before dashicons-warning"></div><?php esc_attr_e( 'Your live shipping setup requires the PHP extension SimpleXMLElement to function correctly. Please contact your host to enable this feature.', 'wp-easycart' ); ?></div>   
				<?php }else{ ?>
				<div class="ec_status_subtitles"><div class="dashicons-before dashicons-yes"></div><?php esc_attr_e( 'Some live shipping requires the SimpleXMLElement php extension. Currently this is not a problem, but if you add one of the live shippers that requires this, you may have problems.', 'wp-easycart' ); ?></div>
				<?php }
			}else{ ?>
				<div class="ec_status_subtitles"><div class="dashicons-before dashicons-yes"></div><?php esc_attr_e( 'SimpleXMLElement installed.', 'wp-easycart' ); ?></div>
			<?php }
		?>
		</div>
		<?php
		///////////////////////////////////////////////
		// EasyCart Status Section
		///////////////////////////////////////////////
		?>
		<div class="ec_status_header"><div class="ec_status_header_text"><?php esc_attr_e( 'EasyCart Setup Status', 'wp-easycart' ); ?> - <a href="https://docs.wpeasycart.com/wp-easycart-installation-guide/" target="_blank"><?php esc_attr_e( 'Click Here', 'wp-easycart' ); ?></a> <?php esc_attr_e( 'for our Installation Guide', 'wp-easycart' ); ?></div></div>
		<?php
		////////////////////////////
		// Data Folder Check
		////////////////////////////
		if( $status->wpeasycart_is_data_folder_setup( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'Data Folders Setup Correctly', 'wp-easycart' ); ?></span></div>
		<?php }else{ ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><a href="admin.php?page=wp-easycart-status&subpage=store-status&ec_admin_form_action=fix-data-folders&wp_easycart_nonce=<?php echo esc_attr( wp_create_nonce( 'wp-easycart-fix-data-folders' ) ); ?>"><?php esc_attr_e( 'Fix Errors', 'wp-easycart' ); ?></a> <?php echo esc_attr( $status->ec_get_data_folders_error( ) ); ?></span></div>
		<?php } ?>

		<?php
		////////////////////////////
		// Customer Uploads and Paid Downloads Privacy Checks ( 6.0.0; 6.0.5: they fetch the site's own addresses, so they run after the
		// page shows unless their answer is cached: wp_easycart_admin_deferred_checks, admin review M15 )
		////////////////////////////
		if ( class_exists( 'wp_easycart_admin_deferred_checks' ) ) {
			wp_easycart_admin_deferred_checks::maybe( 'uploads', __( 'Checking whether customer uploads are private…', 'wp-easycart' ) );
			wp_easycart_admin_deferred_checks::maybe( 'downloads', __( 'Checking whether paid download files are private…', 'wp-easycart' ) );
		} else {
			$ecds_area = 'uploads';
			include __DIR__ . '/access-checks.php';
			$ecds_area = 'downloads';
			include __DIR__ . '/access-checks.php';
		}
		?>

		<?php
		////////////////////////////
		// Store Page Setup Check
		////////////////////////////
		if( $status->ec_is_store_page_setup( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'Store Page Setup &amp; Connected Correctly', 'wp-easycart' ); ?></span></div>
		<?php }else{ ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php echo esc_attr( $status->ec_get_store_page_error( ) ); ?></span></div>
		<?php } ?>

		<?php
		/* 6.0.2: the store page is also the site's front page, so product links end on a "page not found". */
		if ( class_exists( 'wp_easycart_admin_store_front_page' ) && wp_easycart_admin_store_front_page::applies() ) { ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php echo esc_html( wp_easycart_admin_store_front_page::text() ); ?><?php if ( current_user_can( 'manage_options' ) ) { ?> <a href="<?php echo esc_url( wp_easycart_admin_store_front_page::create_url() ); ?>"><?php esc_html_e( 'Create Store page', 'wp-easycart' ); ?></a><?php } ?></span></div>
		<?php } ?>

		<?php
		////////////////////////////
		// Cart Page Setup Check
		////////////////////////////
		if( $status->ec_is_cart_page_setup( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'Cart Page Setup &amp; Connected Correctly', 'wp-easycart' ); ?></span></div>
		<?php }else{ ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php echo esc_attr( $status->ec_get_cart_page_error( ) ); ?></span></div>
		<?php } ?>

		<?php
		////////////////////////////
		// Account Page Setup Check
		////////////////////////////
		if( $status->ec_is_account_page_setup( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'Account Page Setup &amp; Connected Correctly', 'wp-easycart' ); ?></span></div>
		<?php }else{ ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php echo esc_attr( $status->ec_get_account_page_error( ) ); ?></span></div>
		<?php } ?>

		<?php
		/* 6.0.4: products linked to something other than their own store page ( a products CSV import in 6.0.3 gave new
		   products their first category's number as their page, which could be a menu item, a page or an image ). */
		if ( method_exists( $status, 'product_page_problems' ) ) {
			$ecds_product_pages = $status->product_page_problems();
			if ( $ecds_product_pages['count'] ) { ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><strong><?php echo esc_html( sprintf( /* translators: %s: number of products. */ _n( '%s product is not linked to its own product page.', '%s products are not linked to their own product page.', $ecds_product_pages['count'], 'wp-easycart' ), number_format_i18n( $ecds_product_pages['count'] ) ) ); ?></strong>
			<?php esc_html_e( 'A products CSV import in WP EasyCart 6.0.3 could link new products to a menu item, a page or an image instead of their own page. The fix links each product to its own page again and makes a new one where none is left. Your other pages, menu items and images are not changed.', 'wp-easycart' ); ?>
			<ul>
				<?php foreach ( $ecds_product_pages['rows'] as $ecds_product_page ) { ?>
				<li><?php echo esc_html( $status->product_page_text( $ecds_product_page ) ); ?></li>
				<?php } ?>
				<?php if ( $ecds_product_pages['count'] > count( $ecds_product_pages['rows'] ) ) { ?>
				<li><?php echo esc_html( sprintf( /* translators: %s: number of products not listed. */ _n( 'and %s more', 'and %s more', $ecds_product_pages['count'] - count( $ecds_product_pages['rows'] ), 'wp-easycart' ), number_format_i18n( $ecds_product_pages['count'] - count( $ecds_product_pages['rows'] ) ) ) ); ?></li>
				<?php } ?>
			</ul>
			<a class="ecds-job" data-job="fix-product-pages" href="admin.php?page=wp-easycart-status&subpage=store-status&ec_admin_form_action=fix-product-pages&wp_easycart_nonce=<?php echo esc_attr( wp_create_nonce( 'wp-easycart-fix-product-pages' ) ); ?>"><?php esc_html_e( 'Link products to their own pages', 'wp-easycart' ); ?></a></span></div>
			<?php } else { ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_html_e( 'Every product is linked to its own product page', 'wp-easycart' ); ?></span></div>
			<?php }
		}
		?>

		<?php
		///////////////////////////////////////////////
		// Shipping Status Section
		///////////////////////////////////////////////
		?>
		<div class="ec_status_header"><div class="ec_status_header_text"><?php esc_attr_e( 'Shipping Status', 'wp-easycart' ); ?> - <a href="https://docs.wpeasycart.com/wp-easycart-administrative-console-guide/?section=shipping-rates" target="_blank"><?php esc_attr_e( 'Click Here', 'wp-easycart' ); ?></a> <?php esc_attr_e( 'for Shipping Setup Help', 'wp-easycart' ); ?></div></div>
		<?php

		////////////////////////////
		// No Shipping Check
		////////////////////////////
		if( $status->ec_using_method_shipping( ) == false && $status->ec_using_live_shipping( ) == false && $status->ec_using_price_shipping( ) == false && $status->ec_using_weight_shipping( ) == false && $status->ec_using_quantity_shipping( ) == false && $status->ec_using_percentage_shipping( ) == false && $status->ec_using_fraktjakt_shipping( ) == false){
			/* 6.0.1: a store that told us it ships nothing has settled this; it is not an error. */
			if ( wp_easycart_admin_store_status::acknowledged( 'shipping' ) ) { ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'Nothing is shipped from this store, as you told us on the Store status page.', 'wp-easycart' ); ?></span></div>
		<?php } else { ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php esc_attr_e( 'No shipping methods have been setup at this time.', 'wp-easycart' ); ?></span></div>
		<?php }
		}



		////////////////////////////
		// Price Based Shipping Check
		////////////////////////////
		if( $status->ec_using_price_shipping( ) && $status->ec_price_shipping_setup( )  ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'You have successfully setup price based shipping.', 'wp-easycart' ); ?></span></div>
		<?php }else if( $status->ec_using_price_shipping( ) ){ ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php esc_attr_e( 'You have chosen to use price based shipping, but there doesn\'t appear to be any price triggers setup.', 'wp-easycart' ); ?></span></div>
		<?php }

		////////////////////////////
		// Weight Based Shipping Check
		////////////////////////////
		if( $status->ec_using_weight_shipping( ) && $status->ec_weight_shipping_setup( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'You have successfully setup weight based shipping.', 'wp-easycart' ); ?></span></div>
		<?php }else if( $status->ec_using_weight_shipping( ) ){ ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php esc_attr_e( 'You have chosen to use weight based shipping, but there doesn\'t appear to be any weight triggers setup.', 'wp-easycart' ); ?></span></div>
		<?php }

		////////////////////////////
		// Quantity Based Shipping Check
		////////////////////////////
		if( $status->ec_using_quantity_shipping( ) && $status->ec_quantity_shipping_setup( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'You have successfully setup quantity based shipping.', 'wp-easycart' ); ?></span></div>
		<?php }else if( $status->ec_using_quantity_shipping( ) ){ ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php esc_attr_e( 'You have chosen to use quantity based shipping, but there doesn\'t appear to be any quantity triggers setup.', 'wp-easycart' ); ?></span></div>
		<?php }

		////////////////////////////
		// Percentage Based Shipping Check
		////////////////////////////
		if( $status->ec_using_percentage_shipping( ) && $status->ec_percentage_shipping_setup( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'You have successfully setup percentage based shipping.', 'wp-easycart' ); ?></span></div>
		<?php }else if( $status->ec_using_percentage_shipping( ) ){ ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php esc_attr_e( 'You have chosen to use percentage based shipping, but there doesn\'t appear to be any percentage triggers setup.', 'wp-easycart' ); ?></span></div>
		<?php }

		////////////////////////////
		// Method Based Shipping Check
		////////////////////////////
		if( $status->ec_using_method_shipping( ) && $status->ec_method_shipping_setup( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'You have successfully setup method based shipping.', 'wp-easycart' ); ?></span></div>
		<?php }else if( $status->ec_using_method_shipping( ) ){ ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php esc_attr_e( 'You have chosen to use method based shipping, but there doesn\'t appear to be any method triggers setup.', 'wp-easycart' ); ?></span></div>
		<?php }

		////////////////////////////
		// Live Based Shipping Check
		////////////////////////////
		if( $status->ec_using_live_shipping( ) && !$status->ec_live_shipping_setup( ) ){ ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php esc_attr_e( 'You have live shipping selected, but no rates are setup.', 'wp-easycart' ); ?></span></div>
		<?php }

		////////////////////////////
		// UPS Shipping Check
		////////////////////////////
		if( $status->ec_using_live_shipping( ) && $status->ec_using_ups_shipping( ) && $status->ec_ups_shipping_setup( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'You have successfully setup UPS live shipping.', 'wp-easycart' ); ?></span></div>
		<?php }else if( $status->ec_using_live_shipping( ) && $status->ec_using_ups_shipping( ) ){ ?>
		<?php wp_easycart_admin_store_status::print_carrier_fix( 'ups' ); ?>
		<?php }

		////////////////////////////
		// USPS Shipping Check
		////////////////////////////
		if( $status->ec_using_live_shipping( ) && $status->ec_using_usps_shipping( ) && $status->ec_usps_shipping_setup( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'You have successfully setup USPS live shipping.', 'wp-easycart' ); ?></span></div>
		<?php }else if( $status->ec_using_live_shipping( ) && $status->ec_using_usps_shipping( ) ){ ?>
		<?php wp_easycart_admin_store_status::print_carrier_fix( 'usps' ); ?>
		<?php }

		////////////////////////////
		// FEDEX Shipping Check
		////////////////////////////
		if( $status->ec_using_live_shipping( ) && $status->ec_using_fedex_shipping( ) && $status->ec_fedex_shipping_setup( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'You have successfully setup FedEx live shipping.', 'wp-easycart' ); ?></span></div>
		<?php }else if( $status->ec_using_live_shipping( ) && $status->ec_using_fedex_shipping( ) ){ ?>
		<?php wp_easycart_admin_store_status::print_carrier_fix( 'fedex' ); ?>
		<?php }

		////////////////////////////
		// DHL Shipping Check
		////////////////////////////
		if( $status->ec_using_live_shipping( ) && $status->ec_using_dhl_shipping( ) && $status->ec_dhl_shipping_setup( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'You have successfully setup DHL live shipping.', 'wp-easycart' ); ?></span></div>
		<?php if ( $status->ec_dhl_uses_xml() ) { wp_easycart_admin_store_status::print_dhl_xml_notice(); } ?>
		<?php }else if( $status->ec_using_live_shipping( ) && $status->ec_using_dhl_shipping( ) ){ ?>
		<?php wp_easycart_admin_store_status::print_carrier_fix( 'dhl' ); ?>
		<?php }

		////////////////////////////
		// AUSPOST Shipping Check
		////////////////////////////
		if( $status->ec_using_live_shipping( ) && $status->ec_using_auspost_shipping( ) && $status->ec_auspost_shipping_setup( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'You have successfully setup Australia Post live shipping.', 'wp-easycart' ); ?></span></div>
		<?php }else if( $status->ec_using_live_shipping( ) && $status->ec_using_auspost_shipping( ) ){ ?>
		<?php wp_easycart_admin_store_status::print_carrier_fix( 'auspost' ); ?>
		<?php } 

		////////////////////////////
		// Canada Post Shipping Check
		////////////////////////////
		if( $status->ec_using_live_shipping( ) && $status->ec_using_canadapost_shipping( ) && $status->ec_canadapost_shipping_setup( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'You have successfully setup Canada Post live shipping.', 'wp-easycart' ); ?></span></div>
		<?php }else if( $status->ec_using_live_shipping( ) && $status->ec_using_canadapost_shipping( ) ){ ?>
		<?php wp_easycart_admin_store_status::print_carrier_fix( 'canadapost' ); ?>
		<?php } 

		////////////////////////////
		// Fraktjakt Shipping Check
		////////////////////////////
		if( $status->ec_using_fraktjakt_shipping( ) && $status->ec_fraktjakt_shipping_setup( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'You have successfully setup Fraktjakt live shipping.', 'wp-easycart' ); ?></span></div>
		<?php }else if( $status->ec_using_fraktjakt_shipping( ) ){ ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php esc_attr_e( 'Fraktjakt live shipping is setup incorrectly.', 'wp-easycart' ); ?></span></div>
		<?php } 

		///////////////////////////////////////////////
		// Tax Status Section
		///////////////////////////////////////////////
		?>

		<div class="ec_status_header"><div class="ec_status_header_text"><?php esc_attr_e( 'Tax Status', 'wp-easycart' ); ?> - <a href="https://docs.wpeasycart.com/wp-easycart-administrative-console-guide/?section=taxes" target="_blank"><?php esc_attr_e( 'Click Here', 'wp-easycart' ); ?></a> <?php esc_attr_e( 'for Tax Setup Help', 'wp-easycart' ); ?></div></div>

		<?php 
		////////////////////////////
		// No Tax Check
		////////////////////////////
		if( $status->ec_using_no_tax( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php
			/* 6.0.2: the old Store Admin › Rates › Tax Rates panel is gone. */
			/* translators: %s: link to Settings › Taxes. */
			echo sprintf( esc_html__( 'Your store charges no tax. You can set up tax rates under %s.', 'wp-easycart' ), '<a href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=tax' ) ) . '">' . esc_html__( 'Settings › Taxes', 'wp-easycart' ) . '</a>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts.
		?></span></div>
		<?php }

		////////////////////////////
		// State Tax Check
		////////////////////////////
		if( $status->ec_using_state_tax( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'You have successfully configured state/province taxes.', 'wp-easycart' ); ?></span></div>
		<?php }

		////////////////////////////
		// Country Tax Check
		////////////////////////////
		if( $status->ec_using_country_tax( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'You have successfully configured country taxes.', 'wp-easycart' ); ?></span></div>
		<?php }

		////////////////////////////
		// Gloabl Tax Check
		////////////////////////////
		if( $status->ec_using_global_tax( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'You have successfully configured global taxes.', 'wp-easycart' ); ?></span></div>
		<?php }

		////////////////////////////
		// Duty Tax Check
		////////////////////////////
		if( $status->ec_using_duty_tax( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'You have successfully configured customs duty or export taxes.', 'wp-easycart' ); ?></span></div>
		<?php }

		////////////////////////////
		// VAT Tax Check
		////////////////////////////
		if( $status->ec_using_vat_tax( ) && $status->ec_global_vat_setup( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'You have successfully configured VAT.', 'wp-easycart' ); ?></span></div>
		<?php }else if( $status->ec_using_vat_tax( ) ){ ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php esc_attr_e( 'You have selected to use VAT, but have not entered a rate and/or have not set any individual country rates.', 'wp-easycart' ); ?></span></div>
		<?php } ?>




		<div class="ec_status_header">
			<div class="ec_status_header_text"><?php esc_attr_e( 'Payment Status', 'wp-easycart' ); ?> - 
				<a href="https://docs.wpeasycart.com/wp-easycart-administrative-console-guide/?section=payment" target="_blank"><?php esc_attr_e( 'Click Here', 'wp-easycart' ); ?></a> <?php esc_attr_e( 'for Payment Setup Help', 'wp-easycart' ); ?>
			</div>
		</div>
		<?php

		///////////////////////////////////////////////
		// Payment Status Section
		///////////////////////////////////////////////

		////////////////////////////
		// No Payment Type Selected Check
		////////////////////////////
		if( $status->ec_no_payment_selected( ) ){ ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php esc_attr_e( 'You have not selected a payment method, the checkout process cannot be completed by your customers at this time.', 'wp-easycart' ); ?></span></div>
		<?php } 

		////////////////////////////
		// Manual Payment Type Selected Check
		////////////////////////////
		if( $status->ec_manual_payment_selected( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_attr_e( 'You have setup your store to use manual payment. This method requires your customer to send a check or direct deposit before shipping.', 'wp-easycart' ); ?></span></div>
		<?php } 

		////////////////////////////
		// Third Party Payment Type Selected Check
		////////////////////////////
		if( $status->ec_third_party_payment_selected( ) && $status->ec_third_party_payment_setup( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php echo sprintf( esc_attr__( 'You have selected to use %s as a third party payment method and you have entered all necessary info.', 'wp-easycart' ), esc_attr( $status->ec_get_third_party_method( ) ) ); ?></span></div>
		<?php }else if( $status->ec_third_party_payment_selected( ) ){ ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php echo sprintf( esc_attr__( 'You have selected %s, but have missed some necessary info. Go to WP EasyCart -> Settings -> Payment to resolve this.', 'wp-easycart' ), esc_attr( $status->ec_get_third_party_method( ) ) ); ?></span></div>
		<?php } 

		////////////////////////////
		// Live Payment Type Selected Check
		////////////////////////////
		if( $status->ec_live_payment_selected( ) && $status->ec_live_payment_setup( ) ){ ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php echo sprintf( esc_attr__( 'You have selected to use %s as a live payment method and you have entered all necessary info.', 'wp-easycart' ), esc_attr( $status->ec_get_live_payment_method( ) ) ); ?></span></div>
		<?php }else if( $status->ec_live_payment_selected( ) ){ ?>
		<?php $wpec_pay_missing = method_exists( $status, 'ec_live_payment_missing' ) ? $status->ec_live_payment_missing() : ''; /* 6.0.2: say what is missing when it is known */ ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php echo '' !== $wpec_pay_missing ? esc_html( $wpec_pay_missing ) : sprintf( esc_attr__( 'You have selected %s, but have missed some necessary info. Go to WP EasyCart -> Settings -> Payment to resolve this.', 'wp-easycart' ), esc_attr( $status->ec_get_live_payment_method( ) ) ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=payment' ) ); ?>"><?php esc_html_e( 'Open Settings › Payments', 'wp-easycart' ); ?></a></span></div>
		<?php }

		/* 6.0.6: settings that no longer work as they did ( NMI's Cardinal Centinel, a retired third-party gateway ). */
		if ( method_exists( $status, 'ec_payment_retired_notes' ) ) {
			foreach ( $status->ec_payment_retired_notes() as $wpec_retired_note ) {
				$wpec_retired_error = ( 'error' === $wpec_retired_note['tone'] );
				?>
		<div class="<?php echo $wpec_retired_error ? 'ec_status_error' : 'ec_status_warning'; ?>"><div class="dashicons-before <?php echo $wpec_retired_error ? 'dashicons-no' : 'dashicons-warning'; ?>"></div><span class="ec_status_label"><?php echo esc_html( $wpec_retired_note['title'] . '. ' . $wpec_retired_note['text'] ); ?> <a href="<?php echo esc_url( ! empty( $wpec_retired_note['url'] ) ? $wpec_retired_note['url'] : admin_url( 'admin.php?page=wp-easycart-settings&subpage=payment' ) ); ?>"><?php echo esc_html( ! empty( $wpec_retired_note['link'] ) ? $wpec_retired_note['link'] : __( 'Open Settings › Payments', 'wp-easycart' ) ); ?></a></span></div>
				<?php
			}
		}

		/* 6.0.2: subscriptions are billed through Stripe only; subscription products for sale can't be bought without it. */
		if ( class_exists( 'wp_easycart_subscription_gateway' ) ) {
			$wpec_subscriptions_stranded = wp_easycart_subscription_gateway::stranded_products();
			if ( $wpec_subscriptions_stranded > 0 ) {
				$wpec_subscriptions_text = wp_easycart_subscription_gateway::text( 'status', $wpec_subscriptions_stranded );
				?>
				<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label"><?php echo esc_html( $wpec_subscriptions_text['title'] . '. ' . $wpec_subscriptions_text['detail'] ); ?> <a href="<?php echo esc_url( wp_easycart_subscription_gateway::settings_url() ); ?>"><?php esc_html_e( 'Open Settings › Payments', 'wp-easycart' ); ?></a></span></div>
				<?php
			}
		}

		/* 6.0.2: a gateway in sandbox / test mode is a warning, not an error: it works, but no real money moves ( owner bug round 4, item 11 ). */
		if ( method_exists( $status, 'ec_payment_test_modes' ) ) {
			foreach ( $status->ec_payment_test_modes() as $wpec_test_gateway ) {
				?>
		<div class="ec_status_warning"><div class="dashicons-before dashicons-warning"></div><span class="ec_status_label"><?php echo esc_html( sprintf( /* translators: %s: payment gateway name. */ __( '%s is in sandbox ( test ) mode, so its payments are not real charges. Switch it to live before you take real orders.', 'wp-easycart' ), $wpec_test_gateway ) ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=payment' ) ); ?>"><?php esc_html_e( 'Open Settings › Payments', 'wp-easycart' ); ?></a></span></div>
				<?php
			}
		}

		/* 6.0.7: each Store setup area in one sentence ( D17 ), so support reads how the store ships, taxes and takes payment. */
		if ( class_exists( 'wp_easycart_admin_setup' ) ) {
			wp_easycart_admin_setup::store_status_rows();
		}

		/* 6.0.8: bookings run on time ( WP-Cron for reminders, the store's clock ), once the store takes bookings. */
		if ( class_exists( 'wp_easycart_admin_setup_bookings' ) ) {
			wp_easycart_admin_setup_bookings::store_status_rows();
		}

		/* 6.0.9: a store's own copy of the product page template keeps the older tab row ( product sections' D6 ). */
		if ( class_exists( 'wp_easycart_product_sections' ) ) {
			wp_easycart_product_sections::store_status_rows();
		}

		/* 6.0.9: a store's own copy of the store page template keeps the older sidebar ( the filters plan's D12 ). */
		if ( class_exists( 'wp_easycart_store_filters' ) ) {
			wp_easycart_store_filters::store_status_rows();
		}

		/* 6.0.4: Stripe test-mode customers, and a test mode chosen without test keys. */
		if ( class_exists( 'wp_easycart_stripe_mode' ) ) {
			wp_easycart_stripe_mode::store_status_rows();
		}

		/* 6.0.4: the EU withdrawal button ( Settings › Checkout › Withdrawal button ). */
		if ( class_exists( 'wp_easycart_admin_withdrawals' ) ) {
			wp_easycart_admin_withdrawals::store_status_rows();
		}

		/* 6.0.8: pickup orders nobody accepted in time on the order board ( D9 ). */
		if ( class_exists( 'wp_easycart_admin_order_board' ) ) {
			wp_easycart_admin_order_board::store_status_rows();
		}

		/* 6.0.2: checkout protection ( card testing ). */
		if ( class_exists( 'wp_easycart_admin_checkout_protection' ) ) {
			wp_easycart_admin_checkout_protection::store_status_rows();
		}

		/* 6.0.2: what search engines and AI assistants can read ( Settings › Search & AI ). */
		if ( class_exists( 'wp_easycart_admin_search_ai' ) ) {
			wp_easycart_admin_search_ai::store_status_rows();
		}

		/* 6.0.2: cookie consent ( Settings › Integrations › Cookie consent ): which banner was found and what is read. */
		if ( class_exists( 'wp_easycart_consent' ) && method_exists( 'wp_easycart_consent', 'store_status_rows' ) ) {
			wp_easycart_consent::store_status_rows();
		}

		/* 6.0.2: store activity for Reports ( Settings › Integrations › Store activity ), and whether cookie consent lets browsers count. */
		if ( class_exists( 'wp_easycart_store_activity' ) && method_exists( 'wp_easycart_store_activity', 'store_status_rows' ) ) {
			wp_easycart_store_activity::store_status_rows();
		}

		////////////////////////////
		// MISCELLANEOUS
		////////////////////////////
		?>
		<div class="ec_status_header"><div class="ec_status_header_text"><?php esc_attr_e( 'Miscellaneous', 'wp-easycart' ); ?></div></div>
		<?php
		////////////////////////////
		// Provide fix for custom post type links
		////////////////////////////
		?>

		<?php if ( class_exists( 'wp_easycart_admin_store_links' ) ) { /* 6.0.8 */ ?>
		<div class="ec_status_success">
			<div class="dashicons-before dashicons-yes"></div>
			<span class="ec_status_label"><?php esc_html_e( 'A product, category or brand page says Page not found?', 'wp-easycart' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-status&subpage=store-links' ) ); ?>"><?php esc_html_e( 'Store links finds why and fixes it', 'wp-easycart' ); ?></a></span>
		</div>
		<?php } ?>
		<?php
		if ( class_exists( 'wp_easycart_admin_product_photos' ) ) { /* 6.0.8 */
			$wpeasycart_ph_tab = wp_easycart_admin_product_photos::tab_count();
			?>
		<div class="<?php echo $wpeasycart_ph_tab['count'] ? 'ec_status_warning' : 'ec_status_success'; ?>">
			<div class="dashicons-before <?php echo $wpeasycart_ph_tab['count'] ? 'dashicons-warning' : 'dashicons-yes'; ?>"></div>
			<span class="ec_status_label">
			<?php
			if ( $wpeasycart_ph_tab['count'] ) {
				/* translators: %s: number of photos */
				echo esc_html( sprintf( _n( '%s product photo needs you ( broken, small, very large or not in the media library ).', '%s product photos need you ( broken, small, very large or not in the media library ).', $wpeasycart_ph_tab['count'], 'wp-easycart' ), number_format_i18n( $wpeasycart_ph_tab['count'] ) ) );
			} else {
				esc_html_e( 'Product photos blurry, slow or out of line on your store page?', 'wp-easycart' );
			}
			?>
			<a href="<?php echo esc_url( wp_easycart_admin_product_photos::url() ); ?>"><?php esc_html_e( 'Product photos checks each one and fixes it', 'wp-easycart' ); ?></a></span>
		</div>
		<?php } ?>
		<div class="ec_status_success">
			<div class="dashicons-before dashicons-yes"></div>
			<span class="ec_status_label"><?php esc_attr_e( 'If you are having problems with store links', 'wp-easycart' ); ?>,
				<?php
				/* Repair tools run as resumable batch jobs ( store-status-v2.js, ecv2_status_job ). The hrefs
				   still carry the old nonce-checked actions, which now redirect into the same job. 6.0.0 */
				?>
				<a class="ecds-job" data-job="reset-store-permalinks" href="admin.php?page=wp-easycart-status&subpage=store-status&ec_admin_form_action=reset-store-permalinks&wp_easycart_nonce=<?php echo esc_attr( wp_create_nonce( 'wp-easycart-reset-store-permalinks' ) ); ?>"><?php esc_attr_e( 'reset permalinks', 'wp-easycart' ); ?></a>
				|
				<a class="ecds-job" data-job="rebuild-store-permalinks" href="admin.php?page=wp-easycart-status&subpage=store-status&ec_admin_form_action=reset-store-permalinks&ec_reset_phase2=true&wp_easycart_nonce=<?php echo esc_attr( wp_create_nonce( 'wp-easycart-reset-store-permalinks' ) ); ?>"><?php esc_attr_e( 'rebuild permalinks', 'wp-easycart' ); ?></a>
				|
				<a class="ecds-job" data-job="fix-category-permalinks" href="admin.php?page=wp-easycart-status&subpage=store-status&ec_admin_form_action=fix-category-permalinks&wp_easycart_nonce=<?php echo esc_attr( wp_create_nonce( 'wp-easycart-fix-category-permalinks' ) ); ?>"><?php esc_attr_e( 'Fix Category Permalink Issues', 'wp-easycart' ); ?></a>
				|
				<a class="ecds-job" data-job="fix-product-permalinks" href="admin.php?page=wp-easycart-status&subpage=store-status&ec_admin_form_action=fix-product-permalinks&wp_easycart_nonce=<?php echo esc_attr( wp_create_nonce( 'wp-easycart-fix-product-permalinks' ) ); ?>"><?php esc_attr_e( 'Fix Product Permalink Issues', 'wp-easycart' ); ?></a>
				|
				<a class="ecds-job" data-job="fix-post-tags" href="admin.php?page=wp-easycart-status&subpage=store-status&ec_admin_form_action=fix-post-tags&wp_easycart_nonce=<?php echo esc_attr( wp_create_nonce( 'wp-easycart-fix-post-tags' ) ); ?>"><?php esc_attr_e( 'Fix Post Tags', 'wp-easycart' ); ?></a>
			</span>
		</div>

		<div class="ecds-job-progress" id="ecds_job_progress" hidden>
			<div class="ecds-job-progress-head"><strong id="ecds_job_label"></strong> <span class="ecds-job-step" id="ecds_job_step"></span></div>
			<div class="ecds-job-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="ecds_job_bar"><span id="ecds_job_bar_fill"></span></div>
			<div class="ecds-job-progress-foot"><span id="ecds_job_count" role="status" aria-live="polite"></span> <span id="ecds_job_actions"></span></div>
		</div>

		<?php
		/* Row counts are cached for five minutes ( wp_easycart_admin_store_status::log_sizes() );
		   COUNT(*) on a million-row log on every page load was the slowest part of this screen. 6.0.0 */
		$ecds_log_sizes = $status->log_sizes();
		$response_log_size = (int) $ecds_log_sizes['response'];
		$webhook_log_size = (int) $ecds_log_sizes['webhook'];
		?>

		<?php if ( $response_log_size > 100000 ) {
			echo '<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label" style="line-height:2em;">' . sprintf( esc_attr__( 'Your database storage for your gateway log has %d items and is bigger than it should be, please take a moment to remove the older log items.', 'wp-easycart' ), (int) $response_log_size ) . ' <a class="ecds-job" data-job="fix-gateway-log" href="admin.php?page=wp-easycart-status&subpage=store-status&ec_admin_form_action=fix-gateway-log&wp_easycart_nonce=' . esc_attr( wp_create_nonce( 'wp-easycart-fix-gateway-log' ) ) . '">' . esc_attr__( 'Click here to trim your gateway log to the last 100 items', 'wp-easycart' ) . '</a></span></div>';
		} else {
			echo '<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label">' . sprintf( esc_attr__( 'Your database storage for your gateway log has %d items, nothing to worry about.', 'wp-easycart' ), (int) $response_log_size ) . '</span></div>';
		} ?>

		<?php if ( $webhook_log_size > 100000 ) {
			echo '<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label" style="line-height:2em;">' . sprintf( esc_attr__( 'Your database storage for your webhook log has %d items and is bigger than it should be, please take a moment to remove the older log items.', 'wp-easycart' ), (int) $webhook_log_size ) . ' <a class="ecds-job" data-job="fix-webhook-log" href="admin.php?page=wp-easycart-status&subpage=store-status&ec_admin_form_action=fix-webhook-log&wp_easycart_nonce=' . esc_attr( wp_create_nonce( 'wp-easycart-fix-webhook-log' ) ) . '">' . esc_attr__( 'Click here to trim your webhook log to the last 1000 items', 'wp-easycart' ) . '</a></span></div>';
		} else {
			echo '<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label">' . sprintf( esc_attr__( 'Your database storage for your webhook log has %d items, nothing to worry about.', 'wp-easycart' ), (int) $webhook_log_size ) . '</span></div>';
		} ?>

		<?php
		// 6.0.2: WP EasyCart's Elementor display conditions register only on Elementor Pro 3.19 to 4.x; a row once Elementor Pro
		// is newer ( a warning when pages use one: those elements show to every visitor ).
		if ( class_exists( 'WP_EasyCart_Elementor_Dynamic' ) && method_exists( 'WP_EasyCart_Elementor_Dynamic', 'store_status_rows' ) ) {
			WP_EasyCart_Elementor_Dynamic::store_status_rows();
		}
		?>

		<?php
		/* 6.0.2: with the Conversions API on, a template copied before 6.0.2 sends Meta events without an event ID, and Meta
		   counts them twice ( the server sends the same events with one ). Only shown while the Conversions API is on. */
		if ( method_exists( $status, 'meta_template_copies' ) && get_option( 'ec_option_fb_capi' ) ) {
			$ecds_meta_copies = $status->meta_template_copies();
			?>
		<div class="ec_status_header"><div class="ec_status_header_text"><?php esc_html_e( 'Meta tracking', 'wp-easycart' ); ?></div></div>
			<?php if ( $ecds_meta_copies ) { ?>
				<?php foreach ( $ecds_meta_copies as $ecds_meta_file => $ecds_meta_copy ) { ?>
		<div class="ec_status_error"><div class="dashicons-before dashicons-no"></div><span class="ec_status_label" style="line-height:1.6em;"><?php
					echo esc_html(
						sprintf(
							/* translators: 1: template file name, 2: Meta event names, 3: the copy's path. */
							'ec_cart_success.php' === $ecds_meta_file ? __( 'Your copy of %1$s sends %2$s to Meta without an event ID, so with the Conversions API on, Meta counts every sale twice. Update the copy from WP EasyCart\'s current template, or delete it: %3$s', 'wp-easycart' ) : __( 'Your copy of %1$s sends %2$s to Meta without an event ID, so with the Conversions API on, Meta counts those events twice. Update the copy from WP EasyCart\'s current template, or delete it: %3$s', 'wp-easycart' ),
							$ecds_meta_file,
							$ecds_meta_copy['events'],
							str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $ecds_meta_copy['path'] ) )
						)
					);
				?></span></div>
				<?php } ?>
			<?php } else { ?>
		<div class="ec_status_success"><div class="dashicons-before dashicons-yes"></div><span class="ec_status_label"><?php esc_html_e( 'Meta events carry one event ID from the browser and the server, so Meta counts each one once.', 'wp-easycart' ); ?></span></div>
			<?php } ?>
		<?php } ?>

	</div>
<?php
$ecds_html = ob_get_clean();
$ecds_pass = substr_count( $ecds_html, 'class="ec_status_success"' ) + substr_count( $ecds_html, "class='ec_status_success'" ) + substr_count( $ecds_html, 'class="ec_status_subs ec_status_success"' );
$ecds_fail = substr_count( $ecds_html, 'class="ec_status_error"' ) + substr_count( $ecds_html, "class='ec_status_error'" );
$ecds_warn = substr_count( $ecds_html, 'dashicons-before dashicons-warning' );
$ecds_ok   = ( 0 === $ecds_fail );
?>
<div class="ecv2-wrap ecds">

	<div class="ecv2-page-header">
		<div class="ecv2-page-header-left">
			<span class="dashicons dashicons-admin-generic ecv2-page-header-icon"></span>
			<h2 class="ecv2-page-title"><?php esc_html_e( 'Diagnostics', 'wp-easycart' ); ?></h2>
		</div>
		<div class="ecv2-page-header-right">
			<a href="<?php echo esc_url_raw( wp_easycart_admin()->helpsystem->print_docs_url( 'settings', 'store-status', 'settings' ) ); ?>" target="_blank" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm"><span class="dashicons dashicons-editor-help"></span> <span class="ecv2-btn-label"><?php esc_html_e( 'Help', 'wp-easycart' ); ?></span></a>
			<button type="button" class="ecv2-btn ecv2-btn-sm" id="ecds_toggle_passed" onclick="ecds_toggle_passed();"><?php esc_html_e( 'Show passed checks', 'wp-easycart' ); ?></button>
		</div>
	</div>

	<?php if ( class_exists( 'wp_easycart_admin_store_links' ) ) { wp_easycart_admin_store_links::print_tabs( 'store-status' ); } /* 6.0.8 */ ?>
	<?php if ( class_exists( 'wp_easycart_admin_store_links' ) && method_exists( 'wp_easycart_admin_store_links', 'print_checks_callout' ) ) { wp_easycart_admin_store_links::print_checks_callout(); } /* 6.0.8: what Store links found, so its tab isn't missed */ ?>
	<?php if ( class_exists( 'wp_easycart_admin_product_photos' ) ) { wp_easycart_admin_product_photos::print_checks_callout(); } /* 6.0.8: what the photo check found */ ?>

	<div class="ecds-summary <?php echo $ecds_ok ? ( $ecds_warn ? 'is-warn' : 'is-ok' ) : 'is-bad'; ?>">
		<span class="ecds-summary-icon"><span class="dashicons <?php echo $ecds_ok ? ( $ecds_warn ? 'dashicons-warning' : 'dashicons-yes' ) : 'dashicons-no'; ?>"></span></span>
		<div class="ecds-summary-text">
			<strong><?php
			if ( ! $ecds_ok ) { echo esc_html( sprintf( _n( '%d problem needs attention', '%d problems need attention', $ecds_fail, 'wp-easycart' ), $ecds_fail ) ); }
			elseif ( $ecds_warn ) { echo esc_html( sprintf( _n( 'Everything works, with %d server warning', 'Everything works, with %d server warnings', $ecds_warn, 'wp-easycart' ), $ecds_warn ) ); }
			else { esc_html_e( 'Everything checks out', 'wp-easycart' ); }
			?></strong>
			<span><?php echo esc_html( sprintf( __( '%1$d checks passed · %2$d warnings · %3$d problems. Checked just now.', 'wp-easycart' ), $ecds_pass, $ecds_warn, $ecds_fail ) ); ?></span>
		</div>
		<span class="ecds-summary-counts">
			<span class="ecds-count is-ok"><?php echo (int) $ecds_pass; ?></span>
			<span class="ecds-count is-warn"><?php echo (int) $ecds_warn; ?></span>
			<span class="ecds-count is-bad"><?php echo (int) $ecds_fail; ?></span>
		</span>
	</div>

	<div class="ecds-body<?php echo $ecds_ok && ! $ecds_warn ? '' : ' hide-passed'; ?>" id="ecds_body">
		<?php echo $ecds_html; // Check markup rendered above; strings are escaped at their source. ?>
	</div>

	<?php if ( $ecds_is_free && class_exists( 'wp_easycart_admin_upsell' ) ) : ?>
	<div class="ecds-upsell">
		<?php wp_easycart_admin_upsell::print_feature_strip( 'default' ); ?>
	</div>
	<?php endif; ?>

</div>
<style>
/* Repair job progress ( 6.0.0 ). Lives here because this is the only screen that uses it. */
.ecds-job-progress { margin:8px 0 12px; padding:12px 14px; background:#fff; border:1px solid var(--ecv2-g200, #e2e8f0); border-radius:var(--ecv2-rl, 8px); }
.ecds-job-progress[hidden] { display:none; }
.ecds-job-progress-head { display:flex; justify-content:space-between; gap:12px; margin-bottom:8px; }
.ecds-job-step { color:#64748b; font-size:12px; }
.ecds-job-bar { position:relative; height:8px; border-radius:999px; background:#e2e8f0; overflow:hidden; }
.ecds-job-bar span { display:block; height:100%; width:0; background:var(--ec-brand, #2271b1); transition:width .25s ease; }
.ecds-job-bar.is-indeterminate span { width:35%; animation:ecds-job-slide 1.2s linear infinite; }
@keyframes ecds-job-slide { from { transform:translateX(-100%); } to { transform:translateX(300%); } }
.ecds-job-progress-foot { display:flex; justify-content:space-between; align-items:center; gap:12px; margin-top:8px; font-size:12px; color:#475569; }
.ecds-job-progress.is-error { border-color:#f1b0b0; }
.ecds-job-progress.is-error .ecds-job-progress-foot { color:#b32d2e; }
.ecds-job-progress .ecv2-btn { margin-left:6px; }
.ecds-body.is-busy a.ecds-job { pointer-events:none; opacity:.5; }
</style>
<script>
function ecds_toggle_passed() {
	var body = document.getElementById( 'ecds_body' ), btn = document.getElementById( 'ecds_toggle_passed' );
	body.classList.toggle( 'hide-passed' );
	btn.textContent = body.classList.contains( 'hide-passed' ) ? <?php echo wp_json_encode( __( 'Show passed checks', 'wp-easycart' ) ); ?> : <?php echo wp_json_encode( __( 'Hide passed checks', 'wp-easycart' ) ); ?>;
}
jQuery( function() {
	var body = document.getElementById( 'ecds_body' ), btn = document.getElementById( 'ecds_toggle_passed' );
	if ( body && ! body.classList.contains( 'hide-passed' ) ) { btn.textContent = <?php echo wp_json_encode( __( 'Hide passed checks', 'wp-easycart' ) ); ?>; }
	/* Sections: wrap each .ec_status_header and the rows that follow it into a card. */
	jQuery( '#ecds_body .ec_status_header' ).each( function() {
		var $h = jQuery( this ), $card = jQuery( '<div class="ecds-card">' ), $rows = $h.nextUntil( '.ec_status_header' );
		$h.before( $card ); $card.append( $h ).append( $rows );
		var fails = $card.find( '.ec_status_error' ).length, warns = $card.find( '.dashicons-warning' ).length;
		$card.toggleClass( 'is-bad', fails > 0 ).toggleClass( 'is-warn', fails === 0 && warns > 0 );
		$h.append( '<span class="ecds-card-badge">' + ( fails ? fails + ' ' + <?php echo wp_json_encode( __( 'to fix', 'wp-easycart' ) ); ?> : ( warns ? warns + ' ' + <?php echo wp_json_encode( __( 'warnings', 'wp-easycart' ) ); ?> : <?php echo wp_json_encode( __( 'OK', 'wp-easycart' ) ); ?> ) ) + '</span>' );
	} );
} );
</script>

<?php /* 6.0.1: "Remove N rates" on a live shipping check. One handler for every carrier row. */ ?>
<script>
jQuery( function( $ ) {
	$( document ).on( 'click', '.ecss-carrier-clear', function() {
		var $btn = $( this ), label = $btn.text();
		if ( ! window.confirm( $btn.data( 'confirm' ) ) ) { return; }
		$btn.prop( 'disabled', true );
		$.post( ( window.ajaxurl || ( window.wpeasycart_admin_ajax_object && wpeasycart_admin_ajax_object.ajax_url ) ), {
			action: 'ecv2_status_clear_carrier_rates',
			carrier: $btn.data( 'carrier' ),
			nonce: $btn.data( 'nonce' )
		} ).done( function( r ) {
			if ( r && r.success ) { window.location.reload(); return; }
			$btn.prop( 'disabled', false ).text( label );
			window.alert( ( r && r.data && r.data.message ) ? r.data.message : label );
		} ).fail( function() { $btn.prop( 'disabled', false ).text( label ); } );
	} );
} );
</script>
