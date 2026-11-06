<?php
/**
 * One collation for WP EasyCart's tables ( 6.0.7, FREE #697 ).
 *
 * MySQL refuses to compare two text columns whose collations differ ( "Illegal mix of collations" ) unless the query names one.
 * A store set up years ago keeps its tables in the collation WordPress used then ( utf8mb4_unicode_ci ), while a table a later
 * update made took the one WordPress picks today ( utf8mb4_unicode_520_ci on current MySQL and MariaDB ), so a query joining an
 * old table to a new one failed: the Orders page's counts compare ec_orderdetail with ec_order_shipment.
 *
 * anchor()        the character set and collation of the store's own tables ( ec_order's text columns ); null before they exist.
 * create_clause() the charset clause a new table is made with: the anchor's when WordPress uses the same character set, else
 *                 WordPress's ( ec_db_manager::charset_clause() ).
 * tables()        every WP EasyCart table that exists: its character set, collations, size and what matching it would do.
 * pending()       the tables whose text is in another collation than the one chosen for their character set.
 * run( $args )    matches them, smallest first ( the 6.0.7 upgrade step: tables up to AUTO_MAX_BYTES / AUTO_MAX_ROWS, never one
 *                 that failed before; Store Status › Match them now and wp easycart db verify --repair: every table ).
 * state()         what the last check found ( option STATE_OPTION ): uniform, each table's collation while not, failures.
 * refresh()       check again and keep it ( Store Status, WP-CLI ).
 * eq( $a, $b, $t ) SQL comparing two text columns of different tables: a plain = while uniform(), else $b converted to the
 *                 collation of $t ( $a's table, so its index still serves ), else both sides in utf8mb4_general_ci.
 *
 * A table's character set is never changed ( only its collation within that set, which keeps every character ), and a table
 * whose text columns use more than one character set is left alone. Comparing two character sets is not an error ( MySQL
 * converts to the larger one ), so tables in another set than the anchor's are matched to WordPress's collation for that set
 * ( else the one most of that set's columns use ). A query that compares text columns of two tables uses eq().
 *
 * @package wp-easycart
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_collation' ) ) :

	/**
	 * Keeps WP EasyCart's tables in one collation per character set.
	 */
	class wp_easycart_collation {

		/** What the last run could not change: table => { error, at, collation }. Not autoloaded. */
		const STATE_OPTION = 'wp_easycart_collation_state';

		/** Tables the upgrade step matches by itself: larger ones wait for Store Status ( a copy blocks writes while it runs ). */
		const AUTO_MAX_BYTES = 33554432;

		/** Rows, as information_schema estimates them, for the same rule. */
		const AUTO_MAX_ROWS = 250000;

		/** The store's own tables, oldest first: the first that exists sets the anchor. */
		const ANCHORS = array( 'ec_order', 'ec_orderdetail', 'ec_product', 'ec_user' );

		/** @var array|null|false This request's anchor ( false = not read yet ). */
		private static $anchor = false;

		/** @var array|null This request's tables(). */
		private static $tables = null;

		/** @var array|null This request's state(). */
		private static $state = null;

		/**
		 * Forget what this request read ( after an ALTER, and in tests ).
		 */
		public static function forget() {
			self::$anchor = false;
			self::$tables = null;
			self::$state  = null;
		}

		/**
		 * A character set name as one family: utf8 and utf8mb3 are the same set ( MySQL 8.0.30 and MariaDB 10.6 report utf8mb3 ).
		 *
		 * @param string $charset Character set name.
		 * @return string
		 */
		public static function charset_set( $charset ) {
			$charset = strtolower( trim( (string) $charset ) );
			return ( 'utf8' === $charset ) ? 'utf8mb3' : $charset;
		}

		/**
		 * The character set a collation belongs to ( its name's first part: utf8mb4_unicode_ci = utf8mb4 ).
		 *
		 * @param string $collation Collation name.
		 * @return string
		 */
		public static function charset_of( $collation ) {
			$collation = strtolower( trim( (string) $collation ) );
			$cut       = strpos( $collation, '_' );
			return ( false === $cut ) ? $collation : substr( $collation, 0, $cut );
		}

		/**
		 * A safe name ( character set or collation ) for an ALTER statement, or ''.
		 *
		 * @param string $name Name.
		 * @return string
		 */
		private static function name( $name ) {
			$name = strtolower( trim( (string) $name ) );
			return preg_match( '/^[a-z0-9_]{1,64}$/', $name ) ? $name : '';
		}

		/**
		 * The store's character set and collation: the most used ones among the first anchor table's text columns.
		 *
		 * @param bool $fresh Read again.
		 * @return array|null { table, charset ( as the server names it ), collation, family }.
		 */
		public static function anchor( $fresh = false ) {
			global $wpdb;
			if ( ! $fresh && false !== self::$anchor ) {
				return self::$anchor;
			}
			self::$anchor = null;
			if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
				return null;
			}
			$list = "'" . implode( "','", self::ANCHORS ) . "'";
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $list is the fixed ANCHORS names.
			$rows = $wpdb->get_results( "SELECT table_name AS t, character_set_name AS cs, collation_name AS co, COUNT(*) AS n FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name IN ( $list ) AND collation_name IS NOT NULL GROUP BY table_name, character_set_name, collation_name" );
			$best = array();
			foreach ( (array) $rows as $row ) {
				$table = strtolower( (string) $row->t );
				if ( ! isset( $best[ $table ] ) || (int) $row->n > $best[ $table ]['n'] ) {
					$best[ $table ] = array(
						'n'         => (int) $row->n,
						'charset'   => self::name( $row->cs ),
						'collation' => self::name( $row->co ),
					);
				}
			}
			foreach ( self::ANCHORS as $table ) {
				if ( isset( $best[ $table ] ) && '' !== $best[ $table ]['charset'] && '' !== $best[ $table ]['collation'] ) {
					self::$anchor = array(
						'table'     => $table,
						'charset'   => $best[ $table ]['charset'],
						'collation' => $best[ $table ]['collation'],
						'family'    => self::charset_set( $best[ $table ]['charset'] ),
					);
					break;
				}
			}
			return self::$anchor;
		}

		/**
		 * WordPress's character set and collation for new tables ( $wpdb->charset / collate ), the collation '' when it names none.
		 *
		 * @return array { charset, collation, family }.
		 */
		public static function wordpress() {
			global $wpdb;
			$charset   = isset( $wpdb->charset ) ? self::name( $wpdb->charset ) : '';
			$collation = isset( $wpdb->collate ) ? self::name( $wpdb->collate ) : '';
			if ( '' !== $collation && self::charset_set( self::charset_of( $collation ) ) !== self::charset_set( $charset ) ) {
				$collation = '';
			}
			return array(
				'charset'   => $charset,
				'collation' => $collation,
				'family'    => self::charset_set( $charset ),
			);
		}

		/**
		 * The collation each character set's tables are matched to: the anchor's for its set, WordPress's for WordPress's set.
		 *
		 * @return array family => collation.
		 */
		public static function targets() {
			$out    = array();
			$anchor = self::anchor();
			if ( $anchor ) {
				$out[ $anchor['family'] ] = $anchor['collation'];
			}
			$wp = self::wordpress();
			if ( '' !== $wp['family'] && '' !== $wp['collation'] && ! isset( $out[ $wp['family'] ] ) ) {
				$out[ $wp['family'] ] = $wp['collation'];
			}
			/**
			 * Filters the collation WP EasyCart's tables are matched to, per character set.
			 *
			 * @since 6.0.7
			 * @param array      $out    family ( utf8mb4, utf8mb3, latin1 … ) => collation.
			 * @param array|null $anchor The store's own tables' character set and collation.
			 */
			$out   = apply_filters( 'wp_easycart_table_collations', $out, $anchor );
			$clean = array();
			foreach ( (array) $out as $family => $collation ) {
				$collation = self::name( $collation );
				if ( '' !== $collation && self::charset_set( self::charset_of( $collation ) ) === self::charset_set( $family ) ) {
					$clean[ self::charset_set( $family ) ] = $collation;
				}
			}
			return $clean;
		}

		/**
		 * The charset clause a new WP EasyCart table is made with. WordPress's own ( get_charset_collate() ) unless the store's
		 * tables use WordPress's character set in another collation: then that collation, so a new table compares with the old ones.
		 *
		 * @return string
		 */
		public static function create_clause() {
			global $wpdb;
			$default = ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'get_charset_collate' ) ) ? (string) $wpdb->get_charset_collate() : '';
			$wp      = self::wordpress();
			$targets = self::targets();
			if ( '' === $wp['family'] || ! isset( $targets[ $wp['family'] ] ) || $targets[ $wp['family'] ] === $wp['collation'] ) {
				return $default;
			}
			$charset = $wp['charset'];
			$anchor  = self::anchor();
			if ( $anchor && $anchor['family'] === $wp['family'] ) {
				$charset = $anchor['charset']; // The server's own name for it ( utf8mb3 or utf8 ).
			}
			return 'DEFAULT CHARACTER SET ' . $charset . ' COLLATE ' . $targets[ $wp['family'] ];
		}

		/**
		 * WP EasyCart's tables ( every table ec_db_manager creates ), as the database holds them now.
		 *
		 * @param bool $fresh Read again.
		 * @return array table => { charset, family, collations ( collation => text columns ), default, columns, rows, bytes,
		 *               target, action ( convert | default | '' | skip ), reason }.
		 */
		public static function tables( $fresh = false ) {
			global $wpdb;
			if ( ! $fresh && null !== self::$tables ) {
				return self::$tables;
			}
			self::$tables = array();
			if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! class_exists( 'ec_db_manager' ) ) {
				return self::$tables;
			}
			$manager = new ec_db_manager();
			$owned   = method_exists( $manager, 'owned_tables' ) ? array_map( 'strtolower', (array) $manager->owned_tables() ) : array();
			if ( empty( $owned ) ) {
				return self::$tables;
			}
			$owned   = array_flip( $owned );
			$columns = $wpdb->get_results( "SELECT table_name AS t, character_set_name AS cs, collation_name AS co, COUNT(*) AS n FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name LIKE 'ec%' AND collation_name IS NOT NULL GROUP BY table_name, character_set_name, collation_name" );
			$sizes   = $wpdb->get_results( "SELECT table_name AS t, table_collation AS co, table_rows AS r, data_length AS d, index_length AS i FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'ec%' AND table_type = 'BASE TABLE'" );
			$targets = self::targets();
			$info    = array();
			foreach ( (array) $sizes as $row ) {
				$table = strtolower( (string) $row->t );
				if ( ! isset( $owned[ $table ] ) || ! preg_match( '/^ec_[a-z0-9_]+$/', $table ) ) {
					continue;
				}
				$info[ $table ] = array(
					'charset'    => '',
					'family'     => '',
					'families'   => array(),
					'collations' => array(),
					'default'    => self::name( $row->co ),
					'columns'    => 0,
					'rows'       => (int) $row->r,
					'bytes'      => (int) $row->d + (int) $row->i,
					'target'     => '',
					'action'     => '',
					'reason'     => '',
				);
			}
			foreach ( (array) $columns as $row ) {
				$table = strtolower( (string) $row->t );
				if ( ! isset( $info[ $table ] ) ) {
					continue;
				}
				$charset   = self::name( $row->cs );
				$collation = self::name( $row->co );
				$info[ $table ]['families'][ self::charset_set( $charset ) ] = $charset;
				$info[ $table ]['collations'][ $collation ]                  = ( isset( $info[ $table ]['collations'][ $collation ] ) ? $info[ $table ]['collations'][ $collation ] : 0 ) + (int) $row->n;
				$info[ $table ]['columns']                                  += (int) $row->n;
			}
			/* A character set with no target ( not the store's, not WordPress's ): the collation most of its text columns use. */
			$tally = array();
			foreach ( $info as $one ) {
				if ( 1 === count( $one['families'] ) ) {
					$family = (string) key( $one['families'] );
					foreach ( $one['collations'] as $collation => $n ) {
						$tally[ $family ][ $collation ] = ( isset( $tally[ $family ][ $collation ] ) ? $tally[ $family ][ $collation ] : 0 ) + $n;
					}
				}
			}
			foreach ( $tally as $family => $counts ) {
				if ( ! isset( $targets[ $family ] ) ) {
					arsort( $counts );
					$targets[ $family ] = (string) key( $counts );
				}
			}
			foreach ( $info as $table => $one ) {
				if ( count( $one['families'] ) > 1 ) {
					$one['action'] = 'skip';
					$one['reason'] = 'mixed';
				} else {
					if ( 1 === count( $one['families'] ) ) {
						$one['family']  = (string) key( $one['families'] );
						$one['charset'] = (string) current( $one['families'] );
					} else {
						$one['charset'] = self::charset_of( $one['default'] );
						$one['family']  = self::charset_set( $one['charset'] );
					}
					$target = isset( $targets[ $one['family'] ] ) ? $targets[ $one['family'] ] : '';
					if ( '' === $target || '' === $one['charset'] ) {
						$one['reason'] = 'no_target';
					} else {
						$one['target'] = $target;
						$other         = array_diff( array_keys( $one['collations'] ), array( $target ) );
						if ( ! empty( $other ) ) {
							$one['action'] = 'convert';
						} elseif ( $one['default'] !== $target ) {
							$one['action'] = 'default'; // Only the table default: no copy, columns added later then match.
						}
					}
				}
				unset( $one['families'] );
				$info[ $table ] = $one;
			}
			self::$tables = $info;
			return self::$tables;
		}

		/**
		 * The tables a run would change ( action convert or default ).
		 *
		 * @param bool $fresh Read again.
		 * @return array table => tables() row.
		 */
		public static function pending( $fresh = false ) {
			return array_filter(
				self::tables( $fresh ),
				function ( $one ) {
					return in_array( $one['action'], array( 'convert', 'default' ), true );
				}
			);
		}

		/**
		 * Whether a table may be matched without asking: small enough that copying it blocks writes only briefly.
		 *
		 * @param array $one tables() row.
		 * @return bool
		 */
		public static function automatic( $one ) {
			if ( 'default' === $one['action'] ) {
				return true;
			}
			/**
			 * Filters the largest table ( bytes of data and indexes ) the upgrade matches by itself.
			 *
			 * @since 6.0.7
			 * @param int $bytes Bytes.
			 */
			$max_bytes = (int) apply_filters( 'wp_easycart_collation_auto_max_bytes', self::AUTO_MAX_BYTES );
			return (int) $one['bytes'] <= $max_bytes && (int) $one['rows'] <= self::AUTO_MAX_ROWS;
		}

		/**
		 * Change one table to its target collation.
		 *
		 * @param string $table Table name ( one of tables() ).
		 * @return true|WP_Error
		 */
		public static function match( $table ) {
			global $wpdb;
			$tables = self::tables();
			$table  = strtolower( (string) $table );
			if ( ! isset( $tables[ $table ] ) ) {
				return new WP_Error( 'wpec_collation_table', 'Not a WP EasyCart table.' );
			}
			return self::alter( $table, $tables[ $table ] );
		}

		/**
		 * The ALTER for one tables() row.
		 *
		 * @param string $table Table name.
		 * @param array  $one   tables() row.
		 * @return true|WP_Error
		 */
		private static function alter( $table, $one ) {
			global $wpdb;
			if ( ! preg_match( '/^ec_[a-z0-9_]+$/', (string) $table ) ) {
				return new WP_Error( 'wpec_collation_table', 'Not a WP EasyCart table.' );
			}
			$charset   = self::name( $one['charset'] );
			$collation = self::name( $one['target'] );
			if ( ! in_array( $one['action'], array( 'convert', 'default' ), true ) || '' === $charset || '' === $collation ) {
				return true;
			}
			if ( 'default' === $one['action'] ) {
				$sql = "ALTER TABLE `$table` DEFAULT CHARACTER SET $charset COLLATE $collation";
			} else {
				$sql = "ALTER TABLE `$table` CONVERT TO CHARACTER SET $charset COLLATE $collation";
			}
			$suppress = $wpdb->suppress_errors( true );
			$result   = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- identifiers checked by name() and tables().
			$error    = (string) $wpdb->last_error;
			$wpdb->suppress_errors( $suppress );
			self::$tables = null;
			if ( false === $result ) {
				return new WP_Error( 'wpec_collation_alter', '' !== $error ? $error : 'The table could not be changed.' );
			}
			/**
			 * Fires after a WP EasyCart table was matched to the store's collation.
			 *
			 * @since 6.0.7
			 * @param string $table     Table.
			 * @param string $collation Collation it now uses.
			 * @param array  $one       What it was ( tables() row ).
			 */
			do_action( 'wp_easycart_table_collation_matched', $table, $collation, $one );
			return true;
		}

		/**
		 * Match the pending tables, smallest first.
		 *
		 * @param array $args auto ( true: only automatic() tables and none that failed before ), deadline ( microtime; no new
		 *                    ALTER starts after it, 0 = none ).
		 * @return array { done ( nothing left this run may do ), matched ( tables ), failed ( table => message ), left ( tables
		 *               waiting for Store Status ) }.
		 */
		public static function run( $args = array() ) {
			$args    = array_merge(
				array(
					'auto'     => true,
					'deadline' => 0,
				),
				(array) $args
			);
			$state   = self::state();
			$out     = array(
				'done'    => true,
				'matched' => array(),
				'failed'  => array(),
				'left'    => array(),
			);
			$pending = self::pending( true );
			uasort(
				$pending,
				function ( $a, $b ) {
					return (int) $a['bytes'] - (int) $b['bytes'];
				}
			);
			foreach ( $pending as $table => $one ) {
				if ( $args['auto'] && ( ! self::automatic( $one ) || isset( $state['failed'][ $table ] ) ) ) {
					$out['left'][] = $table;
					continue;
				}
				if ( $args['deadline'] > 0 && microtime( true ) >= (float) $args['deadline'] ) {
					$out['done'] = false;
					break;
				}
				$result = self::alter( $table, $one );
				if ( is_wp_error( $result ) ) {
					$out['failed'][ $table ]   = $result->get_error_message();
					$state['failed'][ $table ] = array(
						'error'     => substr( $result->get_error_message(), 0, 500 ),
						'at'        => time(),
						'collation' => $one['target'],
					);
				} else {
					$out['matched'][] = $table;
					unset( $state['failed'][ $table ] );
				}
			}
			self::save_state( $state );
			self::forget();
			return $out;
		}

		/**
		 * What the last check found.
		 *
		 * @return array { checked ( time, 0 = never ), uniform ( every table's text in one collation per character set ), map
		 *               ( while not uniform: table => { charset, collation } of its text, '' for a table with two ), failed
		 *               ( table => { error, at, collation } ) }.
		 */
		public static function state() {
			if ( null !== self::$state ) {
				return self::$state;
			}
			$state = get_option( self::STATE_OPTION, array() );
			$state = is_array( $state ) ? $state : array();
			foreach ( array( 'failed', 'map' ) as $key ) {
				if ( ! isset( $state[ $key ] ) || ! is_array( $state[ $key ] ) ) {
					$state[ $key ] = array();
				}
			}
			$state['checked'] = isset( $state['checked'] ) ? (int) $state['checked'] : 0;
			$state['uniform'] = ! empty( $state['uniform'] );
			self::$state      = $state;
			return self::$state;
		}

		/**
		 * Whether the last check found every WP EasyCart table's text in one collation per character set: then a plain = between
		 * two tables' columns works and can use their indexes. False until a check ran ( before the 6.0.7 update step ).
		 *
		 * @return bool
		 */
		public static function uniform() {
			$state = self::state();
			return $state['checked'] > 0 && $state['uniform'];
		}

		/**
		 * Look at the tables again and keep what was found ( Store Status, WP-CLI ).
		 *
		 * @return array state().
		 */
		public static function refresh() {
			self::save_state( self::state() );
			return self::state();
		}

		/**
		 * Keep the state: whether the tables are uniform, their collations while they are not, failures of tables still pending.
		 *
		 * @param array $state state().
		 */
		private static function save_state( $state ) {
			$tables  = self::tables( true );
			$uniform = true;
			$map     = array();
			foreach ( $tables as $table => $one ) {
				if ( in_array( $one['action'], array( 'convert', 'skip' ), true ) ) {
					$uniform = false;
				}
				$map[ $table ] = array(
					'charset'   => ( 'skip' === $one['action'] ) ? '' : $one['charset'],
					'collation' => ( 1 === count( $one['collations'] ) ) ? (string) key( $one['collations'] ) : '',
				);
			}
			foreach ( array_keys( $state['failed'] ) as $table ) {
				if ( ! isset( $tables[ $table ] ) || ! in_array( $tables[ $table ]['action'], array( 'convert', 'default' ), true ) ) {
					unset( $state['failed'][ $table ] );
				}
			}
			$state['checked'] = time();
			$state['uniform'] = $uniform;
			$state['map']     = $uniform ? array() : $map;
			if ( false === get_option( self::STATE_OPTION, false ) ) {
				add_option( self::STATE_OPTION, $state, '', 'no' );
			} else {
				update_option( self::STATE_OPTION, $state );
			}
			self::$state = null;
		}

		/**
		 * A text column as the same string in one collation, for comparing columns of two tables.
		 *
		 * @param string $column Column SQL ( alias.name ).
		 * @return string
		 */
		public static function key( $column ) {
			return 'CONVERT( ' . $column . ' USING utf8mb4 ) COLLATE utf8mb4_general_ci';
		}

		/**
		 * SQL comparing two text columns of different tables, whatever collation either table was made with. A plain = once the
		 * last check found the tables uniform. Otherwise, with $table ( the table $left belongs to ) and its collation known,
		 * $right is converted to that collation, so an index on $left still serves the join; else both sides are compared in
		 * utf8mb4_general_ci ( no index: correlate on an id first ). Equal ignores case, as the tables' _ci collations do.
		 *
		 * @param string $left  Column SQL ( alias.column ).
		 * @param string $right Column SQL.
		 * @param string $table The table $left is a column of.
		 * @return string
		 */
		public static function eq( $left, $right, $table = '' ) {
			if ( self::uniform() ) {
				return $left . ' = ' . $right;
			}
			$state = self::state();
			$table = strtolower( (string) $table );
			if ( '' !== $table && ! empty( $state['map'][ $table ]['charset'] ) && ! empty( $state['map'][ $table ]['collation'] ) ) {
				$charset   = self::name( $state['map'][ $table ]['charset'] );
				$collation = self::name( $state['map'][ $table ]['collation'] );
				if ( '' !== $charset && '' !== $collation ) {
					return $left . ' = CONVERT( ' . $right . ' USING ' . $charset . ' ) COLLATE ' . $collation;
				}
			}
			return self::key( $left ) . ' = ' . self::key( $right );
		}
	}

endif;
