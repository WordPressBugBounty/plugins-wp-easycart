<?php
/**
 * Settings › Taxes ( V2 declaration ).
 *
 * Replaces the classic Taxes page ( subpage=tax ). Every plain option is a
 * field. Three editors are not options and get their own small V2 tables,
 * printed by section render callables and saved through the ecv2_tax_*
 * handlers in wp_easycart_admin_tax_v2 ( admin/inc/wp_easycart_admin_tax_v2.php ):
 *
 *  - Rates by state and by country ( rows in ec_taxrate ).
 *  - VAT rate per country ( ec_country.vat_rate_cnt / vat_b2b_enabled ).
 *  - The Canada province × role grid ( ec_option_canada_tax_options ).
 *
 * The global, duty and VAT switches and rates never were options: the classic
 * page derived them from the ec_taxrate row ( tax_by_all / tax_by_duty /
 * tax_by_vat|tax_by_single_vat ). They are declared here under their classic
 * input ids, which the engine stores as options, and every save re-syncs the
 * ec_taxrate row from those options ( on_save ). Their defaults are read from
 * the existing row so a store converted mid-flight shows its real state.
 *
 * Assets: the page-level 'enqueue' callable ( admin/css/settings-tax-v2.css,
 * admin/js/settings-tax-v2.js ). Render callables print markup only.
 *
 * @since 6.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* The controller is included by admin/admin-init.php; this covers any other route that reads the declarations. */
if ( function_exists( 'add_action' ) && ! class_exists( 'wp_easycart_admin_tax_v2' ) && file_exists( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_tax_v2.php' ) ) {
	require_once EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_tax_v2.php';
}

/* ------------------------------------------------------------------ */
/* Helpers                                                             */
/* ------------------------------------------------------------------ */

if ( ! function_exists( 'ecst_tax_db' ) ) {
	/** True inside WordPress with a database; false for the migration-map generator, which includes this file standalone. */
	function ecst_tax_db() {
		return isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) && function_exists( 'update_option' ) && class_exists( 'wp_easycart_admin_tax_v2' );
	}
}

if ( ! function_exists( 'ecst_tax_rate_row' ) ) {
	/** The ec_taxrate row behind a classic switch: 'global' ( tax_by_all ), 'duty' or 'vat' ( tax_by_vat|tax_by_single_vat ). Null when off. */
	function ecst_tax_rate_row( $type ) {
		static $rows = null;
		if ( null === $rows ) {
			$rows = array( 'global' => null, 'duty' => null, 'vat' => null );
			if ( ecst_tax_db() ) {
				global $wpdb;
				$results = $wpdb->get_results( 'SELECT * FROM ec_taxrate WHERE tax_by_all = 1 OR tax_by_duty = 1 OR tax_by_vat = 1 OR tax_by_single_vat = 1' );
				foreach ( (array) $results as $row ) {
					if ( $row->tax_by_all && null === $rows['global'] ) {
						$rows['global'] = $row;
					} elseif ( $row->tax_by_duty && null === $rows['duty'] ) {
						$rows['duty'] = $row;
					} elseif ( ( $row->tax_by_vat || $row->tax_by_single_vat ) && null === $rows['vat'] ) {
						$rows['vat'] = $row;
					}
				}
			}
		}
		return isset( $rows[ $type ] ) ? $rows[ $type ] : null;
	}
}

if ( ! function_exists( 'ecst_tax_country_options' ) ) {
	/** iso2 => name for every country ( optionally only the given iso2 codes ), with an empty first choice. */
	function ecst_tax_country_options( $empty_label, $only = array() ) {
		$options = array( '' => $empty_label );
		if ( ! ecst_tax_db() ) {
			return $options;
		}
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT iso2_cnt, name_cnt FROM ec_country ORDER BY sort_order ASC, name_cnt ASC' );
		foreach ( (array) $rows as $row ) {
			if ( ! empty( $only ) && ! in_array( $row->iso2_cnt, $only, true ) ) {
				continue;
			}
			$options[ $row->iso2_cnt ] = $row->name_cnt;
		}
		return $options;
	}
}

if ( ! function_exists( 'ecst_tax_us_state_options' ) ) {
	/** code => name for US states ( ec_country id 223 ), with an empty first choice. */
	function ecst_tax_us_state_options() {
		$options = array( '' => __( 'Select a state', 'wp-easycart' ) );
		if ( ! ecst_tax_db() ) {
			return $options;
		}
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT code_sta, name_sta FROM ec_state WHERE idcnt_sta = 223 ORDER BY name_sta ASC' );
		foreach ( (array) $rows as $row ) {
			$options[ $row->code_sta ] = $row->name_sta;
		}
		return $options;
	}
}

/* ------------------------------------------------------------------ */
/* Assets ( page-level enqueue, called from admin_enqueue_scripts )    */
/* ------------------------------------------------------------------ */

