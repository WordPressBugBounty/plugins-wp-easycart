<?php
/**
 * WP EasyCart — the marketing reads for AI assistants ( 6.0.7, Phase 2 ): any Reports tab ( Pro tabs answer locked without
 * WP EasyCart PRO, as the Reports page does ), what cart reminders brought back and what review requests are doing. WP EasyCart
 * PRO adds offers and email marketing through the wp_easycart_abilities filter.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_abilities_marketing' ) ) :

	/**
	 * The marketing reads.
	 */
	class wp_easycart_abilities_marketing {

		/** Rows of a report table an answer keeps. */
		const ROWS = 15;

		/**
		 * The definitions ( see wp_easycart_abilities::definitions() ).
		 *
		 * @return array
		 */
		public static function definitions() {
			$marketing = array( 'wpec_marketing', 'wpec_reports' );
			return array(
				'get-report'          => array(
					'label'       => __( 'Get a report', 'wp-easycart' ),
					'description' => 'One Reports tab for a date range: overview, taxes, and with WP EasyCart PRO products, customers, codes, carts, sources, profit, fulfillment, searches and subscriptions. Answers its figures, its tables ( the first 15 rows ) and its notes; a tab the store\'s plan lacks answers what it needs.',
					'category'    => 'wp-easycart-reports',
					'caps'        => array( 'wpec_reports' ),
					'input'       => array(
						'tab'   => array(
							'type' => 'string',
							'enum' => array( 'overview', 'products', 'customers', 'codes', 'carts', 'sources', 'profit', 'fulfillment', 'searches', 'subscriptions', 'taxes' ),
						),
						'start' => array(
							'type'        => 'string',
							'description' => 'Y-m-d; the last 30 days without it.',
						),
						'end'   => array( 'type' => 'string' ),
					),
					'required'    => array( 'tab' ),
					'callback'    => array( __CLASS__, 'report' ),
				),
				'get-cart-reminders'  => array(
					'label'       => __( 'Get cart reminders', 'wp-easycart' ),
					'description' => 'Carts shoppers left in the last 30 days ( or the days given ): how many, what is still in them, how many reminders went out, opened and brought back, the money recovered, the products left most, and whether automatic reminders are on.',
					'category'    => 'wp-easycart-marketing',
					'caps'        => $marketing,
					'input'       => array(
						'days' => array( 'type' => 'integer' ),
					),
					'callback'    => array( __CLASS__, 'cart_reminders' ),
				),
				'get-review-requests' => array(
					'label'       => __( 'Get review requests', 'wp-easycart' ),
					'description' => 'Whether the store asks customers for reviews after an order, how many requests went out, were opened and turned into reviews in the last 30 days, reviews waiting for approval and the average rating.',
					'category'    => 'wp-easycart-marketing',
					'caps'        => $marketing,
					'callback'    => array( __CLASS__, 'review_requests' ),
				),
				/* 6.0.7 ( D17 of the remaining settings plan ): Settings › Marketing's cards, read and switched. */
				'get-marketing-setup'   => array(
					'label'       => __( 'Get the marketing setup', 'wp-easycart' ),
					'description' => 'Settings › Marketing card by card: the newsletter box and popup, subscribers and where they signed up in the last 30 days, the email services connected; cart reminders ( on, who sends them, carts and what they brought back ); review requests; the coupon and gift card boxes, offers running, discounts and gift cards in the last 30 days; product data for search and the share links; cookie consent, which tags are set up ( never their IDs ) and the last check of the store page; order sources and store activity; channel extensions; Worth a look; and switches: every tool switch-marketing-tool can change, whether it is on and why it cannot be switched ( plan, setup, sender ). Tag IDs and keys stay with the store owner.',
					'category'    => 'wp-easycart-marketing',
					'caps'        => array( 'wpec_marketing', 'wpec_settings' ),
					'callback'    => array( __CLASS__, 'marketing_setup' ),
				),
				'switch-marketing-tool' => array(
					'label'       => __( 'Switch a marketing tool on or off', 'wp-easycart' ),
					'description' => 'Turn one marketing tool on or off when it needs nothing new set up: newsletter_box ( the sign-up box at checkout and on accounts ), newsletter_popup, coupon_box and gift_card_box ( at checkout ), card_savings ( "You save" on store cards ), product_data ( what search engines and AI assistants read ), order_sources, store_activity, share_links ( the product page\'s share links; links names which: facebook, x, pinterest, email, linkedin; none = all five ), and with WP EasyCart PRO review_requests and cart_reminders ( only while their emails are written, and cart reminders only while WP EasyCart sends them, not an email service ). Listed in Recent changes: undo-change with the answer\'s batch puts it back. Tags, keys, IDs and email services stay with the store owner.',
					'category'    => 'wp-easycart-marketing',
					'kind'        => 'change',
					'ask'         => true,
					'idempotent'  => true,
					'caps'        => array( 'wpec_settings' ),
					'input'       => array(
						'tool'  => array(
							'type' => 'string',
							'enum' => array( 'newsletter_box', 'newsletter_popup', 'coupon_box', 'gift_card_box', 'card_savings', 'product_data', 'order_sources', 'store_activity', 'share_links', 'review_requests', 'cart_reminders' ),
						),
						'on'    => array( 'type' => 'boolean' ),
						'links' => array(
							'type'  => 'array',
							'items' => array(
								'type' => 'string',
								'enum' => array( 'facebook', 'x', 'pinterest', 'email', 'linkedin' ),
							),
						),
					),
					'required'    => array( 'tool', 'on' ),
					'callback'    => array( __CLASS__, 'switch_tool' ),
				),
			);
		}

		/**
		 * Plain text of a table cell.
		 *
		 * @param mixed $value Cell.
		 * @return mixed
		 */
		private static function cell( $value ) {
			if ( is_array( $value ) ) {
				foreach ( array( 'display', 'text', 'label', 'value' ) as $key ) {
					if ( isset( $value[ $key ] ) ) {
						return self::cell( $value[ $key ] );
					}
				}
				return '';
			}
			return is_string( $value ) ? wp_easycart_abilities_setup::text( $value ) : $value;
		}

		/**
		 * A Reports tab.
		 *
		 * @param array $in tab, start, end.
		 * @return array|WP_Error
		 */
		public static function report( $in ) {
			if ( ! class_exists( 'wp_easycart_reports' ) ) {
				return new WP_Error( 'wp_easycart_reports', __( 'Reports are not available.', 'wp-easycart' ) );
			}
			$tab  = isset( $in['tab'] ) ? sanitize_key( (string) $in['tab'] ) : 'overview';
			$args = wp_easycart_reports::args(
				array(
					'tab'   => $tab,
					'start' => isset( $in['start'] ) ? (string) $in['start'] : '',
					'end'   => isset( $in['end'] ) ? (string) $in['end'] : '',
				)
			);
			$data = wp_easycart_reports::payload( $args );
			$tabs = wp_easycart_reports::tabs();
			$url  = admin_url( 'admin.php?page=wp-easycart-dashboard#tab=' . rawurlencode( $data['tab'] ) );
			if ( ! empty( $data['locked'] ) ) {
				$lock = (array) $data['locked'];
				return wp_easycart_abilities::answer(
					'' !== (string) $lock['text'] ? $lock['text'] : wp_easycart_abilities_setup::text( $lock['title'] ),
					array(
						'tab'    => $data['tab'],
						'locked' => (string) $lock['state'],
						'teaser' => isset( $data['teaser'] ) ? $data['teaser'] : null,
					),
					array_filter( array( wp_strip_all_tags( (string) $lock['button'] ) => (string) $lock['url'] ) )
				);
			}
			$figures = array();
			foreach ( isset( $data['kpis'] ) ? (array) $data['kpis'] : array() as $kpi ) {
				$kpi       = (array) $kpi;
				$figures[] = array_filter(
					array(
						'label'  => wp_easycart_abilities_setup::text( isset( $kpi['label'] ) ? $kpi['label'] : '' ),
						'value'  => isset( $kpi['value'] ) ? $kpi['value'] : null,
						'shown'  => wp_easycart_abilities_setup::text( isset( $kpi['display'] ) ? $kpi['display'] : '' ),
						'change' => isset( $kpi['change'] ) ? $kpi['change'] : null,
						'note'   => wp_easycart_abilities_setup::text( isset( $kpi['hint'] ) ? $kpi['hint'] : '' ),
					),
					function ( $v ) {
						return null !== $v && '' !== $v;
					}
				);
			}
			$tables = array();
			foreach ( isset( $data['tables'] ) ? (array) $data['tables'] : array() as $table ) {
				$table   = (array) $table;
				$columns = array();
				foreach ( isset( $table['columns'] ) ? (array) $table['columns'] : array() as $column ) {
					$column                             = (array) $column;
					$columns[ (string) $column['key'] ] = wp_easycart_abilities_setup::text( isset( $column['label'] ) ? $column['label'] : $column['key'] );
				}
				$rows = array();
				foreach ( array_slice( isset( $table['rows'] ) ? (array) $table['rows'] : array(), 0, self::ROWS ) as $row ) {
					$row = (array) $row;
					$out = array();
					foreach ( $columns as $key => $label ) {
						$out[ '' !== $label ? $label : $key ] = isset( $row[ $key ] ) ? self::cell( $row[ $key ] ) : '';
					}
					$rows[] = $out;
				}
				$tables[] = array(
					'title' => wp_easycart_abilities_setup::text( isset( $table['title'] ) ? $table['title'] : '' ),
					'rows'  => $rows,
					'total' => isset( $table['rows'] ) ? count( (array) $table['rows'] ) : 0,
				);
			}
			$notes = array();
			foreach ( array_merge( isset( $data['insights'] ) ? (array) $data['insights'] : array(), isset( $data['notes'] ) ? (array) $data['notes'] : array() ) as $note ) {
				$notes[] = wp_easycart_abilities_setup::text( is_array( $note ) ? ( isset( $note['text'] ) ? $note['text'] : ( isset( $note['title'] ) ? $note['title'] : '' ) ) : $note );
			}
			return wp_easycart_abilities::answer(
				/* translators: 1: tab, 2: date range */
				sprintf( __( '%1$s, %2$s.', 'wp-easycart' ), wp_easycart_abilities_setup::text( isset( $tabs[ $data['tab'] ]['label'] ) ? $tabs[ $data['tab'] ]['label'] : $data['tab'] ), wp_easycart_abilities_setup::text( isset( $data['range'] ) ? $data['range'] : $args['start'] . ' – ' . $args['end'] ) ),
				array(
					'tab'     => $data['tab'],
					'start'   => $args['start'],
					'end'     => $args['end'],
					'figures' => $figures,
					'tables'  => $tables,
					'notes'   => array_values( array_filter( $notes ) ),
				),
				array( __( 'Reports', 'wp-easycart' ) => $url )
			);
		}

		/** Whether the store's plan has a Pro feature. */
		private static function pro() {
			return class_exists( 'wp_easycart_admin_pro_gate' ) && wp_easycart_admin_pro_gate::is_enabled( array( 'min_version' => '6.0.0' ) );
		}

		/**
		 * What cart reminders did.
		 *
		 * @param array $in days.
		 * @return array|WP_Error
		 */
		public static function cart_reminders( $in ) {
			if ( ! class_exists( 'ec_abandoned_carts' ) || ! ec_abandoned_carts::tables_exist() ) {
				return new WP_Error( 'wp_easycart_carts', __( 'Abandoned carts are not recorded in this store yet.', 'wp-easycart' ) );
			}
			$days     = isset( $in['days'] ) ? min( 365, max( 1, (int) $in['days'] ) ) : 30;
			$stats    = (array) ec_abandoned_carts::stats( $days );
			$settings = ec_abandoned_carts::settings();
			$pro      = self::pro();
			$top      = array();
			foreach ( ec_abandoned_carts::top_products( $days, 8 ) as $row ) {
				$top[] = array(
					'product' => wp_easycart_abilities_setup::text( $row['title'] ),
					'carts'   => (int) $row['carts'],
					'value'   => wp_easycart_abilities::money( $row['value'] ),
				);
			}
			$on   = $pro && ! empty( $settings['sequence_enabled'] );
			$data = array(
				'days'              => $days,
				'carts_left'        => isset( $stats['total'] ) ? (int) $stats['total'] : 0,
				'still_open_value'  => wp_easycart_abilities::money( isset( $stats['open_value'] ) ? $stats['open_value'] : 0 ),
				'reminders_sent'    => isset( $stats['sent'] ) ? (int) $stats['sent'] : 0,
				'opened'            => isset( $stats['opened'] ) ? (int) $stats['opened'] : 0,
				'recovered'         => isset( $stats['recovered'] ) ? (int) $stats['recovered'] : 0,
				'recovered_revenue' => wp_easycart_abilities::money( isset( $stats['revenue'] ) ? $stats['revenue'] : 0 ),
				'payment_failed'    => isset( $stats['failed'] ) ? (int) $stats['failed'] : 0,
				'reminders_on'      => $on,
				'top_products'      => $top,
			);
			if ( ! $pro ) {
				$summary = __( 'Automatic cart reminders ( emails with an optional code ) come with Pro; the store owner can start the free trial.', 'wp-easycart' );
			} elseif ( ! $on ) {
				$summary = __( 'Automatic cart reminders are off. The store owner can switch the sequence on in Marketing › Abandoned carts.', 'wp-easycart' );
			} else {
				/* translators: 1: carts brought back, 2: carts left, 3: money */
				$summary = sprintf( __( 'Reminders brought back %1$d of %2$d carts ( %3$s ).', 'wp-easycart' ), $data['recovered'], $data['carts_left'], $data['recovered_revenue'] );
			}
			return wp_easycart_abilities::answer( $summary, $data, array( __( 'Abandoned carts', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-rates&subpage=abandon-cart' ) ) );
		}

		/**
		 * What review requests did.
		 *
		 * @return array|WP_Error
		 */
		public static function review_requests() {
			global $wpdb;
			$settings = class_exists( 'ec_reviews' ) ? ec_reviews::settings() : array();
			$on       = self::pro() && ! empty( $settings['request_enabled'] );
			$data     = array(
				'requests_on'      => $on,
				'delay_days'       => isset( $settings['request_delay'] ) ? (int) $settings['request_delay'] : null,
				'waiting_approval' => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_review WHERE approved = 0' ),
				'average_rating'   => round( (float) $wpdb->get_var( 'SELECT AVG( rating ) FROM ec_review WHERE approved = 1 AND rating > 0' ), 2 ),
				'reviews'          => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_review WHERE approved = 1' ),
			);
			if ( $wpdb->get_var( "SHOW TABLES LIKE 'ec_review_request'" ) ) {
				$row                  = $wpdb->get_row( 'SELECT SUM( sent_at IS NOT NULL ) sent, SUM( opened_at IS NOT NULL ) opened, SUM( reviewed_at IS NOT NULL ) reviewed, SUM( sent_at IS NULL AND unsubscribed = 0 ) waiting FROM ec_review_request WHERE created_at >= DATE_SUB( NOW(), INTERVAL 30 DAY )' );
				$data['last_30_days'] = array(
					'sent'     => (int) ( $row ? $row->sent : 0 ),
					'opened'   => (int) ( $row ? $row->opened : 0 ),
					'reviewed' => (int) ( $row ? $row->reviewed : 0 ),
					'waiting'  => (int) ( $row ? $row->waiting : 0 ),
				);
			}
			if ( ! self::pro() ) {
				$summary = __( 'Review requests ( an email after delivery asking for a review ) come with Pro; the store owner can start the free trial.', 'wp-easycart' );
			} elseif ( ! $on ) {
				$summary = __( 'Review requests are off. The store owner can switch them on in Products › Reviews › Requests.', 'wp-easycart' );
			} else {
				/* translators: %d: reviews waiting */
				$summary = sprintf( _n( 'Review requests are on; %d review waits for approval.', 'Review requests are on; %d reviews wait for approval.', $data['waiting_approval'], 'wp-easycart' ), $data['waiting_approval'] );
			}
			return wp_easycart_abilities::answer( $summary, $data, array( __( 'Reviews', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-products&subpage=reviews&tab=requests' ) ) );
		}

		/** Settings › Marketing's area, or null on a store without it. */
		private static function marketing_area() {
			$area = class_exists( 'wp_easycart_admin_setup' ) ? wp_easycart_admin_setup::area( 'marketing' ) : null;
			return ( $area && method_exists( $area, 'facts' ) && class_exists( 'wp_easycart_admin_setup_marketing' ) && $area->has_page() ) ? $area : null;
		}

		/**
		 * get-marketing-setup.
		 *
		 * @return array|WP_Error
		 */
		public static function marketing_setup() {
			$area = self::marketing_area();
			if ( ! $area ) {
				return new WP_Error( 'wp_easycart_marketing_missing', __( 'Settings › Marketing isn’t on this store.', 'wp-easycart' ) );
			}
			$summary = $area->summary();
			return wp_easycart_abilities::answer( $summary['sentence'], $area->facts(), array( __( 'Marketing', 'wp-easycart' ) => $area->url() ) );
		}

		/**
		 * switch-marketing-tool.
		 *
		 * @param array $in tool, on, links.
		 * @return array|WP_Error
		 */
		public static function switch_tool( $in ) {
			$area = self::marketing_area();
			if ( ! $area ) {
				return new WP_Error( 'wp_easycart_marketing_missing', __( 'Settings › Marketing isn’t on this store.', 'wp-easycart' ) );
			}
			$tool  = isset( $in['tool'] ) ? sanitize_key( (string) $in['tool'] ) : '';
			$on    = ! empty( $in['on'] ) && 'false' !== $in['on'];
			$links = isset( $in['links'] ) ? array_map( 'sanitize_key', (array) $in['links'] ) : array();
			$done  = wp_easycart_admin_setup_marketing::switch_tool( $tool, $on, $links );
			if ( is_wp_error( $done ) ) {
				return 'wp_easycart_setup_locked' === $done->get_error_code() ? wp_easycart_abilities::with_trial( $done ) : $done;
			}
			$batch = $done['changed'] ? wp_easycart_abilities::commit() : '';
			if ( ! $done['changed'] ) {
				/* translators: %s: on or off */
				$summary = sprintf( __( 'Nothing changed: it was already %s.', 'wp-easycart' ), $on ? __( 'on', 'wp-easycart' ) : __( 'off', 'wp-easycart' ) );
			} else {
				/* translators: 1: what changed, 2: on or off */
				$summary = sprintf( __( 'Switched %2$s: %1$s. It is listed in Recent changes; undo-change with this batch puts it back.', 'wp-easycart' ), implode( ', ', $done['changed'] ), $on ? __( 'on', 'wp-easycart' ) : __( 'off', 'wp-easycart' ) );
			}
			return wp_easycart_abilities::answer(
				$summary,
				array(
					'tool'    => $tool,
					'on'      => (bool) $done['now'],
					'changed' => $done['changed'],
					'batch'   => $batch,
				),
				array( __( 'Marketing', 'wp-easycart' ) => $area->url() )
			);
		}
	}

endif;
