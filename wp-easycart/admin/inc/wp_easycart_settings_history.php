<?php
/**
 * WP EasyCart Admin — settings history ( 6.0.7, guided setup D13 ).
 *
 * Every change made through a settings page or a setup page is kept for 30 days in ec_settings_history ( EC_UPGRADE_DB 136 ):
 * who, when, where, the value before and after. Changes saved together are one batch, and a batch can be undone: each value is
 * put back through the settings engine ( wp_easycart_admin_settings_page_v2::apply_value(), so a setting's save side effects run
 * again ), except a value someone changed since, which is left as it is and named.
 *
 * Writers: note() each change, then commit( $source ) once ( or record( $source, $rows ) ). Rows of another kind than 'option'
 * ( a snapshot, such as the tax recommendation's ) are undone by filter wp_easycart_settings_history_undo_<kind>. Values of
 * secrets ( password fields, keys, tokens ) are never stored: the change is listed, without values, and cannot be undone.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_settings_history' ) ) :

	class wp_easycart_settings_history {

		/** The database version that made ec_settings_history. */
		const DB = 136;

		/** Days a change is kept ( and can be undone ). */
		const DAYS = 30;

		/** Rows noted in this request, waiting for commit(). */
		private static $pending = array();

		/** Whether the table exists ( EC_UPGRADE_DB 136 ran ). */
		public static function ready() {
			return (int) get_option( 'ec_option_db_new_version' ) >= self::DB;
		}

		/**
		 * Whether a setting is a secret, so its values are never kept.
		 *
		 * @param string $key   Setting key.
		 * @param array  $field Field declaration, when there is one.
		 * @return bool
		 */
		public static function is_secret( $key, $field = array() ) {
			if ( isset( $field['type'] ) && 'password' === $field['type'] ) {
				return true;
			}
			/* 6.0.7 ( case study L11 ): a switch, a choice or a number is never a secret, and neither are the account emails' sender and
			   mail server or the email signature, whose names only contain "password" or "signature". */
			if ( isset( $field['type'] ) && in_array( $field['type'], array( 'toggle', 'select', 'pills', 'number' ), true ) ) {
				return false;
			}
			if ( preg_match( '/^ec_option_(password_from_email|password_from_smtp_host|email_signature_(text|image))$/', (string) $key ) ) {
				return false;
			}
			return (bool) preg_match( '/(secret|token|password|passwd|api_?key|private|license|signature|webhook_key|access_key|client_id)/i', (string) $key );
		}

		/**
		 * Note one change for the next commit().
		 *
		 * @param array $row kind ( option ), page ( settings page slug, '' for a plain option ), key, label, old, new, old_text, new_text,
		 *                   secret ( bool ).
		 */
		public static function note( $row ) {
			$row = wp_parse_args(
				(array) $row,
				array(
					'kind'     => 'option',
					'page'     => '',
					'key'      => '',
					'label'    => '',
					'old'      => null,
					'new'      => null,
					'old_text' => '',
					'new_text' => '',
					'secret'   => false,
				)
			);
			if ( '' === (string) $row['key'] ) {
				return;
			}
			if ( 'option' === $row['kind'] && ! $row['secret'] && self::same( $row['old'], $row['new'] ) ) {
				return; // nothing changed
			}
			// One setting written twice in one batch ( Shipping setup's way, then how own rates are worked out ) is one change: from what it
			// was before the first write to what the last one left, and none when it ends where it began.
			foreach ( self::$pending as $at => $kept ) {
				if ( $kept['kind'] !== $row['kind'] || (string) $kept['page'] !== (string) $row['page'] || (string) $kept['key'] !== (string) $row['key'] ) {
					continue;
				}
				$kept['new']      = $row['new'];
				$kept['new_text'] = $row['new_text'];
				if ( 'option' === $kept['kind'] && ! $kept['secret'] && self::same( $kept['old'], $kept['new'] ) ) {
					unset( self::$pending[ $at ] );
					self::$pending = array_values( self::$pending );
				} else {
					self::$pending[ $at ] = $kept;
				}
				return;
			}
			self::$pending[] = $row;
		}

		/**
		 * Write the noted changes as one batch.
		 *
		 * @param string $source Where they were made: settings, setup-<area>, wizard, undo …
		 * @return string The batch id, or '' when nothing was written.
		 */
		public static function commit( $source ) {
			$rows          = self::$pending;
			self::$pending = array();
			if ( ! $rows || ! self::ready() ) {
				return '';
			}
			global $wpdb;
			$batch = substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 20 );
			$now   = gmdate( 'Y-m-d H:i:s' );
			$user  = get_current_user_id();
			foreach ( $rows as $row ) {
				$secret = ! empty( $row['secret'] );
				$wpdb->insert(
					'ec_settings_history',
					array(
						'batch_id'    => $batch,
						'changed_at'  => $now,
						'user_id'     => (int) $user,
						'source'      => substr( sanitize_key( (string) $source ), 0, 40 ),
						'kind'        => substr( sanitize_key( (string) $row['kind'] ), 0, 20 ),
						'page'        => substr( sanitize_key( (string) $row['page'] ), 0, 60 ),
						'setting_key' => substr( (string) $row['key'], 0, 191 ),
						'label'       => self::clip( wp_strip_all_tags( (string) $row['label'] ) ),
						'old_value'   => $secret ? null : self::encode( $row['old'] ),
						'new_value'   => $secret ? null : self::encode( $row['new'] ),
						'old_text'    => $secret ? '' : self::clip( self::plain( (string) $row['old_text'] ) ),
						'new_text'    => $secret ? '' : self::clip( self::plain( (string) $row['new_text'] ) ),
					),
					array( '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
				);
			}
			self::prune();
			/**
			 * A batch of setting changes was recorded.
			 *
			 * @since 6.0.7
			 * @param string $batch  Batch id.
			 * @param string $source Where they were made.
			 * @param array  $rows   The rows.
			 */
			do_action( 'wp_easycart_settings_history_recorded', $batch, $source, $rows );
			return $batch;
		}

		/**
		 * note() each row, then commit().
		 *
		 * @param string $source Where.
		 * @param array  $rows   Rows ( see note() ).
		 * @return string Batch id.
		 */
		public static function record( $source, $rows ) {
			foreach ( (array) $rows as $row ) {
				self::note( $row );
			}
			return self::commit( $source );
		}

		/**
		 * Recent batches, newest first.
		 *
		 * @param array $args limit ( 10 ), sources ( list of source slugs, empty = all ), pages ( list of settings page slugs ), batch ( one id ).
		 * @return array list of array( id, source, user_id, user, changed_at ( UTC ), undone ( bool ), can_undo ( bool ), rows )
		 */
		public static function batches( $args = array() ) {
			if ( ! self::ready() ) {
				return array();
			}
			global $wpdb;
			$args  = wp_parse_args(
				(array) $args,
				array(
					'limit'   => 10,
					'sources' => array(),
					'pages'   => array(),
					'batch'   => '',
				)
			);
			$where = array( $wpdb->prepare( 'changed_at >= %s', gmdate( 'Y-m-d H:i:s', time() - self::DAYS * DAY_IN_SECONDS ) ) );
			if ( '' !== (string) $args['batch'] ) {
				$where[] = $wpdb->prepare( 'batch_id = %s', (string) $args['batch'] );
			}
			$or = array();
			foreach ( array_filter( array_map( 'sanitize_key', (array) $args['sources'] ) ) as $source ) {
				$or[] = $wpdb->prepare( 'source = %s', $source );
			}
			foreach ( array_filter( array_map( 'sanitize_key', (array) $args['pages'] ) ) as $page ) {
				$or[] = $wpdb->prepare( 'page = %s', $page );
			}
			if ( $or ) {
				$where[] = '( ' . implode( ' OR ', $or ) . ' )';
			}
			$limit = max( 1, min( 100, (int) $args['limit'] ) );
			$ids   = $wpdb->get_col( 'SELECT batch_id FROM ec_settings_history WHERE ' . implode( ' AND ', $where ) . ' GROUP BY batch_id ORDER BY MAX( settings_history_id ) DESC LIMIT ' . $limit ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- each part prepared above; the limit is an integer.
			if ( ! $ids ) {
				return array();
			}
			$in   = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM ec_settings_history WHERE batch_id IN ( $in ) ORDER BY settings_history_id ASC", $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is a list of %s placeholders, one per id.
			$out  = array();
			foreach ( $ids as $id ) {
				$out[ $id ] = null;
			}
			foreach ( (array) $rows as $row ) {
				$id = (string) $row->batch_id;
				if ( null === $out[ $id ] ) {
					$out[ $id ] = array(
						'id'         => $id,
						'source'     => (string) $row->source,
						'user_id'    => (int) $row->user_id,
						'user'       => self::user_name( (int) $row->user_id ),
						'changed_at' => (string) $row->changed_at,
						'undone'     => true,
						'can_undo'   => false,
						'rows'       => array(),
					);
				}
				$undoable             = self::undoable( $row );
				$out[ $id ]['rows'][] = array(
					'id'       => (int) $row->settings_history_id,
					'kind'     => (string) $row->kind,
					'page'     => (string) $row->page,
					'key'      => (string) $row->setting_key,
					'label'    => (string) $row->label,
					'old_text' => (string) $row->old_text,
					'new_text' => (string) $row->new_text,
					'undone'   => null !== $row->undone_at,
					'undoable' => $undoable,
				);
				if ( null === $row->undone_at ) {
					$out[ $id ]['undone'] = false;
					if ( $undoable ) {
						$out[ $id ]['can_undo'] = true;
					}
				}
			}
			return array_values( array_filter( $out ) );
		}

		/**
		 * Undo a batch: each value back as it was, unless it was changed since.
		 *
		 * @param string $batch_id Batch.
		 * @return array|WP_Error undone ( labels ), skipped ( label => why ), batch ( the undo's own batch id ), later ( 6.0.7: label =>
		 *                        the batch and time of a change made since, for one refused as changed again ).
		 */
		public static function undo( $batch_id ) {
			if ( ! self::ready() ) {
				return new WP_Error( 'not_ready', __( 'Settings history is not set up yet. Open WP EasyCart once so its database update can finish.', 'wp-easycart' ) );
			}
			global $wpdb;
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_settings_history WHERE batch_id = %s AND undone_at IS NULL ORDER BY settings_history_id DESC', (string) $batch_id ) );
			if ( ! $rows ) {
				return new WP_Error( 'none', __( 'There is nothing left to undo in that change.', 'wp-easycart' ) );
			}
			if ( strtotime( $rows[0]->changed_at . ' UTC' ) < time() - self::DAYS * DAY_IN_SECONDS ) {
				return new WP_Error( 'old', __( 'That change is too old to undo.', 'wp-easycart' ) );
			}
			$undone  = array();
			$skipped = array();
			$later   = array();
			$done    = array();
			foreach ( $rows as $row ) {
				$label = '' !== (string) $row->label ? (string) $row->label : (string) $row->setting_key;
				if ( ! self::undoable( $row ) ) {
					$skipped[ $label ] = __( 'Its value is not kept ( a key or password ).', 'wp-easycart' );
					continue;
				}
				$result = ( 'option' === $row->kind ) ? self::undo_option( $row ) : apply_filters( 'wp_easycart_settings_history_undo_' . sanitize_key( $row->kind ), new WP_Error( 'kind', __( 'This kind of change cannot be undone here.', 'wp-easycart' ) ), $row );
				if ( is_wp_error( $result ) ) {
					$skipped[ $label ] = $result->get_error_message();
					if ( 'changed' === $result->get_error_code() ) {
						/* The newest change of the same thing since, which can be undone first. */
						$since = $wpdb->get_row( $wpdb->prepare( 'SELECT batch_id, changed_at FROM ec_settings_history WHERE setting_key = %s AND settings_history_id > %d AND undone_at IS NULL ORDER BY settings_history_id DESC LIMIT 1', (string) $row->setting_key, (int) $row->settings_history_id ) );
						if ( $since ) {
							$later[ $label ] = array(
								'batch'      => (string) $since->batch_id,
								'changed_at' => (string) $since->changed_at,
							);
						}
					}
					continue;
				}
				$undone[] = $label;
				$done[]   = (int) $row->settings_history_id;
				self::note(
					array(
						'kind'     => ( 'option' === $row->kind ) ? 'option' : 'note', // an undone snapshot is listed, never undone again
						'page'     => (string) $row->page,
						'key'      => (string) $row->setting_key,
						'label'    => (string) $row->label,
						'old'      => self::decode( $row->new_value ),
						'new'      => self::decode( $row->old_value ),
						'old_text' => (string) $row->new_text,
						'new_text' => (string) $row->old_text,
					)
				);
			}
			if ( $done ) {
				$in = implode( ',', array_map( 'intval', $done ) );
				$wpdb->query( $wpdb->prepare( "UPDATE ec_settings_history SET undone_at = %s, undone_by = %d WHERE settings_history_id IN ( $in )", gmdate( 'Y-m-d H:i:s' ), get_current_user_id() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is a list of integers.
			}
			$new_batch = self::commit( 'undo' );
			return array(
				'undone'  => $undone,
				'skipped' => $skipped,
				'batch'   => $new_batch,
				'later'   => $later,
			);
		}

		/**
		 * Put one option back.
		 *
		 * @param object $row History row.
		 * @return true|WP_Error
		 */
		private static function undo_option( $row ) {
			$old  = self::decode( $row->old_value );
			$new  = self::decode( $row->new_value );
			$page = (string) $row->page;
			$key  = (string) $row->setting_key;
			if ( '' !== $page && class_exists( 'wp_easycart_admin_settings_registry' ) && wp_easycart_admin_settings_registry::field( $page, $key ) ) {
				$field = wp_easycart_admin_settings_registry::field( $page, $key );
				if ( wp_easycart_admin_settings_registry::is_locked( $field ) ) {
					return new WP_Error( 'locked', __( 'It needs a plan this store does not have now.', 'wp-easycart' ) );
				}
				if ( ! self::same( wp_easycart_admin_settings_registry::value( $field ), $new ) ) {
					return new WP_Error( 'changed', __( 'It was changed again since.', 'wp-easycart' ) );
				}
				return wp_easycart_admin_settings_page_v2::apply_value( $page, $key, null === $old ? '' : $old );
			}
			$current = get_option( $key, null );
			if ( ! self::same( $current, $new ) ) {
				return new WP_Error( 'changed', __( 'It was changed again since.', 'wp-easycart' ) );
			}
			if ( null === $old ) {
				delete_option( $key );
			} else {
				update_option( $key, $old );
			}
			return true;
		}

		/**
		 * Whether a row's change can be undone.
		 *
		 * @param object $row History row.
		 * @return bool
		 */
		private static function undoable( $row ) {
			if ( 'option' !== $row->kind ) {
				return (bool) has_filter( 'wp_easycart_settings_history_undo_' . sanitize_key( $row->kind ) );
			}
			return null !== $row->new_value;
		}

		/** Forget changes older than DAYS ( at most once a day ). */
		public static function prune() {
			if ( get_transient( 'wp_easycart_settings_history_pruned' ) ) {
				return;
			}
			set_transient( 'wp_easycart_settings_history_pruned', 1, DAY_IN_SECONDS );
			global $wpdb;
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_settings_history WHERE changed_at < %s', gmdate( 'Y-m-d H:i:s', time() - self::DAYS * DAY_IN_SECONDS ) ) );
		}

		/**
		 * Whether two values are the same setting value ( '1' and 1, arrays by content ).
		 *
		 * @param mixed $a Value.
		 * @param mixed $b Value.
		 * @return bool
		 */
		public static function same( $a, $b ) {
			if ( is_array( $a ) || is_array( $b ) || is_object( $a ) || is_object( $b ) ) {
				return wp_json_encode( $a ) === wp_json_encode( $b );
			}
			if ( is_numeric( $a ) && is_numeric( $b ) ) {
				return abs( (float) $a - (float) $b ) < 0.0000001; // 3.00 as saved, 3.000 as ec_setting keeps it
			}
			if ( null === $a || false === $a ) {
				$a = '';
			}
			if ( null === $b || false === $b ) {
				$b = '';
			}
			return (string) $a === (string) $b;
		}

		/**
		 * A value as stored ( JSON, so arrays survive and nothing is unserialized ).
		 *
		 * @param mixed $value Value.
		 * @return string|null
		 */
		private static function encode( $value ) {
			if ( null === $value ) {
				return wp_json_encode( array( 'missing' => true ) );
			}
			return wp_json_encode( array( 'v' => $value ) );
		}

		/**
		 * A stored value back ( null = the option did not exist ).
		 *
		 * @param string|null $stored Stored.
		 * @return mixed
		 */
		private static function decode( $stored ) {
			if ( null === $stored ) {
				return null;
			}
			$data = json_decode( (string) $stored, true );
			if ( ! is_array( $data ) || array_key_exists( 'missing', $data ) || ! array_key_exists( 'v', $data ) ) {
				return null;
			}
			return $data['v'];
		}

		/**
		 * A value's words without tags, keeping an email address in angle brackets ( a sender, "Store <orders@example.com>",
		 * which wp_strip_all_tags() took for a tag ). Escaped where it is printed.
		 *
		 * @since 6.0.7
		 * @param string $text Words.
		 * @return string
		 */
		private static function plain( $text ) {
			$text = preg_replace( '/<([^<>\s]+@[^<>\s]+)>/', "\x01$1\x02", (string) $text );
			return str_replace( array( "\x01", "\x02" ), array( '<', '>' ), wp_strip_all_tags( $text ) );
		}

		/**
		 * At most 255 characters.
		 *
		 * @param string $text Text.
		 * @return string
		 */
		private static function clip( $text ) {
			$text = trim( preg_replace( '/\s+/', ' ', (string) $text ) );
			return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 255 ) : substr( $text, 0, 255 );
		}

		/**
		 * Who made a change.
		 *
		 * @param int $user_id User.
		 * @return string
		 */
		public static function user_name( $user_id ) {
			if ( ! $user_id ) {
				return __( 'WP EasyCart', 'wp-easycart' );
			}
			$user = get_userdata( $user_id );
			return $user ? (string) $user->display_name : __( 'A removed user', 'wp-easycart' );
		}
	}

endif;