if ( ! function_exists( 'ecst_tax_enqueue' ) ) {
	function ecst_tax_enqueue( $page ) {
		$css = plugins_url( '/admin/css/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
		$js  = plugins_url( '/admin/js/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
		wp_enqueue_style( 'wp_easycart_admin_settings_tax_v2_css', $css . 'settings-tax-v2.css', array( 'wp_easycart_admin_settings_page_v2_css' ), EC_CURRENT_VERSION );
		wp_enqueue_script( 'wp_easycart_admin_settings_tax_v2_js', $js . 'settings-tax-v2.js', array( 'jquery', 'wp_easycart_admin_settings_page_v2_js' ), EC_CURRENT_VERSION, true );
		wp_localize_script( 'wp_easycart_admin_settings_tax_v2_js', 'ectx_vars', array(
			'i18n' => array(
				'saving'         => __( 'Saving…', 'wp-easycart' ),
				'saved'          => __( 'Saved', 'wp-easycart' ),
				'added'          => __( 'Added', 'wp-easycart' ),
				'deleting'       => __( 'Deleting…', 'wp-easycart' ),
				'failed'         => __( 'Could not save. Retry', 'wp-easycart' ),
				'pick_geo'       => __( 'Choose one first', 'wp-easycart' ),
				'enter_rate'     => __( 'Enter a rate', 'wp-easycart' ),
				'confirm_delete' => __( 'Delete this rate?', 'wp-easycart' ),
				/* translators: %s: the place the rate is for, e.g. Canada. */
				'confirm_named'  => __( 'Delete the %s rate?', 'wp-easycart' ),
				'confirm_note'   => __( 'Orders already placed keep the tax they were charged.', 'wp-easycart' ),
				'confirm_keep'   => __( 'Keep it', 'wp-easycart' ),
				'confirm_go'     => __( 'Delete rate', 'wp-easycart' ),
				'unsaved'        => __( 'Not saved', 'wp-easycart' ),
				'leave'          => __( 'You have tax rates that are not saved.', 'wp-easycart' ),
			),
		) );
	}
}

/* ------------------------------------------------------------------ */
/* Side effects ( classic save handlers, ported )                      */
/* ------------------------------------------------------------------ */

if ( ! function_exists( 'ecst_tax_sync_global' ) ) {
	/**
	 * Classic ec_admin_ajax_update_global_tax_rate: off deletes the tax_by_all
	 * row; on inserts or updates it with the rate. Runs after either the switch
	 * or the rate is saved, reading both from their options.
	 */
	function ecst_tax_sync_global() {
		global $wpdb;
		$enabled = (int) get_option( 'ec_option_use_global_tax' );
		$rate    = (float) get_option( 'ec_global_tax_rate' );
		$row_id  = $wpdb->get_var( 'SELECT taxrate_id FROM ec_taxrate WHERE tax_by_all = 1' );
		if ( ! $enabled ) {
			if ( $row_id ) {
				do_action( 'wpeasycart_taxrate_deleting', $row_id );
				$wpdb->query( 'DELETE FROM ec_taxrate WHERE tax_by_all = 1' );
				do_action( 'wpeasycart_taxrate_deleted', $row_id );
			}
			return;
		}
		if ( $row_id ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_taxrate SET all_rate = %f WHERE taxrate_id = %d', $rate, $row_id ) );
			do_action( 'wpeasycart_taxrate_updated', $row_id );
		} else {
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_taxrate( tax_by_all, all_rate ) VALUES( 1, %f )', $rate ) );
			do_action( 'wpeasycart_taxrate_added', $wpdb->insert_id );
		}
	}
}

if ( ! function_exists( 'ecst_tax_sync_duty' ) ) {
	/** Classic ec_admin_ajax_update_duty_tax_rate: off deletes the tax_by_duty row; on inserts or updates rate + exempt country. */
	function ecst_tax_sync_duty() {
		global $wpdb;
		$enabled = (int) get_option( 'ec_option_use_duty_tax' );
		$rate    = (float) get_option( 'ec_duty_tax_rate' );
		$exempt  = wp_easycart_admin_verification()->filter_chars( (string) get_option( 'ec_duty_exempt_country_code' ), 2 );
		$row_id  = $wpdb->get_var( 'SELECT taxrate_id FROM ec_taxrate WHERE tax_by_duty = 1' );
		if ( ! $enabled ) {
			if ( $row_id ) {
				do_action( 'wpeasycart_taxrate_deleting', $row_id );
				$wpdb->query( 'DELETE FROM ec_taxrate WHERE tax_by_duty = 1' );
				do_action( 'wpeasycart_taxrate_deleted', $row_id );
			}
			return;
		}
		if ( $row_id ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_taxrate SET duty_rate = %f, duty_exempt_country_code = %s WHERE taxrate_id = %d', $rate, $exempt, $row_id ) );
			do_action( 'wpeasycart_taxrate_updated', $row_id );
		} else {
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_taxrate( tax_by_duty, duty_rate, duty_exempt_country_code ) VALUES( 1, %f, %s )', $rate, $exempt ) );
			do_action( 'wpeasycart_taxrate_added', $wpdb->insert_id );
		}
	}
}

if ( ! function_exists( 'ecst_tax_sync_vat' ) ) {
	/**
	 * Classic ec_admin_ajax_save_vat_tax_settings ( vat_type, ec_vat_pricing_method,
	 * ec_default_vat_rate ): VAT off deletes the VAT row; on keeps one row with
	 * tax_by_vat / tax_by_single_vat from "rate varies by country", vat_rate from
	 * the default rate and vat_included / vat_added from the pricing method. The
	 * classic handler also dropped the ec_config VAT caches.
	 */
	function ecst_tax_sync_vat() {
		global $wpdb;
		/* 6.0.5: a setting never saved on this page ( VAT the setup wizard or an older version set up ) reads what the row says, so
		   changing one VAT setting no longer turns VAT off or flips prices to exclude it. */
		$row     = $wpdb->get_row( 'SELECT * FROM ec_taxrate WHERE tax_by_vat = 1 OR tax_by_single_vat = 1 LIMIT 1' );
		$setting = function ( $key, $fallback ) {
			$value = get_option( $key, null );
			return ( null === $value || false === $value ) ? $fallback : $value;
		};
		$enabled    = (int) $setting( 'ec_option_use_vat_tax', $row ? 1 : 0 );
		$by_country = (int) $setting( 'ec_vat_by_country', $row ? (int) $row->tax_by_vat : 0 );
		$included   = (int) $setting( 'ec_vat_pricing_method', $row ? (int) $row->vat_included : 0 ) ? 1 : 0;
		$rate       = (float) $setting( 'ec_default_vat_rate', $row ? (float) $row->vat_rate : 0 );
		$row_id     = $row ? $row->taxrate_id : null;
		if ( ! $enabled ) {
			if ( $row_id ) {
				do_action( 'wpeasycart_taxrate_deleting', $row_id );
				$wpdb->query( 'DELETE FROM ec_taxrate WHERE tax_by_vat = 1 OR tax_by_single_vat = 1' );
				do_action( 'wpeasycart_taxrate_deleted', $row_id );
			}
		} elseif ( $row_id ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_taxrate SET tax_by_vat = %d, tax_by_single_vat = %d, vat_rate = %f, vat_included = %d, vat_added = %d WHERE taxrate_id = %d', $by_country ? 1 : 0, $by_country ? 0 : 1, $rate, $included, $included ? 0 : 1, $row_id ) );
			do_action( 'wpeasycart_taxrate_updated', $row_id );
		} else {
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_taxrate( tax_by_vat, tax_by_single_vat, vat_rate, vat_included, vat_added ) VALUES( %d, %d, %f, %d, %d )', $by_country ? 1 : 0, $by_country ? 0 : 1, $rate, $included, $included ? 0 : 1 ) );
			do_action( 'wpeasycart_taxrate_added', $wpdb->insert_id );
		}
		wp_cache_delete( 'wpeasycart-config-vat-included' );
		wp_cache_delete( 'wpeasycart-config-vat-added' );
	}
}

if ( ! function_exists( 'ecst_tax_on_save_canada' ) ) {
	/**
	 * Classic ec_admin_update_canada_tax_display ( tax.js ): switching Canada tax
	 * on ticked every province for every role and saved the grid; switching it
	 * off unticked them all ( rates were kept ). Same effect here, server side.
	 */
	function ecst_tax_on_save_canada( $value, $old, $field ) {
		if ( (int) $value === (int) $old ) {
			return;
		}
		$options = wp_easycart_admin_tax_v2::canada_options();
		foreach ( wp_easycart_admin_tax_v2::provinces() as $province => $info ) {
			foreach ( wp_easycart_admin_tax_v2::roles() as $role ) {
				$collect_key = 'ec_option_collect_' . $province . '_tax_' . $role;
				if ( $value ) {
					$options[ $collect_key ] = 1;
					foreach ( array( 'gst', 'pst', 'hst' ) as $type ) {
						$rate_key = 'ec_option_' . $province . '_tax_' . $role . '_' . $type;
						if ( ! isset( $options[ $rate_key ] ) ) {
							$options[ $rate_key ] = $info[ $type ];
						}
					}
				} else {
					unset( $options[ $collect_key ] );
				}
			}
		}
		update_option( 'ec_option_canada_tax_options', $options );
	}
}

if ( ! function_exists( 'ecst_tax_fill_eu_rates' ) ) {
	/**
	 * Action fill_eu_rates: each EU country's standard VAT rate in Countries & Regions ( wp_easycart_vat::fill_eu() ), and VAT by
	 * country, for a store over the €10,000 distance-sales threshold or registered for the One-Stop Shop.
	 *
	 * @since 6.0.5
	 * @return array|string
	 */
	function ecst_tax_fill_eu_rates() {
		if ( ! class_exists( 'wp_easycart_vat' ) ) {
			return __( 'This needs WP EasyCart 6.0.5.', 'wp-easycart' );
		}
		$count = wp_easycart_vat::fill_eu( 'oss' );
		if ( (int) get_option( 'ec_option_use_vat_tax' ) || $GLOBALS['wpdb']->get_var( 'SELECT taxrate_id FROM ec_taxrate WHERE tax_by_vat = 1 OR tax_by_single_vat = 1' ) ) {
			update_option( 'ec_vat_by_country', 1 );
			ecst_tax_sync_vat();
		}
		update_option( 'ec_option_eu_vat_mode', 'oss' );
		return array(
			/* translators: %d: number of countries */
			'message' => sprintf( _n( 'VAT rate filled in for %d EU country.', 'VAT rates filled in for %d EU countries.', $count, 'wp-easycart' ), $count ),
			'reload'  => true,
		);
	}
}

if ( ! function_exists( 'ecst_tax_canada_current_rates' ) ) {
	/**
	 * Action canada_current_rates: saved rates a province has since changed get today's rate
	 * ( wp_easycart_admin_tax_v2::update_outdated_rates() ); the page reloads with the grid redrawn.
	 *
	 * @since 6.0.5
	 * @return array|string
	 */
	function ecst_tax_canada_current_rates() {
		$changed = wp_easycart_admin_tax_v2::update_outdated_rates();
		if ( ! $changed ) {
			return __( 'Your saved rates are already today\'s rates.', 'wp-easycart' );
		}
		return array(
			/* translators: %d: number of rates changed */
			'message' => sprintf( _n( '%d rate updated.', '%d rates updated.', $changed, 'wp-easycart' ), $changed ),
			'reload'  => true,
		);
	}
}

/* ------------------------------------------------------------------ */
/* Editors ( markup only; behavior in settings-tax-v2.js )            */
/* ------------------------------------------------------------------ */

if ( ! function_exists( 'ecst_tax_print_geo_options' ) ) {
	/** <option>s for a state ( grouped by country, value = state id ) or country ( value = iso2 ) select. */
	function ecst_tax_print_geo_options( $kind, $selected, $states, $countries ) {
		echo '<option value="">' . esc_html( 'state' === $kind ? __( 'Select a state', 'wp-easycart' ) : __( 'Select a country', 'wp-easycart' ) ) . '</option>';
		if ( 'state' === $kind ) {
			$open = null;
			foreach ( $states as $state ) {
				if ( $open !== $state->country ) {
					if ( null !== $open ) {
						echo '</optgroup>';
					}
					echo '<optgroup label="' . esc_attr( $state->country_name ) . '">';
					$open = $state->country;
				}
				echo '<option value="' . esc_attr( $state->id ) . '" data-group="' . esc_attr( $state->country ) . '"' . selected( (string) $selected, (string) $state->id, false ) . '>' . esc_html( $state->name ) . '</option>';
			}
			if ( null !== $open ) {
				echo '</optgroup>';
			}
		} else {
			foreach ( $countries as $country ) {
				echo '<option value="' . esc_attr( $country->iso2 ) . '" data-group="' . esc_attr( $country->iso2 ) . '"' . selected( (string) $selected, (string) $country->iso2, false ) . '>' . esc_html( $country->name ) . '</option>';
			}
		}
	}
}

if ( ! function_exists( 'ecst_tax_print_rate_input' ) ) {
	/** Percentage input in the engine's affixed style. */
	function ecst_tax_print_rate_input( $class, $value, $extra_attr = '' ) {
		?>
		<span class="ecst-in ectx-in">
			<input type="number" class="ecv2-input <?php echo esc_attr( $class ); ?>" value="<?php echo esc_attr( $value ); ?>" step="0.001" min="0" max="100" placeholder="0.000" <?php echo $extra_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal data-attribute strings built below, never user input. ?>/>
			<span class="ecst-affix ecst-unit">%</span>
		</span>
		<?php
	}
}

if ( ! function_exists( 'ecst_tax_print_save_button' ) ) {
	/** Inline ✓ for an editable row: enabled ( and shown ) by the JS only while the row has unsaved changes. */
	function ecst_tax_print_save_button() {
		?>
		<button type="button" class="ecv2-btn ecv2-btn-sm ectx-save" title="<?php esc_attr_e( 'Save (Enter). Esc undoes.', 'wp-easycart' ); ?>" aria-label="<?php esc_attr_e( 'Save this row', 'wp-easycart' ); ?>" disabled><span class="dashicons dashicons-yes" aria-hidden="true"></span></button>
		<?php
	}
}

if ( ! function_exists( 'ecst_tax_geo_label' ) ) {
	/** The name of the place a saved row points at, for the resting row and the delete question. @since 6.0.0 */
	function ecst_tax_geo_label( $kind, $row, $states, $countries ) {
		if ( null === $row ) {
			return '';
		}
		if ( 'state' === $kind ) {
			foreach ( $states as $state ) {
				if ( (string) $state->id === (string) $row->state_id ) {
					return $state->name;
				}
			}
			return (string) $row->state_id;
		}
		foreach ( $countries as $country ) {
			if ( (string) $country->iso2 === (string) $row->country ) {
				return $country->name;
			}
		}
		return (string) $row->country;
	}
}

if ( ! function_exists( 'ecst_tax_print_rates_row' ) ) {
	/**
	 * One row of the state / country rate table; $row null prints the hidden template row the JS clones.
	 *
	 * 6.0.0: a saved row reads as text ( place, rate ) with Edit and Delete on hover or focus. Editing swaps in the
	 * select and the rate field in the same columns, with Cancel / Save rate where the actions were; the JS
	 * ( settings-tax-v2.js ) does the swapping, so both halves are printed here.
	 */
	function ecst_tax_print_rates_row( $kind, $row, $states, $countries ) {
		$is_tpl = ( null === $row );
		$geo    = $is_tpl ? '' : ( 'state' === $kind ? $row->state_id : $row->country );
		$label  = ecst_tax_geo_label( $kind, $row, $states, $countries );
		$rate   = $is_tpl ? '' : (string) (float) $row->rate;
		?>
		<tr class="ectx-row<?php echo $is_tpl ? ' ectx-tpl' : ''; ?>" data-id="<?php echo esc_attr( $is_tpl ? '' : $row->id ); ?>" data-label="<?php echo esc_attr( $label ); ?>"<?php echo $is_tpl ? ' hidden' : ''; ?>>
			<td class="ectx-cell-geo">
				<span class="ectx-view ectx-view-geo"><?php echo esc_html( $label ); ?></span>
				<select class="ecv2-select ectx-geo ectx-edit" aria-label="<?php echo esc_attr( 'state' === $kind ? __( 'State', 'wp-easycart' ) : __( 'Country', 'wp-easycart' ) ); ?>"><?php ecst_tax_print_geo_options( $kind, $geo, $states, $countries ); ?></select>
			</td>
			<?php if ( 'state' === $kind ) : ?>
				<td class="ectx-group"><?php echo esc_html( $is_tpl ? '' : $row->country ); ?></td>
			<?php endif; ?>
			<td class="ectx-cell-rate">
				<span class="ectx-view ectx-view-rate"><?php echo esc_html( '' === $rate ? '' : number_format_i18n( (float) $rate, 3 ) ); ?><span class="ectx-view-unit">%</span></span>
				<?php ecst_tax_print_rate_input( 'ectx-rate', $rate ); ?>
			</td>
			<td class="ectx-actions">
				<span class="ecst-state"></span>
				<span class="ectx-row-actions">
					<button type="button" class="ectx-icon-btn ectx-edit-btn" title="<?php esc_attr_e( 'Edit', 'wp-easycart' ); ?>" aria-label="<?php esc_attr_e( 'Edit this rate', 'wp-easycart' ); ?>"><span class="dashicons dashicons-edit" aria-hidden="true"></span></button>
					<button type="button" class="ectx-icon-btn ectx-delete" title="<?php esc_attr_e( 'Delete', 'wp-easycart' ); ?>" aria-label="<?php esc_attr_e( 'Delete this rate', 'wp-easycart' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
				</span>
				<span class="ectx-edit-actions">
					<button type="button" class="ecv2-btn ecv2-btn-sm ectx-cancel"><?php esc_html_e( 'Cancel', 'wp-easycart' ); ?></button>
					<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary ectx-save ectx-save-text" title="<?php esc_attr_e( 'Save (Enter). Esc cancels.', 'wp-easycart' ); ?>"><?php esc_html_e( 'Save rate', 'wp-easycart' ); ?></button>
				</span>
			</td>
		</tr>
		<?php
	}
}

if ( ! function_exists( 'ecst_tax_render_rates_table' ) ) {
	/** Rates by state or by country: a V2 table with an add row, saved through ecv2_tax_rate_*. */
	function ecst_tax_render_rates_table( $kind ) {
		$states    = ( 'state' === $kind ) ? wp_easycart_admin_tax_v2::states() : array();
		$countries = ( 'state' === $kind ) ? array() : wp_easycart_admin_tax_v2::countries();
		$rows      = ( 'state' === $kind ) ? wp_easycart_admin_tax_v2::state_rates() : wp_easycart_admin_tax_v2::country_rates();
		?>
		<div class="ectx-rates" data-kind="<?php echo esc_attr( $kind ); ?>" id="ectx_rates_<?php echo esc_attr( $kind ); ?>">
			<p class="ectx-intro"><?php echo esc_html( 'state' === $kind ? __( 'One row per state or province. The rate applies when the shipping address is in that state; a state with no row is not taxed.', 'wp-easycart' ) : __( 'One row per country. The rate applies when the shipping address is in that country and no state rate matched first.', 'wp-easycart' ) ); ?></p>
			<div class="ectx-frame"<?php echo empty( $rows ) ? ' hidden' : ''; ?>>
			<table class="ecv2-table ectx-table ectx-table-<?php echo esc_attr( $kind ); ?>">
				<thead>
					<tr>
						<th><?php echo esc_html( 'state' === $kind ? __( 'State', 'wp-easycart' ) : __( 'Country', 'wp-easycart' ) ); ?></th>
						<?php if ( 'state' === $kind ) : ?><th><?php esc_html_e( 'Country', 'wp-easycart' ); ?></th><?php endif; ?>
						<th class="ectx-col-rate"><?php esc_html_e( 'Rate', 'wp-easycart' ); ?></th>
						<th class="ectx-actions"></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<?php ecst_tax_print_rates_row( $kind, $row, $states, $countries ); ?>
					<?php endforeach; ?>
					<?php ecst_tax_print_rates_row( $kind, null, $states, $countries ); ?>
					<?php /* 6.0.0: adding happens in the table, in the same columns as the rows above it. */ ?>
					<tr class="ectx-addrow" hidden>
						<td class="ectx-cell-geo"><select class="ecv2-select ectx-add-geo" aria-label="<?php echo esc_attr( 'state' === $kind ? __( 'State', 'wp-easycart' ) : __( 'Country', 'wp-easycart' ) ); ?>"><?php ecst_tax_print_geo_options( $kind, '', $states, $countries ); ?></select></td>
						<?php if ( 'state' === $kind ) : ?><td class="ectx-group"></td><?php endif; ?>
						<td class="ectx-cell-rate"><?php ecst_tax_print_rate_input( 'ectx-add-rate', '' ); ?></td>
						<td class="ectx-actions">
							<span class="ecst-state"></span>
							<span class="ectx-edit-actions">
								<button type="button" class="ecv2-btn ecv2-btn-sm ectx-add-cancel"><?php esc_html_e( 'Cancel', 'wp-easycart' ); ?></button>
								<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary ectx-add-btn"><?php esc_html_e( 'Add rate', 'wp-easycart' ); ?></button>
							</span>
						</td>
					</tr>
					<tr class="ectx-addopen-row">
						<td colspan="<?php echo ( 'state' === $kind ) ? 4 : 3; ?>">
							<button type="button" class="ectx-addopen">
								<span class="ectx-addopen-ic"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span></span>
								<?php echo esc_html( 'state' === $kind ? __( 'Add a state rate', 'wp-easycart' ) : __( 'Add a country rate', 'wp-easycart' ) ); ?>
							</button>
						</td>
					</tr>
				</tbody>
				</table>
			</div>
			<div class="ectx-empty"<?php echo empty( $rows ) ? '' : ' hidden'; ?>>
				<span class="ectx-empty-ic"><span class="dashicons <?php echo esc_attr( 'state' === $kind ? 'dashicons-location' : 'dashicons-admin-site' ); ?>" aria-hidden="true"></span></span>
				<b><?php echo esc_html( 'state' === $kind ? __( 'No state rates yet', 'wp-easycart' ) : __( 'No country rates yet', 'wp-easycart' ) ); ?></b>
				<span><?php echo esc_html( 'state' === $kind ? __( 'Add one for each state or province you collect tax in. A state with no row is not taxed.', 'wp-easycart' ) : __( 'Add one for each country you collect tax in. State rates are checked first, then these.', 'wp-easycart' ) ); ?></span>
				<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary ectx-empty-add"><?php echo esc_html( 'state' === $kind ? __( 'Add a state rate', 'wp-easycart' ) : __( 'Add a country rate', 'wp-easycart' ) ); ?></button>
			</div>
		</div>
		<?php
	}
}

if ( ! function_exists( 'ecst_tax_render_state_rates' ) ) {
	function ecst_tax_render_state_rates() {
		ecst_tax_render_rates_table( 'state' );
	}
}

if ( ! function_exists( 'ecst_tax_render_country_rates' ) ) {
	function ecst_tax_render_country_rates() {
		ecst_tax_render_rates_table( 'country' );
	}
}

if ( ! function_exists( 'ecst_tax_print_toggle' ) ) {
	/** The engine's toggle look, opted out of its row autosave ( no .ecst-input ). */
	function ecst_tax_print_toggle( $class, $on, $label, $extra_attr = '' ) {
		?>
		<label class="ecst-toggle ectx-toggle<?php echo $on ? ' is-on' : ''; ?>">
			<input type="checkbox" class="<?php echo esc_attr( $class ); ?>" value="1" aria-label="<?php echo esc_attr( $label ); ?>"<?php checked( $on ); ?> <?php echo $extra_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal data-attribute strings built below, never user input. ?>/>
			<span class="ecst-toggle-track"><span class="ecst-toggle-knob"></span></span>
		</label>
		<?php
	}
}

if ( ! function_exists( 'ecst_tax_print_vat_country_row' ) ) {
	function ecst_tax_print_vat_country_row( $row ) {
		$is_tpl = ( null === $row );
		?>
		<tr class="ectx-row<?php echo $is_tpl ? ' ectx-tpl' : ''; ?>" data-id="<?php echo esc_attr( $is_tpl ? '' : $row->id ); ?>"<?php echo $is_tpl ? ' hidden' : ''; ?>>
			<td><span class="ectx-geo-name"><?php echo esc_html( $is_tpl ? '' : $row->name ); ?></span></td>
			<td><?php ecst_tax_print_rate_input( 'ectx-rate', $is_tpl ? '' : (string) (float) $row->rate ); ?></td>
			<td class="ectx-toggle-cell" data-label="<?php esc_attr_e( 'Apply to business', 'wp-easycart' ); ?>"><?php ecst_tax_print_toggle( 'ectx-b2b', ( ! $is_tpl && $row->b2b ), __( 'Apply to VAT-registered businesses', 'wp-easycart' ) ); ?></td>
			<td class="ectx-actions"><span class="ecst-state"></span><?php ecst_tax_print_save_button(); ?><button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm ectx-delete" title="<?php esc_attr_e( 'Delete', 'wp-easycart' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button></td>
		</tr>
		<?php
	}
}

if ( ! function_exists( 'ecst_tax_render_vat_country_rates' ) ) {
	/** VAT rate per country ( ec_country ), shown while VAT is on and varies by country. Saved through ecv2_tax_vat_country_*. */
	function ecst_tax_render_vat_country_rates() {
		$rows      = wp_easycart_admin_tax_v2::vat_country_rates();
		$countries = wp_easycart_admin_tax_v2::countries();
		$show      = (int) get_option( 'ec_option_use_vat_tax' ) && (int) get_option( 'ec_vat_by_country' );
		?>
		<div class="ectx-rates" data-kind="vat" id="ectx_vat_countries"<?php echo $show ? '' : ' hidden'; ?>>
			<p class="ectx-intro"><?php esc_html_e( 'Rate per country, used once the shopper enters their country at checkout. Countries not listed are not charged VAT. "Apply to business" charges the country rate to VAT-registered businesses too, instead of the business rate; businesses in your own country always pay your usual VAT.', 'wp-easycart' ); ?></p>
			<div class="ectx-frame"<?php echo empty( $rows ) ? ' hidden' : ''; ?>>
			<table class="ecv2-table ectx-table ectx-table-vat">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Country', 'wp-easycart' ); ?></th>
						<th class="ectx-col-rate"><?php esc_html_e( 'Rate', 'wp-easycart' ); ?></th>
						<th class="ectx-col-toggle"><?php esc_html_e( 'Apply to business', 'wp-easycart' ); ?></th>
						<th class="ectx-actions"></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<?php ecst_tax_print_vat_country_row( $row ); ?>
					<?php endforeach; ?>
					<?php ecst_tax_print_vat_country_row( null ); ?>
				</tbody>
			</table>
			</div>
			<p class="ectx-empty"<?php echo empty( $rows ) ? '' : ' hidden'; ?>><?php esc_html_e( 'No country rates yet. Add the first one below.', 'wp-easycart' ); ?></p>
			<div class="ectx-add">
				<select class="ecv2-select ectx-add-geo" aria-label="<?php esc_attr_e( 'Country', 'wp-easycart' ); ?>">
					<option value=""><?php esc_html_e( 'Select a country', 'wp-easycart' ); ?></option>
					<?php foreach ( $countries as $country ) : ?>
						<option value="<?php echo esc_attr( $country->id ); ?>"><?php echo esc_html( $country->name ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php ecst_tax_print_rate_input( 'ectx-add-rate', '' ); ?>
				<button type="button" class="ecv2-btn ecv2-btn-sm ectx-add-btn"><?php esc_html_e( 'Add rate', 'wp-easycart' ); ?></button>
				<span class="ecst-state"></span>
			</div>
		</div>
		<?php
	}
}

if ( ! function_exists( 'ecst_tax_render_canada_grid' ) ) {
	/**
	 * Canada province × role grid ( ec_option_canada_tax_options ): one table per
	 * customer role, switched with a role select; every cell saves on change
	 * through ecv2_tax_canada_update. Follows the declared enable toggle.
	 */
	function ecst_tax_render_canada_grid() {
		$enabled   = (int) get_option( 'ec_option_enable_easy_canada_tax' );
		$options   = wp_easycart_admin_tax_v2::canada_options();
		$provinces = wp_easycart_admin_tax_v2::provinces();
		$roles     = wp_easycart_admin_tax_v2::roles();
		$types     = array( 'gst' => __( 'GST', 'wp-easycart' ), 'pst' => __( 'PST', 'wp-easycart' ), 'hst' => __( 'HST', 'wp-easycart' ) );
		/* 6.0.5: provinces collected in at a rate the province has since changed ( saved by an older WP EasyCart ). */
		$outdated  = array();
		foreach ( wp_easycart_admin_tax_v2::outdated_rates( $options ) as $cell ) {
			if ( $cell['collect'] ) {
				/* translators: 1: province, 2: tax ( HST, PST ), 3: the saved percent, 4: today's percent */
				$outdated[ $cell['province'] . '_' . $cell['type'] ] = sprintf( __( '%1$s %2$s %3$s%% ( now %4$s%% )', 'wp-easycart' ), $provinces[ $cell['province'] ]['name'], $types[ $cell['type'] ], $cell['from'], $cell['to'] );
			}
		}
		?>
		<div class="ectx-canada" id="ectx_canada"<?php echo $enabled ? '' : ' hidden'; ?>>
			<?php if ( $outdated ) : ?>
				<div class="ecst-action ectx-canada-old">
					<div class="ecst-action-text">
						<b><?php esc_html_e( 'Some provinces have changed their rates', 'wp-easycart' ); ?></b>
						<span><?php echo esc_html( implode( ' · ', $outdated ) ); ?></span>
						<span><?php esc_html_e( 'Checkout charges the rates saved here until you change them.', 'wp-easycart' ); ?></span>
					</div>
					<button type="button" class="ecv2-btn ecv2-btn-primary" data-action="canada_current_rates" data-sec="canada" data-confirm-title="<?php esc_attr_e( 'Use today\'s rates?', 'wp-easycart' ); ?>" data-confirm="<?php esc_attr_e( 'Checkout charges the new rates from now on, for every customer role. Rates you set yourself are kept.', 'wp-easycart' ); ?>" data-confirm-ok="<?php esc_attr_e( 'Use today\'s rates', 'wp-easycart' ); ?>"><?php esc_html_e( 'Use today\'s rates', 'wp-easycart' ); ?></button>
				</div>
			<?php endif; ?>
			<div class="ectx-canada-bar">
				<label for="ectx_canada_role"><?php esc_html_e( 'Customer role', 'wp-easycart' ); ?></label>
				<select id="ectx_canada_role" class="ecv2-select ectx-role">
					<?php foreach ( $roles as $role ) : ?>
						<option value="<?php echo esc_attr( $role ); ?>"><?php echo esc_html( $role ); ?></option>
					<?php endforeach; ?>
				</select>
				<span class="ectx-hint"><?php esc_html_e( 'Tick the provinces you collect in for this role and set their rates in percent. Ticks save straight away; rate changes save with the ✓ button or Enter.', 'wp-easycart' ); ?> <?php esc_html_e( 'Quebec: enter the QST ( 9.975% ) in the PST column. Shoppers, emails and orders see it named QST ( TVQ in French ), and it is charged on the price before GST, as Revenu Québec requires.', 'wp-easycart' ); ?></span>
			</div>
			<?php foreach ( $roles as $i => $role ) : ?>
				<div class="ectx-frame ectx-canada-frame" data-role="<?php echo esc_attr( $role ); ?>"<?php echo 0 === $i ? '' : ' hidden'; ?>>
				<table class="ecv2-table ectx-table ectx-canada-table" data-role="<?php echo esc_attr( $role ); ?>">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Province', 'wp-easycart' ); ?></th>
							<th class="ectx-col-toggle"><?php esc_html_e( 'Collect', 'wp-easycart' ); ?></th>
							<?php foreach ( $types as $label ) : ?><th class="ectx-col-rate"><?php echo esc_html( $label ); ?></th><?php endforeach; ?>
							<th class="ectx-actions"></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $provinces as $province => $info ) : ?>
							<?php $collect = isset( $options[ 'ec_option_collect_' . $province . '_tax_' . $role ] ); ?>
							<tr class="ectx-row<?php echo $collect ? '' : ' is-off'; ?>" data-province="<?php echo esc_attr( $province ); ?>">
								<td class="ectx-prov"><?php echo esc_html( $info['name'] ); ?></td>
								<td class="ectx-collect-cell" data-label="<?php esc_attr_e( 'Collect', 'wp-easycart' ); ?>"><?php ecst_tax_print_toggle( 'ectx-collect', $collect, $info['name'] ); ?></td>
								<?php foreach ( $types as $type => $label ) : ?>
									<?php
									$rate_key = 'ec_option_' . $province . '_tax_' . $role . '_' . $type;
									$stored   = isset( $options[ $rate_key ] ) ? (float) $options[ $rate_key ] : (float) $info[ $type ];
									$percent  = round( ( $stored < 1 ) ? $stored * 100 : $stored, 3 ); // stored as a fraction; the classic grid showed whole numbers as-is.
									?>
									<td class="ectx-rate-cell" data-label="<?php echo esc_attr( $label ); ?>"><?php ecst_tax_print_rate_input( 'ectx-crate', (string) $percent, 'data-field="' . esc_attr( $type ) . '" aria-label="' . esc_attr( $info['name'] . ' ' . $label ) . '"' ); ?></td>
								<?php endforeach; ?>
								<td class="ectx-actions"><span class="ecst-state"></span><?php ecst_tax_print_save_button(); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}
}

if ( ! function_exists( 'ecst_tax_service_state' ) ) {
	/**
	 * 'on' | 'incomplete' | 'off' for an automated tax service ( taxcloud, taxjar ), from its saved settings.
	 *
	 * @since 6.0.2
	 * @param string $service Service key.
	 * @return string
	 */
	function ecst_tax_service_state( $service ) {
		if ( ! function_exists( 'get_option' ) ) {
			return 'off';
		}
		$state = 'off';
		if ( 'taxcloud' === $service ) {
			$id    = trim( (string) get_option( 'ec_option_tax_cloud_api_id' ) );
			$key   = trim( (string) get_option( 'ec_option_tax_cloud_api_key' ) );
			$state = ( '' !== $id && '' !== $key ) ? 'on' : ( ( '' !== $id || '' !== $key ) ? 'incomplete' : 'off' );
		} elseif ( 'taxjar' === $service && get_option( 'ec_option_tax_jar_enable' ) ) {
			$token = trim( (string) get_option( get_option( 'ec_option_tax_jar_sandbox' ) ? 'ec_option_tax_jar_sandbox_token' : 'ec_option_tax_jar_live_token' ) );
			$state = '' !== $token ? 'on' : 'incomplete';
		}
		/* 6.0.2: one service calculates tax ( Tax service in use ); a service that is set up but not the one in use waits. */
		if ( 'on' === $state && class_exists( 'wp_easycart_tax_providers' ) && method_exists( 'wp_easycart_tax_providers', 'active_id' ) && wp_easycart_tax_providers::active_id() !== $service ) {
			$state = 'standby';
		}
		return $state;
	}
}

if ( ! function_exists( 'ecst_tax_test_vatlayer' ) ) {
	/**
	 * Taxes › VAT › Test Vatlayer ( 6.0.2 ).
	 *
	 * @param array  $action Action.
	 * @param array  $page   Page.
	 * @param string $input  VAT number typed beside the button.
	 * @return array|WP_Error
	 */
	function ecst_tax_test_vatlayer( $action, $page, $input = '' ) {
		if ( ! class_exists( 'wp_easycart_vatlayer' ) ) {
			return new WP_Error( 'vatlayer', __( 'This check is not available.', 'wp-easycart' ) );
		}
		return wp_easycart_vatlayer::test( $input );
	}
}

if ( ! function_exists( 'ecst_tax_check_vat_number' ) ) {
	/**
	 * Action vat_number_check: one number checked as checkout checks it ( wp_easycart_vat::number_status(); a GB number asks HMRC
	 * again, through WP EasyCart Connect, and names the business ).
	 *
	 * @since 6.0.5
	 * @param array  $action Action declaration.
	 * @param array  $page   Page declaration.
	 * @param string $input  The number typed.
	 * @return string|WP_Error
	 */
	function ecst_tax_check_vat_number( $action, $page, $input = '' ) {
		if ( ! class_exists( 'wp_easycart_vat' ) ) {
			return new WP_Error( 'vat', __( 'This check is not available.', 'wp-easycart' ) );
		}
		$number  = wp_easycart_vat::clean( $input );
		$country = wp_easycart_vat::number_country( $number );
		if ( '' === $number ) {
			return new WP_Error( 'vat', __( 'Type a VAT number with its country code, such as GB123456789.', 'wp-easycart' ) );
		}
		if ( '' === $country ) {
			return new WP_Error( 'vat', __( 'Start the number with its country code, such as GB or DE.', 'wp-easycart' ) );
		}
		if ( 'GB' === $country ) {
			$check = wp_easycart_vat::hmrc_check( $number, true );
			if ( 'valid' === $check['status'] ) {
				/* translators: 1: VAT number, 2: business name, 3: address */
				return sprintf( __( 'HMRC: %1$s is registered to %2$s ( %3$s ).', 'wp-easycart' ), $number, '' !== $check['name'] ? $check['name'] : __( 'a business', 'wp-easycart' ), '' !== $check['address'] ? $check['address'] : __( 'no address given', 'wp-easycart' ) );
			}
			if ( 'invalid' === $check['status'] ) {
				/* translators: %s: VAT number */
				return new WP_Error( 'vat', sprintf( __( 'HMRC: %s is not a registered UK VAT number.', 'wp-easycart' ), $number ) );
			}
			$reasons = array(
				'missing'          => __( 'the UK check is not available yet', 'wp-easycart' ),
				'not_set_up'       => __( 'the UK check is not available yet', 'wp-easycart' ),
				'rate_limited'     => __( 'too many checks right now; try again shortly', 'wp-easycart' ),
				'hmrc_unavailable' => __( 'HMRC did not answer; try again shortly', 'wp-easycart' ),
				'unreachable'      => __( 'WP EasyCart Connect could not be reached from this server', 'wp-easycart' ),
			);
			/* translators: 1: VAT number, 2: why */
			return new WP_Error( 'vat', sprintf( __( 'Could not check %1$s: %2$s. Until it can be checked, the business pays VAT.', 'wp-easycart' ), $number, isset( $reasons[ $check['reason'] ] ) ? $reasons[ $check['reason'] ] : __( 'no answer', 'wp-easycart' ) ) );
		}
		if ( ! wp_easycart_vat::in_eu( $country ) && 'XI' !== $country ) {
			/* translators: %s: country code */
			return new WP_Error( 'vat', sprintf( __( 'Numbers from %s are not checked: only EU, Northern Ireland ( XI ) and UK ( GB ) numbers are.', 'wp-easycart' ), $country ) );
		}
		delete_transient( 'wpec_vies_' . md5( $number ) );
		$status = wp_easycart_vat::number_status( $number );
		if ( 'valid' === $status ) {
			/* translators: %s: VAT number */
			return sprintf( __( 'VIES: %s is a valid VAT number.', 'wp-easycart' ), $number );
		}
		if ( 'invalid' === $status ) {
			/* translators: %s: VAT number */
			return new WP_Error( 'vat', sprintf( __( 'VIES: %s is not a valid VAT number.', 'wp-easycart' ), $number ) );
		}
		/* translators: %s: VAT number */
		return new WP_Error( 'vat', sprintf( __( 'VIES did not answer for %s; try again shortly. Until it can be checked, the business pays VAT.', 'wp-easycart' ), $number ) );
	}
}

if ( ! function_exists( 'ecst_tax_render_service_heading' ) ) {
	/**
	 * 6.0.2: an automated service's row ( the same row as AvaTax's ): name, what it does, whether it is on, and Edit, which
	 * opens the service's settings in a drawer ( the rows declared with 'drawer' => <service> ).
	 *
	 * @param array $field Field declaration ( label, desc, service ).
	 */
	function ecst_tax_render_service_heading( $field ) {
		$service = isset( $field['service'] ) ? sanitize_key( (string) $field['service'] ) : '';
		$marks   = array(
			'taxcloud' => array( 'TC', '#0b6fb7' ),
			'taxjar'   => array( 'TJ', '#e2543b' ),
		);
		$mark    = isset( $marks[ $service ] ) ? $marks[ $service ] : array( strtoupper( substr( (string) $field['label'], 0, 2 ) ), '#6b7280' );
		$state   = ecst_tax_service_state( $service );
		$chips   = array(
			'on'         => array( 'ecv2-chip-green', __( 'On', 'wp-easycart' ), __( 'Calculating tax at checkout.', 'wp-easycart' ) ),
			'incomplete' => array( 'ecv2-chip-amber', __( 'Not finished', 'wp-easycart' ), __( 'Some details are missing, so it is not calculating tax yet.', 'wp-easycart' ) ),
			'standby'    => array( 'ecv2-chip-gray', __( 'Not in use', 'wp-easycart' ), __( 'Set up, but another tax service is in use ( Tax service in use, above ).', 'wp-easycart' ) ),
			'off'        => array( 'ecv2-chip-gray', __( 'Off', 'wp-easycart' ), (string) $field['desc'] ),
		);
		$chip    = $chips[ $state ];
		$texts   = array(
			'chips'  => $chips,
			'edit'   => __( 'Edit', 'wp-easycart' ),
			'set_up' => __( 'Set up', 'wp-easycart' ),
		);
		echo '<div class="ecext-slot ectx-svc" data-service="' . esc_attr( $service ) . '" data-state="' . esc_attr( $state ) . '" data-texts="' . esc_attr( wp_json_encode( $texts ) ) . '"><div class="ecext-row">';
		echo '<span class="ecext-logo" style="background:' . esc_attr( $mark[1] ) . ';" aria-hidden="true">' . esc_html( $mark[0] ) . '</span>';
		echo '<div class="ecext-row-text"><b>' . esc_html( $field['label'] ) . ' <span class="ecv2-chip ' . esc_attr( $chip[0] ) . ' ectx-svc-chip">' . esc_html( $chip[1] ) . '</span></b><span class="ectx-svc-line">' . esc_html( $chip[2] ) . '</span></div>';
		echo '<div class="ecext-row-actions"><button type="button" class="ecv2-btn ecv2-btn-sm" data-ecst-drawer-open="' . esc_attr( $service ) . '">' . esc_html( 'off' === $state ? __( 'Set up', 'wp-easycart' ) : __( 'Edit', 'wp-easycart' ) ) . '</button></div>';
		echo '</div></div>';
	}
}

/* ------------------------------------------------------------------ */
/* Declaration                                                         */
/* ------------------------------------------------------------------ */

$ecst_tax_global = ecst_tax_rate_row( 'global' );
$ecst_tax_duty   = ecst_tax_rate_row( 'duty' );
$ecst_tax_vat    = ecst_tax_rate_row( 'vat' );

$ecst_tax_taxjar_countries = array( 'US', 'CA', 'AU', 'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'GB' );

if ( ! function_exists( 'ecst_tax_sanitize_class_countries' ) ) {
	/**
	 * A tax class's rates by country ( 6.0.5 ): "DE=7,FR=5.5", two-letter codes in capitals, rates from 0 to 100, each country once.
	 *
	 * @param mixed $value Posted.
	 * @return string
	 */
	function ecst_tax_sanitize_class_countries( $value ) {
		$out   = array();
		$pairs = array();
		foreach ( explode( ',', (string) $value ) as $token ) {
			if ( false !== strpos( $token, '=' ) ) {
				$pairs[] = $token;
			} elseif ( $pairs && 1 === preg_match( '/^\s*\d+\s*$/', $token ) ) {
				$pairs[ count( $pairs ) - 1 ] .= '.' . trim( $token ); /* a decimal comma typed in the rate ( 5,5 ) */
			}
		}
		foreach ( $pairs as $pair ) {
			$parts = explode( '=', $pair, 2 );
			if ( 2 !== count( $parts ) ) {
				continue;
			}
			$code = strtoupper( trim( $parts[0] ) );
			$rate = str_replace( ',', '.', trim( $parts[1] ) );
			if ( 1 === preg_match( '/^[A-Z]{2}$/', $code ) && is_numeric( $rate ) && (float) $rate >= 0 && (float) $rate <= 100 && ! isset( $out[ $code ] ) ) {
				$out[ $code ] = $code . '=' . rtrim( rtrim( number_format( (float) $rate, 3, '.', '' ), '0' ), '.' );
			}
		}
		return implode( ',', $out );
	}
}

if ( ! function_exists( 'ecst_tax_sections_used' ) ) {
	/**
	 * Which tax sections the store uses ( 6.0.5 ): a rate, a switch or a service set in them. A used section is never folded.
	 *
	 * @return array section => bool.
	 */
	function ecst_tax_sections_used() {
		$used = array(
			'collect'   => true,
			'vat'       => (bool) ecst_tax_rate_row( 'vat' ),
			'duty'      => (bool) ecst_tax_rate_row( 'duty' ),
			'canada'    => function_exists( 'get_option' ) && (bool) get_option( 'ec_option_enable_easy_canada_tax' ),
			'state'     => false,
			'country'   => false,
			'automated' => false,
		);
		if ( ecst_tax_db() ) {
			global $wpdb;
			$used['state']   = 0 < (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_taxrate WHERE tax_by_state = 1' );
			$used['country'] = 0 < (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_taxrate WHERE tax_by_country = 1' );
		}
		if ( function_exists( 'get_option' ) ) {
			$provider          = (string) get_option( 'ec_option_tax_provider', '' );
			$used['automated'] = ( '' !== trim( (string) get_option( 'ec_option_tax_cloud_api_id', '' ) ) && '' !== trim( (string) get_option( 'ec_option_tax_cloud_api_key', '' ) ) )
				|| (bool) get_option( 'ec_option_tax_jar_enable' )
				|| ( '' !== $provider && 'none' !== $provider );
		}
		if ( ! $used['automated'] && class_exists( 'wp_easycart_tax_providers' ) && method_exists( 'wp_easycart_tax_providers', 'active_id' ) ) {
			$used['automated'] = '' !== (string) wp_easycart_tax_providers::active_id();
		}
		return $used;
	}
}

if ( ! function_exists( 'ecst_tax_rename_gst' ) ) {
	/**
	 * The VAT section's words with GST for VAT ( a GST store, wp_easycart_vat::name() ): titles, hints, labels, descriptions, buttons
	 * and choice labels; never the tax name's own choices, keywords or legacy labels.
	 *
	 * @param array $node Section, field, action or a list of them.
	 * @return array
	 */
	function ecst_tax_rename_gst( $node ) {
		foreach ( $node as $key => $value ) {
			if ( 'ec_option_vat_name' === $key || 'keywords' === $key || 'legacy' === $key ) {
				continue;
			}
			if ( is_string( $value ) && in_array( $key, array( 'title', 'hint', 'label', 'desc', 'button', 'confirm', 'confirm_title', 'confirm_button', 'placeholder' ), true ) ) {
				$node[ $key ] = wp_easycart_vat::rename( $value );
			} elseif ( is_array( $value ) && 'options' === $key ) {
				foreach ( $value as $option_value => $option_label ) {
					if ( is_string( $option_label ) ) {
						$node[ $key ][ $option_value ] = wp_easycart_vat::rename( $option_label );
					}
				}
			} elseif ( is_array( $value ) ) {
				$node[ $key ] = ecst_tax_rename_gst( $value );
			}
		}
		if ( isset( $node['keywords'] ) && is_array( $node['keywords'] ) ) {
			$node['keywords'][] = 'gst';
		}
		return $node;
	}
}

if ( ! function_exists( 'ecst_tax_arrange' ) ) {
	/**
	 * The store's own tax system first ( 6.0.5, admin review M5 ): a US store leads with rates by state and tax services, a Canadian
	 * store with provincial tax, every other store with VAT ( GST where it is called so ); sections the store does not use fold under
	 * "Other tax systems" ( the engine's 'fold' ). A section with a rate, a switch or a service set is never folded. Without a store
	 * country nothing moves.
	 *
	 * @param array $page Declaration.
	 * @return array
	 */
	function ecst_tax_arrange( $page ) {
		$sections = $page['sections'];
		if ( isset( $sections['vat'] ) && class_exists( 'wp_easycart_vat' ) && method_exists( 'wp_easycart_vat', 'name' ) && 'GST' === wp_easycart_vat::name() ) {
			$sections['vat'] = ecst_tax_rename_gst( $sections['vat'] );
		}
		$country = ( class_exists( 'wp_easycart_carriers' ) && method_exists( 'wp_easycart_carriers', 'store_country' ) ) ? strtoupper( (string) wp_easycart_carriers::store_country() ) : '';
		if ( '' === $country ) {
			$page['sections'] = $sections;
			return $page;
		}
		if ( 'US' === $country ) {
			$lead = array( 'setup', 'collect', 'state', 'automated' );
		} elseif ( 'CA' === $country ) {
			$lead = array( 'setup', 'collect', 'canada' );
		} else {
			$lead = array( 'setup', 'collect', 'vat' );
		}
		$used    = ecst_tax_sections_used();
		$ordered = array();
		foreach ( $lead as $key ) {
			if ( isset( $sections[ $key ] ) ) {
				$ordered[ $key ] = $sections[ $key ];
			}
		}
		foreach ( $sections as $key => $section ) {
			if ( isset( $ordered[ $key ] ) ) {
				continue;
			}
			if ( empty( $used[ $key ] ) ) {
				$section['fold'] = true;
			}
			$ordered[ $key ] = $section;
		}
		$page['sections']   = $ordered;
		$page['fold_title'] = __( 'Other tax systems', 'wp-easycart' );
		$page['fold_hint']  = __( 'Tax rules your store does not use yet, such as other countries\' systems and duty', 'wp-easycart' );
		return $page;
	}
}

$ecst_tax_page = array(
	'slug'        => 'tax',
	'title'       => __( 'Taxes', 'wp-easycart' ),
	'description' => __( 'What tax you collect and where: a flat rate, rates by state or country, VAT, Canadian GST/PST/HST, duty, or an automated service.', 'wp-easycart' ),
	'group'       => 'payments-taxes',
	'order'       => 20,
	'icon'        => 'media-spreadsheet',
	'docs'        => array( 'settings', 'taxes', 'global-tax-setup' ),
	'legacy'      => array( 'tax' ),
	'upsell'      => 'default',
	'enqueue'     => 'ecst_tax_enqueue',
	'sections'    => array(

		'collect' => array(
			'title'  => __( 'Where you collect', 'wp-easycart' ),
			'hint'   => __( 'The base rules that apply to every order', 'wp-easycart' ),
			'fields' => array(
				'ec_option_use_global_tax' => array(
					'type'     => 'toggle',
					'label'    => __( 'Flat rate on every order', 'wp-easycart' ),
					'desc'     => __( 'One rate on every taxable order, whatever the destination. Use rates by state or country instead when tax depends on where you ship.', 'wp-easycart' ),
					'default'  => $ecst_tax_global ? 1 : 0,
					'on_save'  => 'ecst_tax_sync_global',
					'keywords' => array( 'global', 'sales tax', 'everywhere' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Setup Global Tax Rate', 'label' => 'Enable Global Tax' ),
				),
				'ec_global_tax_rate' => array(
					'type'     => 'number',
					'label'    => __( 'Flat tax rate', 'wp-easycart' ),
					'desc'     => __( 'Percentage charged on the taxable subtotal of every order.', 'wp-easycart' ),
					'default'  => $ecst_tax_global ? (string) $ecst_tax_global->all_rate : '0',
					'unit'     => '%',
					'min'      => 0,
					'max'      => 100,
					'step'     => 0.001,
					'parent'   => 'ec_option_use_global_tax',
					'on_save'  => 'ecst_tax_sync_global',
					'keywords' => array( 'global', 'percent', 'sales tax' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Setup Global Tax Rate', 'label' => 'Tax Rate' ),
				),
				'ec_option_collect_tax_on_shipping' => array(
					'type'     => 'toggle',
					'label'    => __( 'Charge tax on shipping', 'wp-easycart' ),
					'desc'     => __( 'Adds the shipping charge to the amount your flat, state, country and Canadian rates apply to. Does not apply to TaxCloud.', 'wp-easycart' ),
					'keywords' => array( 'shipping', 'taxable', 'freight' ),
					'legacy'   => array( 'page' => 'shipping-settings', 'section' => 'Basic Shipping Options', 'label' => 'Tax Shipping' ),
				),
			),
		),

		'state' => array(
			'title'  => __( 'Rates by state', 'wp-easycart' ),
			'hint'   => __( 'A rate for each state or province you collect in', 'wp-easycart' ),
			'fields' => array(),
			'render' => 'ecst_tax_render_state_rates',
		),

		'country' => array(
			'title'  => __( 'Rates by country', 'wp-easycart' ),
			'hint'   => __( 'A rate for each country you collect in', 'wp-easycart' ),
			'fields' => array(),
			'render' => 'ecst_tax_render_country_rates',
		),

		'vat' => array(
			'title'   => __( 'VAT', 'wp-easycart' ),
			'hint'    => __( 'Value added tax, one rate or a rate per country', 'wp-easycart' ),
			'fields'  => array(
				'ec_option_use_vat_tax' => array(
					'type'     => 'toggle',
					'label'    => __( 'Charge VAT', 'wp-easycart' ),
					'desc'     => __( 'Adds VAT to orders. Choose below whether one rate applies everywhere or each country has its own.', 'wp-easycart' ),
					'default'  => $ecst_tax_vat ? 1 : 0,
					'on_save'  => 'ecst_tax_sync_vat',
					'keywords' => array( 'vat', 'value added', 'eu', 'europe' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Setup VAT Options', 'label' => 'Enable VAT' ),
				),
				/* 6.0.5: what the tax is called ( wp_easycart_vat::name() ): the admin, the checkout, receipts and invoices follow it. */
				'ec_option_vat_name' => array(
					'type'     => 'select',
					'label'    => __( 'Tax name', 'wp-easycart' ),
					'desc'     => __( 'What the tax is called in your admin, at checkout, on receipts and on invoices.', 'wp-easycart' ),
					'default'  => '',
					'options'  => array(
						''    => __( 'Automatic: GST in Australia, New Zealand, Singapore, Malaysia and India, VAT elsewhere', 'wp-easycart' ),
						'VAT' => __( 'VAT', 'wp-easycart' ),
						'GST' => __( 'GST', 'wp-easycart' ),
					),
					'parent'   => 'ec_option_use_vat_tax',
					'keywords' => array( 'gst', 'vat', 'tax name', 'australia', 'new zealand', 'tax invoice' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Setup VAT Options', 'label' => 'Tax name ( 6.0.5 )' ),
				),
				'ec_vat_by_country' => array(
					'type'     => 'toggle',
					'label'    => __( 'Rate varies by country', 'wp-easycart' ),
					'desc'     => __( 'Uses the country rates in the table below once the shopper enters their address. Off charges the default rate everywhere.', 'wp-easycart' ),
					'default'  => ( $ecst_tax_vat && $ecst_tax_vat->tax_by_vat ) ? 1 : 0,
					'parent'   => 'ec_option_use_vat_tax',
					'on_save'  => 'ecst_tax_sync_vat',
					'keywords' => array( 'vat', 'country', 'per country' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Setup VAT Options', 'label' => 'VAT by Country' ),
				),
				'ec_default_vat_rate' => array(
					'type'     => 'number',
					'label'    => __( 'Default VAT rate', 'wp-easycart' ),
					'desc'     => __( 'Charged before the shopper’s country is known, and everywhere when the rate does not vary by country.', 'wp-easycart' ),
					'default'  => $ecst_tax_vat ? (string) $ecst_tax_vat->vat_rate : '0',
					'unit'     => '%',
					'min'      => 0,
					'max'      => 100,
					'step'     => 0.001,
					'parent'   => 'ec_option_use_vat_tax',
					'on_save'  => 'ecst_tax_sync_vat',
					'keywords' => array( 'vat', 'percent', 'global vat' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Setup VAT Options', 'label' => 'Default Rate' ),
				),
				'ec_vat_pricing_method' => array(
					'type'     => 'toggle',
					'label'    => __( 'Prices include VAT', 'wp-easycart' ),
					'desc'     => __( 'Product prices are shown VAT-inclusive and the VAT portion is broken out at checkout. Off adds VAT on top at checkout.', 'wp-easycart' ),
					'default'  => ( $ecst_tax_vat && $ecst_tax_vat->vat_included ) ? 1 : 0,
					'parent'   => 'ec_option_use_vat_tax',
					'on_save'  => 'ecst_tax_sync_vat',
					'keywords' => array( 'vat', 'inclusive', 'included', 'gross' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Setup VAT Options', 'label' => 'Include in Price' ),
				),
				'ec_option_no_vat_on_shipping' => array(
					'type'     => 'toggle',
					'label'    => __( 'Exempt shipping from VAT', 'wp-easycart' ),
					'desc'     => __( 'Leaves the shipping charge out of the VAT total. Off charges VAT on shipping too.', 'wp-easycart' ),
					'parent'   => 'ec_option_use_vat_tax',
					'keywords' => array( 'vat', 'shipping', 'exempt' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Setup VAT Options', 'label' => 'VAT on Shipping', 'note' => 'classic toggle showed the inverse; the stored value is unchanged' ),
				),
				/* 6.0.5 ( admin review M6 ): tax classes, chosen per product in the product editor's Tax section ( wp_easycart_tax_classes ). */
				'ec_option_tax_class_reduced_rate' => array(
					'type'     => 'number',
					'label'    => __( 'Reduced rate', 'wp-easycart' ),
					'desc'     => __( 'For products set to the reduced rate in the product editor\'s Tax section, such as food or books. Leave it empty to charge them the standard rate.', 'wp-easycart' ),
					'default'  => '',
					'unit'     => '%',
					'min'      => 0,
					'max'      => 100,
					'step'     => 0.001,
					'parent'   => 'ec_option_use_vat_tax',
					'keywords' => array( 'tax class', 'reduced rate', 'vat rate', 'books', 'food', 'gst' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Setup VAT Options', 'label' => 'Reduced rate ( 6.0.5 )' ),
				),
				'ec_option_tax_class_reduced_countries' => array(
					'type'      => 'pairs',
					'separator' => ',',
					'pair'      => array(
						'key'   => array( 'label' => __( 'Country', 'wp-easycart' ), 'placeholder' => 'DE', 'maxlength' => 2, 'upper' => true ),
						'value' => array( 'label' => __( 'Rate %', 'wp-easycart' ), 'placeholder' => '7', 'inputmode' => 'decimal' ),
						'join'  => '=',
						'add'   => __( 'Add a country', 'wp-easycart' ),
					),
					'label'     => __( 'Reduced rate by country', 'wp-easycart' ),
					'desc'      => __( 'A country\'s own reduced rate, used for customers there ( for example DE 7, FR 5.5 ); other countries pay the reduced rate above.', 'wp-easycart' ),
					'default'   => '',
					'parent'    => 'ec_option_use_vat_tax',
					'advanced'  => true,
					'sanitize'  => 'ecst_tax_sanitize_class_countries',
					'keywords'  => array( 'tax class', 'reduced rate', 'by country', 'oss' ),
					'legacy'    => array( 'page' => 'tax', 'section' => 'Setup VAT Options', 'label' => 'Reduced rate by country ( 6.0.5 )' ),
				),
				'ec_option_tax_class_reduced2_rate' => array(
					'type'     => 'number',
					'label'    => __( 'Second reduced rate', 'wp-easycart' ),
					'desc'     => __( 'For products set to the second reduced rate, where your country has two. Leave it empty to charge them the standard rate.', 'wp-easycart' ),
					'default'  => '',
					'unit'     => '%',
					'min'      => 0,
					'max'      => 100,
					'step'     => 0.001,
					'parent'   => 'ec_option_use_vat_tax',
					'keywords' => array( 'tax class', 'reduced rate', 'vat rate', 'books', 'food', 'gst' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Setup VAT Options', 'label' => 'Second reduced rate ( 6.0.5 )' ),
				),
				'ec_option_tax_class_reduced2_countries' => array(
					'type'      => 'pairs',
					'separator' => ',',
					'pair'      => array(
						'key'   => array( 'label' => __( 'Country', 'wp-easycart' ), 'placeholder' => 'DE', 'maxlength' => 2, 'upper' => true ),
						'value' => array( 'label' => __( 'Rate %', 'wp-easycart' ), 'placeholder' => '5', 'inputmode' => 'decimal' ),
						'join'  => '=',
						'add'   => __( 'Add a country', 'wp-easycart' ),
					),
					'label'     => __( 'Second reduced rate by country', 'wp-easycart' ),
					'desc'      => __( 'A country\'s own second reduced rate, used for customers there.', 'wp-easycart' ),
					'default'   => '',
					'parent'    => 'ec_option_use_vat_tax',
					'advanced'  => true,
					'sanitize'  => 'ecst_tax_sanitize_class_countries',
					'keywords'  => array( 'tax class', 'reduced rate', 'by country', 'oss' ),
					'legacy'    => array( 'page' => 'tax', 'section' => 'Setup VAT Options', 'label' => 'Second reduced rate by country ( 6.0.5 )' ),
				),
				'ec_option_vat_custom_rate' => array(
					'type'     => 'number',
					'label'    => __( 'Rate for VAT-registered businesses', 'wp-easycart' ),
					'desc'     => __( 'Charged instead of the country rate to a business abroad that enters a VAT number at checkout, unless its country is marked "Apply to business" below; businesses in your own country pay your usual VAT. For a store in the EU, the number must belong to another EU country and check out in the EU’s VIES service ( a UK number with HMRC ), and documents then say "Reverse charge". Needs the VAT number field turned on under Checkout.', 'wp-easycart' ),
					'default'  => '0',
					'unit'     => '%',
					'min'      => 0,
					'max'      => 100,
					'step'     => 0.001,
					'parent'   => 'ec_option_use_vat_tax',
					'advanced' => true,
					'keywords' => array( 'vat', 'b2b', 'business', 'reverse charge' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Setup VAT Options', 'label' => 'Business Rate' ),
				),
				'ec_option_validate_vat_registration_number' => array(
					'type'     => 'toggle',
					'label'    => __( 'Verify VAT numbers with Vatlayer', 'wp-easycart' ),
					'desc'     => __( 'Checks the VAT registration number a shopper enters at checkout against the Vatlayer service before the business rate applies.', 'wp-easycart' ),
					'parent'   => 'ec_option_use_vat_tax',
					'advanced' => true,
					'keywords' => array( 'vat', 'vatlayer', 'validate', 'verify' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Setup VAT Options', 'label' => 'Validate VAT Registration Number' ),
				),
				'ec_option_vatlayer_api_key' => array(
					'type'     => 'password',
					'label'    => __( 'Vatlayer API key', 'wp-easycart' ),
					'desc'     => __( 'From your Vatlayer account. Required for verification and the business rate.', 'wp-easycart' ),
					'parent'   => 'ec_option_validate_vat_registration_number',
					'advanced' => true,
					'keywords' => array( 'vat', 'vatlayer', 'api' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Setup VAT Options', 'label' => 'Vatlayer API Key' ),
				),
				'ec_option_vat_rounding' => array(
					'type'     => 'number',
					'label'    => __( 'Rounding increment', 'wp-easycart' ),
					'desc'     => __( 'VAT totals round to this amount. Most countries use 0.01; some require 0.05.', 'wp-easycart' ),
					'default'  => '.01',
					'min'      => 0.001,
					'step'     => 0.001,
					'parent'   => 'ec_option_use_vat_tax',
					'advanced' => true,
					'keywords' => array( 'vat', 'rounding', 'round', 'cents' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Setup VAT Options', 'label' => 'Default Rounding' ),
				),
			),
			'render'  => 'ecst_tax_render_vat_country_rates',
			/* 6.0.2: checks the saved Vatlayer key with a number now ( wp_easycart_vatlayer::test() ). */
			'actions' => array(
				/* 6.0.5: a number checked as checkout checks it ( VIES for EU numbers, HMRC for GB numbers ). */
				array(
					'id'       => 'vat_number_check',
					'label'    => __( 'Check a VAT number', 'wp-easycart' ),
					'desc'     => __( 'Checks a number the way checkout does: EU numbers with the EU’s VIES service, UK ( GB ) numbers with HMRC. Shows whether it is registered and, for UK numbers, the business it belongs to.', 'wp-easycart' ),
					'button'   => __( 'Check number', 'wp-easycart' ),
					'input'    => array(
						'label'       => __( 'VAT number', 'wp-easycart' ),
						'placeholder' => __( 'e.g. GB123456789 or DE123456789', 'wp-easycart' ),
					),
					'callback' => 'ecst_tax_check_vat_number',
				),
				array(
					'id'       => 'vatlayer_test',
					'label'    => __( 'Test Vatlayer', 'wp-easycart' ),
					'desc'     => __( 'Checks a VAT number with your saved Vatlayer API key and shows the answer. Leave the box empty to try a sample number.', 'wp-easycart' ),
					'button'   => __( 'Run test', 'wp-easycart' ),
					'input'    => array(
						'label'       => __( 'VAT number to check', 'wp-easycart' ),
						'placeholder' => __( 'VAT number ( optional )', 'wp-easycart' ),
					),
					'callback' => 'ecst_tax_test_vatlayer',
				),
				/* 6.0.5 */
				array(
					'id'             => 'fill_eu_rates',
					'label'          => __( 'Fill in EU VAT rates', 'wp-easycart' ),
					'desc'           => __( 'Sets each EU country’s standard rate in the table below and charges VAT by country: for stores selling over €10,000 a year to consumers in other EU countries, or registered for the One-Stop Shop. Other countries keep their rates.', 'wp-easycart' ),
					'button'         => __( 'Fill in rates', 'wp-easycart' ),
					'confirm_title'  => __( 'Fill in EU VAT rates?', 'wp-easycart' ),
					'confirm'        => __( 'The 27 EU countries get their standard VAT rate, replacing what is set for them now.', 'wp-easycart' ),
					'confirm_button' => __( 'Fill in rates', 'wp-easycart' ),
					'callback'       => 'ecst_tax_fill_eu_rates',
				),
			),
		),

		'canada' => array(
			'title'  => __( 'Canada GST/PST/HST', 'wp-easycart' ),
			'hint'   => __( 'Provincial rates for orders shipped to Canada', 'wp-easycart' ),
			'fields' => array(
				'ec_option_enable_easy_canada_tax' => array(
					'type'     => 'toggle',
					'label'    => __( 'Canadian provincial tax', 'wp-easycart' ),
					'desc'     => __( 'Charges GST, PST or HST by province on orders shipped to Canada, with separate rates per customer role. Turning it on ticks every province.', 'wp-easycart' ),
					'on_save'  => 'ecst_tax_on_save_canada',
					'keywords' => array( 'canada', 'gst', 'pst', 'hst' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Canada Tax Options', 'label' => 'Enable Canada Tax' ),
				),
			),
			'render'  => 'ecst_tax_render_canada_grid',
			/* 6.0.5: the grid shows it only while a province is collected in at a rate it has since changed. */
			'actions' => array(
				array(
					'id'       => 'canada_current_rates',
					'label'    => __( 'Use today\'s rates', 'wp-easycart' ),
					'desc'     => __( 'Replaces rates the provinces have since changed ( Nova Scotia, New Brunswick, Newfoundland and Labrador, Prince Edward Island, Manitoba, Saskatchewan ).', 'wp-easycart' ),
					'inline'   => true,
					'callback' => 'ecst_tax_canada_current_rates',
				),
			),
		),

		'duty' => array(
			'title'  => __( 'Duty', 'wp-easycart' ),
			'hint'   => __( 'A percentage on orders shipped abroad', 'wp-easycart' ),
			'fields' => array(
				'ec_option_use_duty_tax' => array(
					'type'     => 'toggle',
					'label'    => __( 'Charge duty on international orders', 'wp-easycart' ),
					'desc'     => __( 'Adds a duty percentage to orders shipped to any country other than the exempt country below.', 'wp-easycart' ),
					'default'  => $ecst_tax_duty ? 1 : 0,
					'on_save'  => 'ecst_tax_sync_duty',
					'keywords' => array( 'duty', 'customs', 'import', 'international' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Setup Duty Options', 'label' => 'Enable Duty' ),
				),
				'ec_duty_exempt_country_code' => array(
					'type'     => 'select',
					'label'    => __( 'Duty-exempt country', 'wp-easycart' ),
					'desc'     => __( 'Usually your own country. Orders shipped here pay no duty.', 'wp-easycart' ),
					'default'  => $ecst_tax_duty ? (string) $ecst_tax_duty->duty_exempt_country_code : '',
					'options'  => function () {
						return ecst_tax_country_options( __( 'None – every country pays duty', 'wp-easycart' ) );
					},
					'parent'   => 'ec_option_use_duty_tax',
					'on_save'  => 'ecst_tax_sync_duty',
					'keywords' => array( 'duty', 'exempt', 'home country' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Setup Duty Options', 'label' => 'Duty Exempt Country' ),
				),
				'ec_duty_tax_rate' => array(
					'type'     => 'number',
					'label'    => __( 'Duty rate', 'wp-easycart' ),
					'desc'     => __( 'Percentage charged on the taxable subtotal of orders that owe duty.', 'wp-easycart' ),
					'default'  => $ecst_tax_duty ? (string) $ecst_tax_duty->duty_rate : '0',
					'unit'     => '%',
					'min'      => 0,
					'max'      => 100,
					'step'     => 0.001,
					'parent'   => 'ec_option_use_duty_tax',
					'on_save'  => 'ecst_tax_sync_duty',
					'keywords' => array( 'duty', 'percent', 'customs' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Setup Duty Options', 'label' => 'Duty Rate' ),
				),
			),
		),

		'automated' => array(
			'title'   => __( 'Automated tax services', 'wp-easycart' ),
			'hint'    => __( 'Live rates from TaxCloud, TaxJar or Avalara AvaTax instead of your own tables', 'wp-easycart' ),
			'pro'     => true,
			'drawers' => array(
				'taxcloud' => array(
					'title' => __( 'TaxCloud', 'wp-easycart' ),
					'hint'  => __( 'US sales tax by address. Active as soon as both the API ID and API key are filled in.', 'wp-easycart' ),
				),
				'taxjar'   => array(
					'title' => __( 'TaxJar', 'wp-easycart' ),
					'hint'  => __( 'US sales tax by address with TaxJar product categories. Needs the token for the mode you pick.', 'wp-easycart' ),
				),
			),
			'fields'  => array(
				/* 6.0.2: one service calculates tax ( wp_easycart_tax_providers ). Automatic keeps the order used before. */
				'ec_option_tax_provider' => array(
					'type'     => 'select',
					'label'    => __( 'Tax service in use', 'wp-easycart' ),
					'desc'     => __( 'Only this service calculates tax at checkout and receives your orders. Automatic keeps the order used before: TaxCloud when its keys are filled in, then TaxJar, then an extension such as Avalara AvaTax.', 'wp-easycart' ),
					'default'  => '',
					'options'  => function () {
						return class_exists( 'wp_easycart_tax_providers' ) ? wp_easycart_tax_providers::choice_options() : array( '' => __( 'Automatic', 'wp-easycart' ) );
					},
					'pro'      => true,
					'keywords' => array( 'taxcloud', 'taxjar', 'avatax', 'avalara', 'automated', 'service', 'provider' ),
					'legacy'   => array(),
				),
				/* 6.0.2: one row per service ( like the AvaTax row ), each service's settings in a drawer opened by Edit. */
				'ecst_tax_heading_taxcloud' => array(
					'type'    => 'html',
					'label'   => __( 'TaxCloud', 'wp-easycart' ),
					'desc'    => __( 'US sales tax by address. Active as soon as both the API ID and API key are filled in.', 'wp-easycart' ),
					'service' => 'taxcloud',
					'render'  => 'ecst_tax_render_service_heading',
				),
				'ec_option_tax_cloud_api_id' => array(
					'drawer'   => 'taxcloud',
					'type'     => 'text',
					'label'    => __( 'TaxCloud API ID', 'wp-easycart' ),
					'desc'     => __( 'From your TaxCloud account.', 'wp-easycart' ),
					'pro'      => true,
					'keywords' => array( 'taxcloud', 'api', 'usa' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Tax Cloud for USA', 'label' => 'API ID' ),
				),
				'ec_option_tax_cloud_api_key' => array(
					'drawer'   => 'taxcloud',
					'type'     => 'password',
					'label'    => __( 'TaxCloud API key', 'wp-easycart' ),
					'desc'     => __( 'From your TaxCloud account. Kept private; only sent from your server.', 'wp-easycart' ),
					'pro'      => true,
					'keywords' => array( 'taxcloud', 'api', 'secret' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Tax Cloud for USA', 'label' => 'API Key' ),
				),
				'ec_option_tax_cloud_address' => array(
					'drawer'   => 'taxcloud',
					'type'     => 'text',
					'label'    => __( 'TaxCloud origin address', 'wp-easycart' ),
					'desc'     => __( 'Street address you ship from.', 'wp-easycart' ),
					'pro'      => true,
					'keywords' => array( 'taxcloud', 'origin', 'ship from' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Tax Cloud for USA', 'label' => 'Origin Address' ),
				),
				'ec_option_tax_cloud_city' => array(
					'drawer'   => 'taxcloud',
					'type'     => 'text',
					'label'    => __( 'TaxCloud origin city', 'wp-easycart' ),
					'desc'     => __( 'City you ship from.', 'wp-easycart' ),
					'pro'      => true,
					'keywords' => array( 'taxcloud', 'origin', 'city' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Tax Cloud for USA', 'label' => 'Origin City' ),
				),
				'ec_option_tax_cloud_state' => array(
					'drawer'   => 'taxcloud',
					'type'     => 'select',
					'label'    => __( 'TaxCloud origin state', 'wp-easycart' ),
					'desc'     => __( 'State you ship from.', 'wp-easycart' ),
					'options'  => 'ecst_tax_us_state_options',
					'pro'      => true,
					'keywords' => array( 'taxcloud', 'origin', 'state' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Tax Cloud for USA', 'label' => 'Origin State' ),
				),
				'ec_option_tax_cloud_zip' => array(
					'drawer'   => 'taxcloud',
					'type'     => 'text',
					'label'    => __( 'TaxCloud origin ZIP', 'wp-easycart' ),
					'desc'     => __( 'ZIP code you ship from.', 'wp-easycart' ),
					'pro'      => true,
					'keywords' => array( 'taxcloud', 'origin', 'zip', 'postal' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'Tax Cloud for USA', 'label' => 'Origin Zip' ),
				),
				'ecst_tax_heading_taxjar' => array(
					'type'    => 'html',
					'label'   => __( 'TaxJar', 'wp-easycart' ),
					'desc'    => __( 'US sales tax by address with TaxJar product categories. Needs the token for the mode you pick.', 'wp-easycart' ),
					'service' => 'taxjar',
					'render'  => 'ecst_tax_render_service_heading',
				),
				'ec_option_tax_jar_enable' => array(
					'drawer'   => 'taxjar',
					'type'     => 'toggle',
					'label'    => __( 'TaxJar', 'wp-easycart' ),
					'desc'     => __( 'Calculates US sales tax through TaxJar once a token is entered.', 'wp-easycart' ),
					'pro'      => true,
					'keywords' => array( 'taxjar', 'usa', 'automated' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'TaxJar', 'label' => 'Enable TaxJar' ),
				),
				'ec_option_tax_jar_sandbox' => array(
					'drawer'   => 'taxjar',
					'type'     => 'toggle',
					'label'    => __( 'Sandbox mode', 'wp-easycart' ),
					'desc'     => __( 'Talks to the TaxJar sandbox with the sandbox token. Not live; turn off before you sell.', 'wp-easycart' ),
					'parent'   => 'ec_option_tax_jar_enable',
					'pro'      => true,
					'advanced' => true,
					'keywords' => array( 'taxjar', 'sandbox', 'test' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'TaxJar', 'label' => 'Enable Sandbox' ),
				),
				'ec_option_tax_jar_live_token' => array(
					'drawer'   => 'taxjar',
					'type'     => 'password',
					'label'    => __( 'TaxJar live token', 'wp-easycart' ),
					'desc'     => __( 'From your TaxJar account. Used while sandbox mode is off.', 'wp-easycart' ),
					'parent'   => 'ec_option_tax_jar_enable',
					'pro'      => true,
					'keywords' => array( 'taxjar', 'token', 'api' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'TaxJar', 'label' => 'Live Token' ),
				),
				'ec_option_tax_jar_sandbox_token' => array(
					'drawer'   => 'taxjar',
					'type'     => 'password',
					'label'    => __( 'TaxJar sandbox token', 'wp-easycart' ),
					'desc'     => __( 'From your TaxJar account. Used only while sandbox mode is on.', 'wp-easycart' ),
					'parent'   => 'ec_option_tax_jar_enable',
					'pro'      => true,
					'advanced' => true,
					'keywords' => array( 'taxjar', 'sandbox', 'token' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'TaxJar', 'label' => 'Sandbox Token' ),
				),
				'ec_option_tax_jar_enable_address_verification' => array(
					'drawer'   => 'taxjar',
					'type'     => 'toggle',
					'label'    => __( 'Verify US addresses with TaxJar', 'wp-easycart' ),
					'desc'     => __( 'Needs a TaxJar Professional plan. Applies to US addresses only.', 'wp-easycart' ),
					'parent'   => 'ec_option_tax_jar_enable',
					'pro'      => true,
					'advanced' => true,
					'keywords' => array( 'taxjar', 'address', 'validation' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'TaxJar', 'label' => 'Enable Address Verification' ),
				),
				'ec_option_tax_jar_address' => array(
					'drawer'   => 'taxjar',
					'type'     => 'text',
					'label'    => __( 'TaxJar origin address', 'wp-easycart' ),
					'desc'     => __( 'Street address you ship from.', 'wp-easycart' ),
					'parent'   => 'ec_option_tax_jar_enable',
					'pro'      => true,
					'keywords' => array( 'taxjar', 'origin', 'ship from' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'TaxJar', 'label' => 'Origin Address' ),
				),
				'ec_option_tax_jar_city' => array(
					'drawer'   => 'taxjar',
					'type'     => 'text',
					'label'    => __( 'TaxJar origin city', 'wp-easycart' ),
					'desc'     => __( 'City you ship from.', 'wp-easycart' ),
					'parent'   => 'ec_option_tax_jar_enable',
					'pro'      => true,
					'keywords' => array( 'taxjar', 'origin', 'city' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'TaxJar', 'label' => 'Origin City' ),
				),
				'ec_option_tax_jar_state' => array(
					'drawer'   => 'taxjar',
					'type'        => 'text',
					'label'       => __( 'TaxJar origin state', 'wp-easycart' ),
					'desc'        => __( 'Two-letter state or province code you ship from.', 'wp-easycart' ),
					'placeholder' => 'CA',
					'parent'      => 'ec_option_tax_jar_enable',
					'pro'         => true,
					'keywords'    => array( 'taxjar', 'origin', 'state' ),
					'legacy'      => array( 'page' => 'tax', 'section' => 'TaxJar', 'label' => 'Origin State' ),
				),
				'ec_option_tax_jar_zip' => array(
					'drawer'   => 'taxjar',
					'type'     => 'text',
					'label'    => __( 'TaxJar origin ZIP', 'wp-easycart' ),
					'desc'     => __( 'ZIP or postal code you ship from.', 'wp-easycart' ),
					'parent'   => 'ec_option_tax_jar_enable',
					'pro'      => true,
					'keywords' => array( 'taxjar', 'origin', 'zip', 'postal' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'TaxJar', 'label' => 'Origin Zip' ),
				),
				'ec_option_tax_jar_country' => array(
					'drawer'   => 'taxjar',
					'type'     => 'select',
					'label'    => __( 'TaxJar origin country', 'wp-easycart' ),
					'desc'     => __( 'Country you ship from. Only countries TaxJar supports are listed.', 'wp-easycart' ),
					'default'  => 'US',
					'options'  => function () use ( $ecst_tax_taxjar_countries ) {
						return ecst_tax_country_options( __( 'Select a country', 'wp-easycart' ), $ecst_tax_taxjar_countries );
					},
					'parent'   => 'ec_option_tax_jar_enable',
					'pro'      => true,
					'keywords' => array( 'taxjar', 'origin', 'country' ),
					'legacy'   => array( 'page' => 'tax', 'section' => 'TaxJar', 'label' => 'Origin Country Code' ),
				),
				/* 6.0.2: the Avalara AvaTax extension ( Premium ). Its settings live under EasyCart › Extensions; this row
				   says whether it is on, or what Premium adds ( wp_easycart_admin_extensions::print_tax_row() ). */
				'ecst_tax_extension_avatax' => array(
					'type'   => 'html',
					'label'  => 'Avalara AvaTax',
					'render' => array( 'wp_easycart_admin_extensions', 'print_tax_row' ),
				),
			),
			/* 6.0.2: in the TaxJar drawer; WP EasyCart PRO 6.0.2 supplies the check ( ec_taxjar::test_connection() ). */
			'actions' => array(
				array(
					'id'              => 'taxjar_test',
					'drawer'          => 'taxjar',
					'label'           => __( 'Test connection', 'wp-easycart' ),
					'desc'            => __( 'Uses the saved settings ( save your changes first ): checks the token, lists where your TaxJar account collects tax, prices a sample sale at your origin address and says what the last checkout lookup did.', 'wp-easycart' ),
					'button'          => __( 'Test connection', 'wp-easycart' ),
					'pro'             => true,
					'pro_min_version' => '6.0.2',
				),
			),
		),
	),
);

/* 6.0.5: recommended tax settings by store country ( wp_easycart_admin_tax_setup ): a card first while it has something to offer ( and
   always for the settings actions, so a click on a card drawn a moment ago still finds its action ). */
if ( class_exists( 'wp_easycart_admin_tax_setup' ) && ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || wp_easycart_admin_tax_setup::card_needed() ) ) {
	$ecst_tax_page['sections'] = array(
		'setup' => array(
			'title'   => __( 'Recommended for your country', 'wp-easycart' ),
			'hint'    => __( 'Today\'s rates and the settings stores in your country are expected to use', 'wp-easycart' ),
			'fields'  => array(),
			'render'  => array( 'wp_easycart_admin_tax_setup', 'render_card' ),
			'actions' => array(
				array(
					'id'       => 'tax_setup_apply',
					'label'    => __( 'Apply the recommended tax settings', 'wp-easycart' ),
					'inline'   => true,
					'callback' => array( 'wp_easycart_admin_tax_setup', 'action_apply' ),
				),
				array(
					'id'       => 'tax_setup_keep',
					'label'    => __( 'Keep my tax settings', 'wp-easycart' ),
					'inline'   => true,
					'callback' => array( 'wp_easycart_admin_tax_setup', 'action_keep' ),
				),
				array(
					'id'       => 'tax_setup_undo',
					'label'    => __( 'Undo the recommended tax settings', 'wp-easycart' ),
					'inline'   => true,
					'callback' => array( 'wp_easycart_admin_tax_setup', 'action_undo' ),
				),
			),
		),
	) + $ecst_tax_page['sections'];
}

return ecst_tax_arrange( $ecst_tax_page );
