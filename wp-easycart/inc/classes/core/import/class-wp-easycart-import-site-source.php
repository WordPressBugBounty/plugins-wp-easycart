<?php
/**
 * WP EasyCart — what the import sources that read another plugin on this site share ( 6.0.9: Easy Digital Downloads,
 * FluentCart ).
 *
 * The other plugin may already be switched off, so everything is read from its tables: posts, postmeta, terms, its own tables.
 * Products are saved through wp_easycart_product_writer, so every product hook fires. A subclass says which post type its
 * products are ( post_type() ), which meta keys a batch needs ( meta_keys() ), and imports one product ( import_product() );
 * this class runs the batches ( run_posts() ), the categories ( run_terms() ), finds a product imported before or with the same SKU
 * ( existing_product() ), saves it with the SKU fallbacks ( save_product() ), keeps the categories a store added itself
 * ( save_categories() ), copies download files into the store's downloads folder ( copy_download() ), and gives a product whose
 * files differ by choice a required modifier whose choices carry those files ( file_choices(): a variation set's choices can't add
 * a file to an order, a modifier's can ).
 *
 * @package WP_EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_import_site_source' ) ) :

	/**
	 * A source that reads another plugin's data on this site.
	 */
	abstract class wp_easycart_import_site_source extends wp_easycart_import_source {

		const BATCH = 20;

		/**
		 * Meta of the posts in the batch: post id => key => value.
		 *
		 * @var array
		 */
		protected $meta = array();

		/**
		 * Terms of the posts in the batch: post id => taxonomy => list of terms.
		 *
		 * @var array
		 */
		protected $terms = array();

		/**
		 * Ordered terms of a taxonomy for this request.
		 *
		 * @var array
		 */
		private $ordered = array();

		/**
		 * The products' post type.
		 *
		 * @return string
		 */
		abstract protected function post_type();

		/**
		 * The meta keys a batch of products needs.
		 *
		 * @return string[]
		 */
		abstract protected function meta_keys();

		/**
		 * Import one product.
		 *
		 * @param object $post The product's post.
		 * @param array  $job  Job.
		 */
		abstract protected function import_product( $post, &$job );

		/**
		 * The first part of every old address the source used ( downloads, items … ), for wp_easycart_import::redirect_bases().
		 *
		 * @return string[]
		 */
		protected function address_bases() {
			return array();
		}

		/**
		 * Load whatever else a batch needs ( the source's own tables ), after its meta and terms.
		 *
		 * @param int[] $ids Post ids.
		 */
		protected function prime_more( $ids ) {
		}

		// ---- Reading ----.

		/**
		 * A table of this site exists.
		 *
		 * @param string $table Full table name.
		 * @return bool
		 */
		protected function table_exists( $table ) {
			global $wpdb;
			return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = %s', $table ) );
		}

		/**
		 * The product statuses read: everything but the trash and auto-drafts ( drafts only when they are wanted ).
		 *
		 * @param array|null $settings Settings ( null = every status ).
		 * @return string[]
		 */
		protected function statuses( $settings = null ) {
			if ( null !== $settings && 'skip' === $this->field( $settings, 'drafts', 'inactive' ) ) {
				return array( 'publish' );
			}
			return array( 'publish', 'future', 'draft', 'pending', 'private' );
		}

		/**
		 * SQL list of quoted statuses.
		 *
		 * @param array|null $settings Settings.
		 * @return string
		 */
		protected function status_sql( $settings = null ) {
			return "'" . implode( "','", array_map( 'esc_sql', $this->statuses( $settings ) ) ) . "'";
		}

		/**
		 * How many products there are.
		 *
		 * @param array|null $settings Settings ( null = every status ).
		 * @return int
		 */
		protected function product_count( $settings = null ) {
			global $wpdb;
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ( " . $this->status_sql( $settings ) . ' )', $this->post_type() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table name from $wpdb and a fixed status list.
		}

		/**
		 * How many terms a taxonomy has.
		 *
		 * @param string $taxonomy Taxonomy.
		 * @return int
		 */
		protected function term_count( $taxonomy ) {
			global $wpdb;
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $taxonomy ) );
		}

		/**
		 * How many products have a meta value ( one of the values, or any value but the empty ones ).
		 *
		 * @param string   $key    Meta key.
		 * @param string[] $values Values ( empty = any value that is not '', '0' or an empty list ).
		 * @return int
		 */
		protected function meta_count( $key, $values = array() ) {
			global $wpdb;
			$quoted = array();
			foreach ( (array) $values as $value ) {
				$quoted[] = $wpdb->prepare( '%s', (string) $value );
			}
			$where = $quoted ? 'pm.meta_value IN ( ' . implode( ',', $quoted ) . ' )' : "pm.meta_value NOT IN ( '', '0', 'a:0:{}', '[]' )";
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT( DISTINCT p.ID ) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID WHERE p.post_type = %s AND p.post_status IN ( " . $this->status_sql() . ' ) AND pm.meta_key = %s AND ' . $where, $this->post_type(), $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table names from $wpdb, a fixed status list and prepared values.
		}

		/**
		 * Load the meta and terms of a batch of posts in two queries.
		 *
		 * @param int[] $ids Post ids.
		 */
		protected function prime( $ids ) {
			global $wpdb;
			$this->meta  = array();
			$this->terms = array();
			$ids         = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
			if ( ! $ids ) {
				return;
			}
			$in   = implode( ',', $ids );
			$keys = array_map( 'esc_sql', $this->meta_keys() );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- (int) ids, escaped keys and table names from $wpdb.
			if ( $keys ) {
				foreach ( (array) $wpdb->get_results( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN ( $in ) AND meta_key IN ( '" . implode( "','", $keys ) . "' ) ORDER BY meta_id ASC" ) as $row ) {
					$this->meta[ (int) $row->post_id ][ (string) $row->meta_key ] = (string) $row->meta_value;
				}
			}
			foreach ( (array) $wpdb->get_results( "SELECT tr.object_id, tt.taxonomy, t.term_id, t.name, t.slug, tt.parent FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tr.object_id IN ( $in ) ORDER BY tr.term_order ASC, t.term_id ASC" ) as $term ) {
				$this->terms[ (int) $term->object_id ][ (string) $term->taxonomy ][] = $term;
			}
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
			$this->prime_more( $ids );
		}

		/**
		 * A primed meta value.
		 *
		 * @param int    $post_id Post.
		 * @param string $key     Key.
		 * @return string
		 */
		protected function m( $post_id, $key ) {
			return isset( $this->meta[ (int) $post_id ][ $key ] ) ? $this->meta[ (int) $post_id ][ $key ] : '';
		}

		/**
		 * A post's primed terms of a taxonomy.
		 *
		 * @param int    $post_id  Post.
		 * @param string $taxonomy Taxonomy.
		 * @return array
		 */
		protected function t( $post_id, $taxonomy ) {
			return isset( $this->terms[ (int) $post_id ][ $taxonomy ] ) ? $this->terms[ (int) $post_id ][ $taxonomy ] : array();
		}

		/**
		 * Text as the storefront shows it: paragraphs where the other plugin relied on WordPress to add them.
		 *
		 * @param string $text Text.
		 * @return string
		 */
		protected function html( $text ) {
			$text = (string) $text;
			if ( '' !== trim( $text ) && false !== strpos( $text, "\n" ) && false === stripos( $text, '<p' ) && false === strpos( $text, '<!-- wp:' ) && function_exists( 'wpautop' ) ) {
				$text = wpautop( $text );
			}
			return $text;
		}

		/**
		 * A switch another plugin saved: 1, "1", "yes", "on", true.
		 *
		 * @param mixed $value Value.
		 * @return bool
		 */
		protected static function truthy( $value ) {
			return in_array( strtolower( trim( (string) $value ) ), array( '1', 'yes', 'on', 'true' ), true );
		}

		/**
		 * A number from text ( '' and anything else = null ).
		 *
		 * @param mixed $value Value.
		 * @return float|null
		 */
		protected static function number( $value ) {
			if ( is_int( $value ) || is_float( $value ) ) {
				return (float) $value;
			}
			$value = trim( (string) $value );
			return ( '' !== $value && is_numeric( $value ) ) ? (float) $value : null;
		}

		// ---- Units ----.

		/**
		 * The store's weight unit: kg, g, lbs or oz.
		 *
		 * @return string
		 */
		protected function store_weight_unit() {
			$unit = class_exists( 'wp_easycart_packages' ) ? wp_easycart_packages::units()['weight'] : strtolower( (string) get_option( 'ec_option_paypal_weight_unit', 'lbs' ) );
			if ( 0 === strpos( $unit, 'k' ) ) {
				return 'kg';
			}
			if ( 'g' === $unit || 'gram' === substr( $unit, 0, 4 ) ) {
				return 'g';
			}
			if ( 0 === strpos( $unit, 'oz' ) ) {
				return 'oz';
			}
			return 'lbs';
		}

		/**
		 * The store's dimension unit: cm or in.
		 *
		 * @return string
		 */
		protected function store_dimension_unit() {
			return get_option( 'ec_option_enable_metric_unit_display' ) ? 'cm' : 'in';
		}

		/**
		 * A weight in another unit.
		 *
		 * @param float  $value Weight.
		 * @param string $from  kg | g | lbs | oz.
		 * @param string $to    kg | g | lbs | oz ( '' = the store's ).
		 * @return float
		 */
		protected function convert_weight( $value, $from, $to = '' ) {
			$kg   = array(
				'kg'  => 1,
				'g'   => 0.001,
				'lbs' => 0.45359237,
				'lb'  => 0.45359237,
				'oz'  => 0.028349523125,
			);
			$to   = '' !== $to ? $to : $this->store_weight_unit();
			$from = isset( $kg[ $from ] ) ? $from : $to;
			return round( (float) $value * $kg[ $from ] / $kg[ $to ], 4 );
		}

		/**
		 * A length in the store's unit.
		 *
		 * @param float  $value Length.
		 * @param string $from  m | cm | mm | in | ft | yd.
		 * @return float
		 */
		protected function convert_dimension( $value, $from ) {
			$cm = array(
				'm'  => 100,
				'cm' => 1,
				'mm' => 0.1,
				'in' => 2.54,
				'ft' => 30.48,
				'yd' => 91.44,
			);
			$to = $this->store_dimension_unit();
			if ( ! isset( $cm[ $from ] ) ) {
				return round( (float) $value, 4 );
			}
			return round( (float) $value * $cm[ $from ] / ( 'cm' === $to ? 1 : 2.54 ), 4 );
		}

		// ---- Categories and brands ----.

		/**
		 * A taxonomy's terms, parents before their children.
		 *
		 * @param string $taxonomy Taxonomy.
		 * @return array List of objects: term_id, name, slug, description, parent, path.
		 */
		protected function ordered_terms( $taxonomy ) {
			global $wpdb;
			if ( isset( $this->ordered[ $taxonomy ] ) ) {
				return $this->ordered[ $taxonomy ];
			}
			$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, t.name, t.slug, tt.description, tt.parent FROM {$wpdb->term_taxonomy} tt INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy = %s ORDER BY t.term_id ASC", $taxonomy ) );
			$by_id = array();
			$kids  = array();
			foreach ( $rows as $row ) {
				$by_id[ (int) $row->term_id ] = $row;
			}
			foreach ( $rows as $row ) {
				$parent            = isset( $by_id[ (int) $row->parent ] ) ? (int) $row->parent : 0;
				$kids[ $parent ][] = (int) $row->term_id;
			}
			$out   = array();
			$queue = isset( $kids[0] ) ? $kids[0] : array();
			$paths = array();
			while ( $queue ) {
				$id           = array_shift( $queue );
				$term         = $by_id[ $id ];
				$up           = isset( $by_id[ (int) $term->parent ] ) ? (int) $term->parent : 0;
				$paths[ $id ] = ( $up && isset( $paths[ $up ] ) ? $paths[ $up ] . '/' : '' ) . $term->slug;
				$term->path   = $paths[ $id ];
				$out[]        = $term;
				if ( isset( $kids[ $id ] ) ) {
					$queue = array_merge( $queue, $kids[ $id ] );
				}
			}
			$this->ordered[ $taxonomy ] = $out;
			return $out;
		}

		/**
		 * Terms as categories, parents first ( tags flat ).
		 *
		 * @param string $taxonomy  Taxonomy.
		 * @param string $entity    category | tag.
		 * @param string $base      The first part of the terms' old addresses ( '' = none ).
		 * @param mixed  $cursor    Index in the ordered list.
		 * @param array  $job       Job.
		 * @param float  $deadline  Stop time.
		 * @param string $image_key The term meta key holding a picture's attachment id ( '' = none ).
		 * @param bool   $flat      The addresses name the term alone, not its parents ( a taxonomy registered without hierarchical rewrites ).
		 * @return array
		 */
		protected function run_terms( $taxonomy, $entity, $base, $cursor, &$job, $deadline, $image_key = '', $flat = false ) {
			global $wpdb;
			$terms = $this->ordered_terms( $taxonomy );
			$index = max( 0, (int) $cursor );
			$count = 0;
			$total = count( $terms );
			while ( $index < $total && ( 0 === $count || $this->time_left( $deadline ) ) ) {
				$term = $terms[ $index++ ];
				++$count;
				$path     = '' !== $base ? strtolower( rawurldecode( trim( $base, '/' ) . '/' . ( ( 'tag' === $entity || $flat ) ? $term->slug : $term->path ) ) ) : null;
				$existing = wp_easycart_import::map_target( $this->id(), $job['site'], $entity, $term->term_id );
				if ( $existing && $wpdb->get_var( $wpdb->prepare( 'SELECT category_id FROM ec_category WHERE category_id = %d', $existing ) ) ) {
					$this->record(
						$job,
						$entity,
						$term->term_id,
						'skipped',
						array(
							'target_id' => $existing,
							'label'     => $term->name,
						)
					);
					continue;
				}
				$parent = ( 'category' === $entity && (int) $term->parent ) ? wp_easycart_import::map_target( $this->id(), $job['site'], 'category', $term->parent ) : 0;
				$name   = wp_specialchars_decode( (string) $term->name, ENT_QUOTES );
				$found  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT category_id FROM ec_category WHERE LOWER( category_name ) = %s AND parent_id = %d ORDER BY category_id ASC LIMIT 1', strtolower( $name ), $parent ) );
				$id     = wp_easycart_product_writer::category( $name, $parent );
				if ( is_wp_error( $id ) ) {
					$this->record(
						$job,
						$entity,
						$term->term_id,
						'failed',
						array(
							'label'   => $name,
							'message' => $id->get_error_message(),
						)
					);
					continue;
				}
				if ( $found ) {
					$this->record(
						$job,
						$entity,
						$term->term_id,
						'skipped',
						array(
							'target_id' => $id,
							'label'     => $name,
							'created'   => false,
							'path'      => $path,
							'message'   => __( 'Matched a category your store already has.', 'wp-easycart' ),
						)
					);
					continue;
				}
				$columns = array();
				if ( '' !== trim( (string) $term->description ) ) {
					$columns['short_description'] = wp_kses_post( (string) $term->description );
				}
				$thumb = '' !== $image_key ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s LIMIT 1", (int) $term->term_id, $image_key ) ) : 0;
				if ( $thumb && function_exists( 'wp_get_attachment_url' ) ) {
					$url = wp_get_attachment_url( $thumb );
					if ( $url ) {
						$columns['image'] = esc_url_raw( $url );
					}
				}
				if ( $columns ) {
					$wpdb->update( 'ec_category', $columns, array( 'category_id' => (int) $id ) );
					if ( class_exists( 'wp_easycart_cache' ) ) {
						wp_easycart_cache::categories_changed();
					}
				}
				$this->record(
					$job,
					$entity,
					$term->term_id,
					'imported',
					array(
						'target_id' => $id,
						'label'     => $name,
						'path'      => $path,
					)
				);
			}
			return array(
				'cursor' => $index,
				'done'   => $index >= $total,
				'count'  => $count,
				'total'  => $total,
			);
		}

		/**
		 * Terms of a taxonomy as manufacturers ( FluentCart's brands ).
		 *
		 * @param string $taxonomy Taxonomy.
		 * @param mixed  $cursor   Index.
		 * @param array  $job      Job.
		 * @param float  $deadline Stop time.
		 * @return array
		 */
		protected function run_brand_terms( $taxonomy, $cursor, &$job, $deadline ) {
			$terms = $this->ordered_terms( $taxonomy );
			$index = max( 0, (int) $cursor );
			$count = 0;
			$total = count( $terms );
			while ( $index < $total && ( 0 === $count || $this->time_left( $deadline ) ) ) {
				$term = $terms[ $index++ ];
				++$count;
				$this->brand( wp_specialchars_decode( (string) $term->name, ENT_QUOTES ), $job, 'term:' . (int) $term->term_id );
			}
			return array(
				'cursor' => $index,
				'done'   => $index >= $total,
				'count'  => $count,
				'total'  => $total,
			);
		}

		/**
		 * A manufacturer by name, recorded once ( so undo removes it when this import made it ).
		 *
		 * @param string $name Name.
		 * @param array  $job  Job.
		 * @param string $key  Its map key ( '' = from the name ).
		 * @return int
		 */
		protected function brand( $name, &$job, $key = '' ) {
			global $wpdb;
			$name = trim( (string) $name );
			if ( '' === $name ) {
				return 0;
			}
			$lower  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name );
			$key    = '' !== $key ? $key : 'brand:' . md5( $lower );
			$mapped = wp_easycart_import::map_target( $this->id(), $job['site'], 'brand', $key );
			if ( $mapped && $wpdb->get_var( $wpdb->prepare( 'SELECT manufacturer_id FROM ec_manufacturer WHERE manufacturer_id = %d', $mapped ) ) ) {
				return $mapped;
			}
			$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT manufacturer_id FROM ec_manufacturer WHERE LOWER( `name` ) = %s ORDER BY manufacturer_id ASC LIMIT 1', $lower ) );
			$id    = wp_easycart_product_writer::manufacturer( $name );
			if ( is_wp_error( $id ) || ! $id ) {
				return 0;
			}
			$this->record(
				$job,
				'brand',
				$key,
				$found ? 'skipped' : 'imported',
				array(
					'target_id' => (int) $id,
					'label'     => $name,
					'created'   => ! $found,
				)
			);
			return (int) $id;
		}

		/**
		 * The manufacturer for a product without a brand: the store's first one, else one named after the store.
		 *
		 * @param array $job Job.
		 * @return int
		 */
		protected function default_manufacturer( &$job ) {
			global $wpdb;
			if ( ! empty( $job['state']['manufacturer'] ) && $wpdb->get_var( $wpdb->prepare( 'SELECT manufacturer_id FROM ec_manufacturer WHERE manufacturer_id = %d', (int) $job['state']['manufacturer'] ) ) ) {
				return (int) $job['state']['manufacturer'];
			}
			$id = (int) $wpdb->get_var( 'SELECT manufacturer_id FROM ec_manufacturer ORDER BY manufacturer_id ASC LIMIT 1' );
			if ( ! $id ) {
				$name = function_exists( 'get_bloginfo' ) ? wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) : '';
				$name = '' !== trim( $name ) ? $name : __( 'My store', 'wp-easycart' );
				$made = wp_easycart_product_writer::manufacturer( $name );
				if ( ! is_wp_error( $made ) && $made ) {
					$id = (int) $made;
					$this->record(
						$job,
						'brand',
						'store-default',
						'imported',
						array(
							'target_id' => $id,
							'label'     => $name,
						)
					);
				}
			}
			$job['state']['manufacturer'] = $id;
			return $id;
		}

		// ---- Products ----.

		/**
		 * Products, a batch at a time ( by id, never by offset ).
		 *
		 * @param mixed $cursor   Last post id done.
		 * @param array $job      Job.
		 * @param float $deadline Stop time.
		 * @return array
		 */
		protected function run_posts( $cursor, &$job, $deadline ) {
			global $wpdb;
			$last  = max( 0, (int) $cursor );
			$count = 0;
			$trial = ! empty( $job['trial'] );
			while ( 0 === $count || $this->time_left( $deadline ) ) {
				if ( $trial && $this->trial_count( $job ) >= wp_easycart_import::TRIAL ) {
					return array(
						'cursor' => $last,
						'done'   => true,
						'count'  => $count,
					);
				}
				$limit = $trial ? min( self::BATCH, wp_easycart_import::TRIAL - $this->trial_count( $job ) ) : self::BATCH;
				$posts = (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_name, post_content, post_excerpt, post_status, comment_status, menu_order, post_modified_gmt FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ( " . $this->status_sql( $job['settings'] ) . ' ) AND ID > %d ORDER BY ID ASC LIMIT %d', $this->post_type(), $last, $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table name from $wpdb and a fixed status list.
				if ( ! $posts ) {
					return array(
						'cursor' => $last,
						'done'   => true,
						'count'  => $count,
					);
				}
				$this->prime( wp_list_pluck( $posts, 'ID' ) );
				foreach ( $posts as $post ) {
					if ( $count > 0 && ! $this->time_left( $deadline ) ) {
						return array(
							'cursor' => $last,
							'done'   => false,
							'count'  => $count,
						);
					}
					try {
						$this->import_product( $post, $job );
					} catch ( \Throwable $e ) {
						$this->record(
							$job,
							'product',
							$post->ID,
							'failed',
							array(
								'label'   => $post->post_title,
								'message' => $e->getMessage(),
							)
						);
					}
					$last = (int) $post->ID;
					++$count;
				}
			}
			return array(
				'cursor' => $last,
				'done'   => false,
				'count'  => $count,
			);
		}

		/**
		 * The store's product a source item already is: imported before ( the map ), or one with the same SKU that no other
		 * imported item became.
		 *
		 * @param string $source_id The item's id at the source.
		 * @param string $sku       Its SKU.
		 * @param array  $job       Job.
		 * @param array  $notes     Notes ( linked ).
		 * @return int 0 = none.
		 */
		protected function existing_product( $source_id, $sku, &$job, &$notes ) {
			global $wpdb;
			$existing = wp_easycart_import::map_target( $this->id(), $job['site'], 'product', $source_id );
			if ( $existing && ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', $existing ) ) ) {
				$existing = 0; /* deleted since */
			}
			$sku = trim( (string) $sku );
			if ( ! $existing && '' !== $sku ) {
				$existing = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE model_number = %s LIMIT 1', $sku ) );
				if ( $existing && $wpdb->get_var( $wpdb->prepare( "SELECT map_id FROM ec_import_map WHERE entity = 'product' AND target_id = %d AND NOT ( source = %s AND source_site = %s AND source_id = %s ) LIMIT 1", $existing, $this->id(), $job['site'], (string) $source_id ) ) ) {
					$existing = 0; /* that SKU belongs to another imported product */
				}
				if ( $existing ) {
					$notes['linked'] = __( 'Matched a product your store already has with the same SKU.', 'wp-easycart' );
				}
			}
			return (int) $existing;
		}

		/**
		 * Save a product through the writer: a SKU another product has gets a number added, a SKU WP EasyCart can't keep is made
		 * from the name.
		 *
		 * @param array $data  The writer's data.
		 * @param array $notes Notes.
		 * @return int|WP_Error
		 */
		protected function save_product( $data, &$notes ) {
			$sku        = isset( $data['model_number'] ) ? (string) $data['model_number'] : '';
			$product_id = wp_easycart_product_writer::save( $data );
			if ( is_wp_error( $product_id ) && 'wp_easycart_model_number_taken' === $product_id->get_error_code() ) {
				$data['model_number'] = $this->free_model_number( $sku );
				/* translators: 1: SKU, 2: the SKU used instead. */
				$notes['sku'] = sprintf( __( 'Another product already uses the SKU %1$s, so this one is %2$s.', 'wp-easycart' ), $sku, $data['model_number'] );
				$product_id   = wp_easycart_product_writer::save( $data );
			}
			if ( is_wp_error( $product_id ) && 'wp_easycart_model_number' === $product_id->get_error_code() ) {
				unset( $data['model_number'] );
				/* translators: %s: SKU. */
				$notes['sku'] = sprintf( __( 'The SKU %s uses characters WP EasyCart’s SKUs don’t, so it was not copied.', 'wp-easycart' ), $sku );
				$product_id   = wp_easycart_product_writer::save( $data );
			}
			return is_wp_error( $product_id ) ? $product_id : (int) $product_id;
		}

		/**
		 * A SKU no product uses, made from one that is taken.
		 *
		 * @param string $sku SKU.
		 * @return string
		 */
		protected function free_model_number( $sku ) {
			global $wpdb;
			for ( $i = 2; $i < 1000; $i++ ) {
				$try = substr( $sku, 0, 240 ) . '-' . $i;
				if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE model_number = %s', $try ) ) ) {
					return $try;
				}
			}
			return substr( $sku, 0, 230 ) . '-' . wp_rand( 100000, 999999 );
		}

		/**
		 * The product's categories ( an update keeps the categories the store added itself ).
		 *
		 * @param int   $product_id   EasyCart product.
		 * @param int[] $category_ids Its imported categories.
		 * @param bool  $existing     An update.
		 * @param array $job          Job.
		 */
		protected function save_categories( $product_id, $category_ids, $existing, &$job ) {
			global $wpdb;
			$category_ids = array_values( array_filter( array_map( 'intval', (array) $category_ids ) ) );
			if ( ! $category_ids && ! $existing ) {
				return;
			}
			$keep = array();
			if ( $existing ) {
				$imported = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT target_id FROM ec_import_map WHERE source = %s AND source_site = %s AND entity IN ( 'category', 'tag' )", $this->id(), $job['site'] ) ) );
				foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT category_id FROM ec_categoryitem WHERE product_id = %d', $product_id ) ) as $current ) {
					if ( ! in_array( (int) $current, $imported, true ) ) {
						$keep[] = (int) $current;
					}
				}
			}
			wp_easycart_product_writer::set_categories( $product_id, array_merge( $category_ids, $keep ) );
		}

		/**
		 * A note about the whole import ( a store setting the other plugin had that WP EasyCart does another way ): one report row
		 * a run.
		 *
		 * @param array  $job     Job.
		 * @param string $key     Note key.
		 * @param string $label   What it is about.
		 * @param string $message The note.
		 */
		protected function notice( &$job, $key, $label, $message ) {
			if ( ! empty( $job['state'][ 'noticed_' . $key ] ) ) {
				return;
			}
			$job['state'][ 'noticed_' . $key ] = true;
			$this->record(
				$job,
				'notice',
				$key . ':' . (int) $job['id'],
				'skipped',
				array(
					'label'   => $label,
					'created' => false,
					'message' => $message,
				)
			);
		}

		// ---- Files ----.

		/**
		 * The file on this server behind a download address: under uploads, wp-content or the site's address, or an absolute path, and
		 * only inside WordPress's own folders ( as EDD serves its files ).
		 *
		 * @param string $url Address or path.
		 * @return string '' when it is not a readable local file.
		 */
		protected function local_path( $url ) {
			$url = trim( (string) $url );
			if ( '' === $url || false !== strpos( $url, '..' ) ) {
				return '';
			}
			$maps = array();
			if ( function_exists( 'wp_upload_dir' ) ) {
				$uploads                              = wp_upload_dir( null, false );
				$maps[ (string) $uploads['baseurl'] ] = (string) $uploads['basedir'];
			}
			if ( function_exists( 'content_url' ) && defined( 'WP_CONTENT_DIR' ) ) {
				$maps[ content_url() ] = WP_CONTENT_DIR;
			}
			if ( function_exists( 'site_url' ) && defined( 'ABSPATH' ) ) {
				$maps[ site_url() ] = rtrim( ABSPATH, '/\\' );
			}
			$path = '';
			foreach ( $maps as $base => $dir ) {
				foreach ( array( $base, set_url_scheme( $base, 'https' ), set_url_scheme( $base, 'http' ) ) as $try ) {
					if ( '' !== $try && 0 === strpos( $url, $try . '/' ) ) {
						$path = $dir . rawurldecode( (string) strtok( substr( $url, strlen( $try ) ), '?' ) );
						break 2;
					}
				}
			}
			if ( '' === $path && ! preg_match( '#^[a-z]+://#i', $url ) && 0 !== strpos( $url, '//' ) ) {
				$path = $url; /* an absolute path on this server */
			}
			if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
				return '';
			}
			/* Only files under uploads or wp-content, the folders EDD hands files out from. */
			$real  = realpath( $path );
			$roots = array();
			if ( isset( $uploads['basedir'] ) ) {
				$roots[] = (string) $uploads['basedir'];
			}
			if ( defined( 'WP_CONTENT_DIR' ) ) {
				$roots[] = WP_CONTENT_DIR;
			}
			foreach ( $roots as $dir ) {
				$root = realpath( $dir );
				if ( $real && $root && 0 === strpos( $real, rtrim( $root, '/\\' ) . DIRECTORY_SEPARATOR ) ) {
					return $real;
				}
			}
			return '';
		}

		/**
		 * Copy a file into the store's downloads folder, once ( the same name again is the same file ).
		 *
		 * @param string $url    The other plugin's address or path for it.
		 * @param string $prefix Name prefix ( edd-12- ).
		 * @param string $name   The file's name there ( '' = from the address ).
		 * @param string $store_as The name to keep a file on this server under ( '' = its own name ).
		 * @return string|WP_Error The stored file name.
		 */
		protected function copy_download( $url, $prefix, $name = '', $store_as = '' ) {
			$path = $this->local_path( $url );
			if ( '' === $path ) {
				$host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
				$own  = array( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ), strtolower( (string) wp_parse_url( site_url(), PHP_URL_HOST ) ) );
				if ( preg_match( '#^https?://#i', (string) $url ) && '' !== $host && ! in_array( $host, $own, true ) ) {
					/* A file kept on another site ( Dropbox, a CDN ): copied from its address. */
					$stored = wp_easycart_product_writer::store_download( (string) $url, '' !== $name ? $name : '' );
					return is_wp_error( $stored ) ? $stored : (string) $stored;
				}
				return new WP_Error( 'wp_easycart_import_file', __( 'The file is not on this server', 'wp-easycart' ) );
			}
			$folder = wp_easycart_product_writer::download_folder();
			$file   = wp_easycart_product_writer::download_file_name( $prefix . ( '' !== $store_as ? wp_basename( $store_as ) : wp_basename( $path ) ) );
			if ( '' === $file ) {
				return new WP_Error( 'wp_easycart_import_file', __( 'That file type cannot be a download', 'wp-easycart' ) );
			}
			if ( '' === $folder || ( ! is_dir( $folder ) && ! wp_mkdir_p( $folder ) ) ) {
				return new WP_Error( 'wp_easycart_import_file', __( 'The downloads folder could not be made', 'wp-easycart' ) );
			}
			if ( file_exists( $folder . '/' . $file ) && filesize( $folder . '/' . $file ) === filesize( $path ) ) {
				return $file;
			}
			if ( ! @copy( $path, $folder . '/' . $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed copy is reported in the note.
				return new WP_Error( 'wp_easycart_import_file', __( 'The file could not be copied', 'wp-easycart' ) );
			}
			return $file;
		}

		/**
		 * A product whose files differ by choice: its choices as a required modifier ( a dropdown ) whose choices add the difference
		 * to the price and each carry its own file ( WP EasyCart gives a variation set's choices no files of their own ).
		 *
		 * An update takes the product's own modifiers away first, so they are never doubled, and the product's variation sets go.
		 *
		 * @param int    $product_id EasyCart product.
		 * @param string $name       The modifier's name.
		 * @param float  $base       The product's price ( the lowest choice's ).
		 * @param array  $choices    list of array( name, price, file ( a stored download name, '' = none ), replace ( the file
		 *                           takes the product's file's place: true when the product has no file of its own ) ).
		 * @return int|WP_Error Option set id.
		 */
		protected function file_choices( $product_id, $name, $base, $choices ) {
			global $wpdb;
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_id FROM ec_option WHERE owner_product_id = %d AND option_type NOT IN ( 'basic-combo', 'basic-swatch' )", $product_id ) ) as $option_id ) {
				wp_easycart_product_writer::detach_modifier( $product_id, (int) $option_id );
			}
			wp_easycart_product_writer::save_options( $product_id, array() );
			$items   = array();
			$seen    = array();
			$choices = array_values( (array) $choices );
			foreach ( $choices as $index => $choice ) {
				/* Two choices of one name would be one ( the writer keeps a name once ), and the files would shift. */
				$item_name = trim( (string) $choice['name'] );
				$lower     = function_exists( 'mb_strtolower' ) ? mb_strtolower( $item_name ) : strtolower( $item_name );
				if ( isset( $seen[ $lower ] ) ) {
					$item_name .= ' ( ' . ( $index + 1 ) . ' )';
					$lower      = function_exists( 'mb_strtolower' ) ? mb_strtolower( $item_name ) : strtolower( $item_name );
				}
				$seen[ $lower ] = true;
				$items[]        = array(
					'name'  => $item_name,
					'price' => max( 0, round( (float) $choice['price'] - (float) $base, 2 ) ),
				);
			}
			$option_id = wp_easycart_product_writer::add_owned_modifier(
				$product_id,
				array(
					'name'     => $name,
					'type'     => 'combo',
					'required' => true,
					'items'    => $items,
				)
			);
			if ( is_wp_error( $option_id ) ) {
				return $option_id;
			}
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT optionitem_id, optionitem_name FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order ASC, optionitem_id ASC', (int) $option_id ) );
			foreach ( $choices as $index => $choice ) {
				if ( ! isset( $rows[ $index ] ) ) {
					break;
				}
				$file    = (string) $choice['file'];
				$columns = array(
					'optionitem_download_override_file' => class_exists( 'wp_easycart_option_set_writer' ) ? wp_easycart_option_set_writer::download_text_to_field( ! empty( $choice['replace'] ) ? $file : '', 'override' ) : '',
					'optionitem_download_addition_file' => class_exists( 'wp_easycart_option_set_writer' ) ? wp_easycart_option_set_writer::download_text_to_field( empty( $choice['replace'] ) ? $file : '', 'additional' ) : '',
					/* A choice with nothing to download, on a product that has no file for every choice, hands nothing out. */
					'optionitem_allow_download'         => ( '' === $file && ! empty( $choice['replace'] ) ) ? 0 : 1,
				);
				$wpdb->update( 'ec_optionitem', $columns, array( 'optionitem_id' => (int) $rows[ $index ]->optionitem_id ) );
			}
			wp_cache_delete( 'wpeasycart-optionset-optionitems-' . (int) $option_id, 'wpeasycart-options' );
			wp_easycart_product_writer::flush_cache( $product_id );
			return (int) $option_id;
		}

		/**
		 * Every phase is done: the old address bases and the redirects choice.
		 *
		 * @param array $job Job.
		 */
		public function finish( &$job ) {
			wp_easycart_import::redirect_bases( $this->address_bases() );
			update_option( wp_easycart_import::REDIRECTS_OPTION, '0' === $this->field( $job['settings'], 'redirects', '1' ) ? '0' : '1', false );
			if ( '' !== $this->plugin_file() && function_exists( 'is_plugin_active' ) && ! is_plugin_active( $this->plugin_file() ) ) {
				update_option( self::FLUSH_OPTION, 1, false ); /* imported after the plugin was switched off: its rules may still be there */
			}
		}

		// ---- Old addresses once the plugin is off ----.

		/**
		 * Option: the rewrite rules are made again on the next request ( a source's plugin was switched off ).
		 */
		const FLUSH_OPTION = 'wp_easycart_import_flush_rules';

		/**
		 * The other plugin's main file ( folder/file.php ), '' = none.
		 *
		 * @return string
		 */
		protected function plugin_file() {
			return '';
		}

		/**
		 * Action deactivated_plugin: WordPress keeps a switched-off plugin's rewrite rules until something makes them again, and a
		 * request for one of its old addresses ( /item/<slug>/ ) then matches a rule whose post type is gone: WordPress answers the
		 * home page with a 200, never a 404, so the import's redirect never runs. Once a store imported from that plugin with
		 * redirects on, the rules are made again on the next request ( this one still has the plugin loaded ).
		 *
		 * @param string $plugin The plugin switched off.
		 */
		public static function plugin_switched_off( $plugin ) {
			global $wpdb;
			if ( ! class_exists( 'wp_easycart_import' ) || ! wp_easycart_import::ready() || ! wp_easycart_import::redirects_on() ) {
				return;
			}
			foreach ( wp_easycart_import::sources() as $id => $source ) {
				if ( $source instanceof self && $plugin === $source->plugin_file() && $wpdb->get_var( $wpdb->prepare( 'SELECT map_id FROM ec_import_map WHERE source = %s AND source_path IS NOT NULL LIMIT 1', $id ) ) ) {
					update_option( self::FLUSH_OPTION, 1, false );
					return;
				}
			}
		}

		/**
		 * Action wp_loaded: make the rules again once, when a source's plugin was switched off ( every post type is registered by then ).
		 */
		public static function flush_if_asked() {
			if ( get_option( self::FLUSH_OPTION ) ) {
				delete_option( self::FLUSH_OPTION );
				flush_rewrite_rules( false );
			}
		}
	}

	add_action( 'deactivated_plugin', array( 'wp_easycart_import_site_source', 'plugin_switched_off' ) );
	add_action( 'wp_loaded', array( 'wp_easycart_import_site_source', 'flush_if_asked' ) );

endif;
