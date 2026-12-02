<?php
/**
 * WP EasyCart import: what sources read through another platform's API share ( 6.0.9, PR 7 of the importers plan ).
 *
 * A pasted key is kept only for the import it is pasted for ( D5 ): through a trial for the full run that follows, deleted when a full
 * run ends or a run is cancelled, else after a day; it is sent only to that platform. The catalog helpers write products the way the
 * Ecwid import does: matched by the map or the SKU, brands as manufacturers, pictures copied into the Media Library once per address
 * ( D2 ), variation sets with their variations, modifiers and questions ( D14 ), categories, a GTIN for Search & AI. Customers and
 * past orders go through wp_easycart_import_history.
 *
 * @package WP EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_import_api_source' ) ) :

	/**
	 * An import source that reads another platform's API with a key.
	 */
	abstract class wp_easycart_import_api_source extends wp_easycart_import_source {

		/** How long a pasted key is kept when no run uses it. */
		const KEY_SECONDS = 86400;

		/**
		 * The option that keeps the connection.
		 *
		 * @return string
		 */
		abstract protected function option_name();

		/**
		 * The platform's name in words ( Shopify ).
		 *
		 * @return string
		 */
		public function platform() {
			return $this->label();
		}

		// ---- The key ( D5 ) ----.

		/**
		 * What the connection keeps ( token, account, name, currency, checked, expires, and the platform's own keys ).
		 *
		 * @return array
		 */
		public function saved() {
			$saved = get_option( $this->option_name(), array() );
			return array_merge(
				array(
					'token'    => '',
					'account'  => '',
					'name'     => '',
					'currency' => '',
					'checked'  => 0,
					'expires'  => 0,
				),
				is_array( $saved ) ? $saved : array()
			);
		}

		/**
		 * Keep a connection ( a day, or for the run it is used by ).
		 *
		 * @param array $data Connection.
		 */
		protected function save_key( $data ) {
			$data['checked']   = time();
			$data['expires']   = time() + self::KEY_SECONDS;
			$data['after_run'] = (int) get_option( wp_easycart_import::SEQ_OPTION, 0 ); /* runs numbered above this one may use it */
			update_option( $this->option_name(), $data, false );
		}

		/**
		 * The key may still be used: while a run of this source is open; not once a run started after it was pasted has ended as a
		 * full run or was stopped; otherwise for a day.
		 *
		 * @return bool
		 */
		public function key_live() {
			$saved = $this->saved();
			if ( '' === (string) $saved['token'] && empty( $saved['secret'] ) ) {
				return false;
			}
			$job = wp_easycart_import::job();
			if ( $job && $this->id() === $job['source'] && wp_easycart_import::is_open( $job ) ) {
				return true;
			}
			foreach ( wp_easycart_import::runs() as $run ) {
				if ( $this->id() !== $run['source'] || (int) $run['id'] <= (int) ( isset( $saved['after_run'] ) ? $saved['after_run'] : PHP_INT_MAX ) ) {
					continue; /* a run from before the key was pasted */
				}
				if ( 'done' !== $run['status'] || empty( $run['trial'] ) ) {
					$this->drop_key(); /* a full run ended, or a run was stopped: the key goes from the database too */
					return false;
				}
			}
			if ( time() >= (int) $saved['expires'] ) {
				$this->drop_key();
				return false;
			}
			return true;
		}

		/**
		 * What stays once the key goes: which store it was, never a secret ( the report's links name the store ).
		 *
		 * @return string[]
		 */
		protected function kept_after_key() {
			return array( 'account', 'name', 'domain' );
		}

		/**
		 * Forget the key ( the store it named stays, for the report ).
		 */
		public function drop_key() {
			$keep = array_filter( array_intersect_key( $this->saved(), array_flip( $this->kept_after_key() ) ), 'strlen' );
			if ( $keep ) {
				update_option( $this->option_name(), $keep, false );
			} else {
				delete_option( $this->option_name() );
			}
		}

		/**
		 * Disconnect ( forget the key and the store ).
		 *
		 * @return array message.
		 */
		public function disconnect() {
			$this->drop_key();
			delete_option( $this->option_name() );
			/* translators: %s: platform name. */
			return array( 'message' => sprintf( __( 'Disconnected from %s. What you imported stays.', 'wp-easycart' ), $this->platform() ) );
		}

		/**
		 * Do a next step.
		 *
		 * @param string $action disconnect.
		 * @return array|WP_Error message.
		 */
		public function next_action( $action ) {
			if ( 'disconnect' === $action ) {
				return $this->disconnect();
			}
			return new WP_Error( 'wp_easycart_import_step', __( 'That step is not available.', 'wp-easycart' ) );
		}

		/**
		 * The report's step about the key made on the platform: delete it there once the import is done, forget it here.
		 *
		 * @param string $title Title.
		 * @param string $text  Words.
		 * @param string $url   The platform's page for it ( '' = none ).
		 * @param string $label The link's words.
		 * @return array
		 */
		protected function key_step( $title, $text, $url, $label ) {
			$actions = array();
			if ( '' !== $url ) {
				$actions[] = array(
					'label'    => $label,
					'url'      => $url,
					'external' => true,
				);
			}
			$saved = $this->saved();
			if ( '' !== (string) $saved['token'] || ! empty( $saved['secret'] ) ) {
				$actions[] = array(
					'label' => __( 'Forget the key here', 'wp-easycart' ),
					'do'    => 'disconnect',
				);
			}
			return array(
				'key'     => 'platform-key',
				'state'   => 'todo',
				'title'   => $title,
				'text'    => $text,
				'actions' => $actions,
			);
		}

		/**
		 * A full run ends: the key goes ( D5 ).
		 *
		 * @param array $job Job.
		 */
		protected function finish_key( $job ) {
			if ( empty( $job['trial'] ) ) {
				$this->drop_key();
			}
		}

		// ---- Requests ----.

		/**
		 * A request to the platform, answered as array( status, data, headers ) or WP_Error.
		 *
		 * @param string $method  GET | POST.
		 * @param string $url     Address.
		 * @param array  $headers Headers.
		 * @param mixed  $body    Body ( an array is sent as JSON ).
		 * @return array|WP_Error
		 */
		protected function http( $method, $url, $headers = array(), $body = null ) {
			$args = array(
				'method'  => $method,
				'headers' => array_merge( array( 'Accept' => 'application/json' ), $headers ),
				'timeout' => 25,
			);
			if ( null !== $body ) {
				if ( is_array( $body ) && ( ! isset( $args['headers']['Content-Type'] ) || false !== strpos( $args['headers']['Content-Type'], 'json' ) ) ) {
					$args['headers']['Content-Type'] = 'application/json';
					$body                            = wp_json_encode( $body );
				}
				$args['body'] = $body;
			}
			$response = wp_remote_request( $url, $args );
			if ( is_wp_error( $response ) ) {
				/* translators: 1: platform name, 2: the network error. */
				return new WP_Error( 'wp_easycart_import_http', sprintf( __( '%1$s did not answer ( %2$s ). Press Resume to try again.', 'wp-easycart' ), $this->platform(), wp_strip_all_tags( $response->get_error_message() ) ), array( 'status' => 0 ) );
			}
			return array(
				'status'   => (int) wp_remote_retrieve_response_code( $response ),
				'data'     => json_decode( (string) wp_remote_retrieve_body( $response ) ),
				'body'     => (string) wp_remote_retrieve_body( $response ),
				'response' => $response,
			);
		}

		/**
		 * A slice that met an error: wait when the platform asked for a break, else pause with its words.
		 *
		 * @param WP_Error $error  Error.
		 * @param mixed    $cursor Cursor.
		 * @param int      $count  Items done in the slice.
		 * @return array
		 */
		protected function failed_slice( $error, $cursor, $count = 0 ) {
			$data = $error->get_error_data();
			if ( is_array( $data ) && ! empty( $data['wait'] ) ) {
				return array(
					'cursor' => $cursor,
					'done'   => false,
					'count'  => $count,
					'wait'   => (int) $data['wait'],
				);
			}
			return array(
				'cursor' => $cursor,
				'done'   => false,
				'count'  => $count,
				'error'  => $error->get_error_message(),
			);
		}

		/**
		 * A private folder for files an import downloads ( a bulk export ), kept out of reach of the web.
		 *
		 * @return string '' when none can be made.
		 */
		protected function work_dir() {
			if ( defined( 'EC_PLUGIN_DATA_DIRECTORY' ) && is_dir( EC_PLUGIN_DATA_DIRECTORY ) ) {
				$dir = EC_PLUGIN_DATA_DIRECTORY . '/import';
			} else {
				$uploads = wp_upload_dir( null, false );
				if ( empty( $uploads['basedir'] ) ) {
					return '';
				}
				$dir = rtrim( $uploads['basedir'], '/\\' ) . '/wp-easycart-import';
			}
			if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
				return '';
			}
			if ( class_exists( 'wp_easycart_customer_uploads' ) ) {
				wp_easycart_customer_uploads::ensure_protected( $dir, 'uploads' );
			}
			return $dir;
		}

		// ---- Units ----.

		/**
		 * The store's weight unit ( lb | kg | oz | g ).
		 *
		 * @return string
		 */
		protected function store_weight_unit() {
			return class_exists( 'wp_easycart_packages' ) ? (string) wp_easycart_packages::units()['weight'] : ( 'kgs' === get_option( 'ec_option_paypal_weight_unit' ) ? 'kg' : 'lb' );
		}

		/**
		 * A weight in the store's unit.
		 *
		 * @param mixed  $value Weight.
		 * @param string $from  lb | kg | oz | g.
		 * @return float|null
		 */
		protected function weight_in_store( $value, $from ) {
			if ( null === $value || '' === $value || ! is_numeric( $value ) ) {
				return null;
			}
			$value = (float) $value;
			if ( class_exists( 'wp_easycart_packages' ) ) {
				$value = wp_easycart_packages::convert( $value, $from, $this->store_weight_unit() );
			}
			return round( max( 0, $value ), 4 );
		}

		/**
		 * A size in the store's unit.
		 *
		 * @param mixed  $value Size.
		 * @param string $from  in | cm.
		 * @return float|null
		 */
		protected function size_in_store( $value, $from ) {
			if ( null === $value || '' === $value || ! is_numeric( $value ) || (float) $value <= 0 ) {
				return null;
			}
			$metric = (bool) get_option( 'ec_option_enable_metric_unit_display' );
			$value  = (float) $value;
			if ( 'in' === $from && $metric ) {
				$value *= 2.54;
			} elseif ( 'cm' === $from && ! $metric ) {
				$value /= 2.54;
			}
			return round( $value, 3 );
		}

		// ---- Catalog ----.

		/**
		 * The store's name, for the manufacturer a store without one gets.
		 *
		 * @return string
		 */
		protected function store_name() {
			$name = trim( (string) $this->saved()['name'] );
			if ( '' === $name ) {
				$name = function_exists( 'get_bloginfo' ) ? wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) : '';
			}
			return '' !== trim( $name ) ? $name : __( 'My store', 'wp-easycart' );
		}

		/**
		 * A brand as a manufacturer ( one per name, any case ).
		 *
		 * @param string $name Brand.
		 * @param array  $job  Job.
		 * @return int
		 */
		protected function brand( $name, &$job ) {
			global $wpdb;
			$name = trim( wp_specialchars_decode( (string) $name, ENT_QUOTES ) );
			if ( '' === $name ) {
				return $this->default_manufacturer( $job );
			}
			$lower  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name );
			$key    = 'brand:' . md5( $lower );
			$mapped = wp_easycart_import::map_target( $this->id(), $job['site'], 'brand', $key );
			if ( $mapped && $wpdb->get_var( $wpdb->prepare( 'SELECT manufacturer_id FROM ec_manufacturer WHERE manufacturer_id = %d', $mapped ) ) ) {
				return $mapped;
			}
			$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT manufacturer_id FROM ec_manufacturer WHERE LOWER( `name` ) = %s ORDER BY manufacturer_id ASC LIMIT 1', $lower ) );
			$id    = wp_easycart_product_writer::manufacturer( $name );
			if ( is_wp_error( $id ) || ! $id ) {
				return $this->default_manufacturer( $job );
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
		 * The manufacturer a product without a brand gets ( the store's first, else one named for the store ).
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
				$name = $this->store_name();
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

		/**
		 * A free SKU close to one already taken.
		 *
		 * @param string $sku SKU.
		 * @return string
		 */
		protected function free_model_number( $sku ) {
			global $wpdb;
			for ( $i = 2; $i < 100; $i++ ) {
				$try = substr( $sku, 0, 40 ) . '-' . $i;
				if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE model_number = %s', $try ) ) ) {
					return $try;
				}
			}
			return substr( $sku, 0, 30 ) . '-' . wp_generate_password( 6, false );
		}

		/**
		 * The product a source item became before ( the map ), else one with its SKU no other import owns.
		 *
		 * @param string $source_id Source id.
		 * @param string $sku       SKU.
		 * @param array  $job       Job.
		 * @param array  $notes     Notes.
		 * @return int
		 */
		protected function existing_product( $source_id, $sku, &$job, &$notes ) {
			global $wpdb;
			$existing = wp_easycart_import::map_target( $this->id(), $job['site'], 'product', $source_id );
			if ( $existing && ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', $existing ) ) ) {
				$existing = 0; /* deleted since */
			}
			if ( ! $existing && '' !== $sku ) {
				$existing = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE model_number = %s LIMIT 1', $sku ) );
				if ( $existing && $wpdb->get_var( $wpdb->prepare( "SELECT map_id FROM ec_import_map WHERE entity = 'product' AND target_id = %d AND NOT ( source = %s AND source_site = %s AND source_id = %s ) LIMIT 1", $existing, $this->id(), $job['site'], $source_id ) ) ) {
					$existing = 0; /* that SKU belongs to another imported product */
				}
				if ( $existing ) {
					$notes['linked'] = __( 'Matched a product your store already has with the same SKU.', 'wp-easycart' );
				}
			}
			return (int) $existing;
		}

		/**
		 * Save a product through the product writer ( a taken or unusable SKU tried again ).
		 *
		 * @param array  $data  Product data.
		 * @param string $sku   The platform's SKU.
		 * @param array  $notes Notes.
		 * @return int|WP_Error
		 */
		protected function write_product( $data, $sku, &$notes ) {
			$product_id = wp_easycart_product_writer::save( $data );
			if ( is_wp_error( $product_id ) && 'wp_easycart_model_number_taken' === $product_id->get_error_code() ) {
				$taken                = $data['model_number'];
				$data['model_number'] = $this->free_model_number( $taken );
				/* translators: 1: SKU, 2: the SKU used instead. */
				$notes['sku'] = sprintf( __( 'Another product already uses the SKU %1$s, so this one is %2$s.', 'wp-easycart' ), $taken, $data['model_number'] );
				$product_id   = wp_easycart_product_writer::save( $data );
			}
			if ( is_wp_error( $product_id ) && 'wp_easycart_model_number' === $product_id->get_error_code() ) {
				unset( $data['model_number'] );
				/* translators: 1: platform name, 2: SKU. */
				$notes['sku'] = sprintf( __( '%1$s’s SKU %2$s uses characters WP EasyCart’s SKUs don’t, so it was not copied.', 'wp-easycart' ), $this->platform(), $sku );
				$product_id   = wp_easycart_product_writer::save( $data );
			}
			return $product_id;
		}

		/**
		 * The product's pictures, copied into the Media Library once per address ( D2 ).
		 *
		 * @param int    $product_id Product.
		 * @param array  $images     list of array( url, alt ), the main one first.
		 * @param string $label      Product name.
		 * @param array  $notes      Notes.
		 * @return int[] Attachment ids.
		 */
		protected function save_images( $product_id, $images, $label, &$notes ) {
			$ids    = array();
			$failed = 0;
			foreach ( $images as $image ) {
				$url = isset( $image['url'] ) ? esc_url_raw( (string) $image['url'] ) : '';
				if ( '' === $url ) {
					continue;
				}
				$attachment = wp_easycart_product_writer::attachment( $url, $product_id, $label );
				if ( is_wp_error( $attachment ) || ! $attachment ) {
					++$failed;
					continue;
				}
				$attachment = (int) $attachment;
				if ( in_array( $attachment, $ids, true ) ) {
					continue;
				}
				$ids[] = $attachment;
				$alt   = isset( $image['alt'] ) ? trim( wp_strip_all_tags( (string) $image['alt'] ) ) : '';
				if ( '' !== $alt && '' === (string) get_post_meta( $attachment, '_wp_attachment_image_alt', true ) ) {
					update_post_meta( $attachment, '_wp_attachment_image_alt', $alt );
				}
			}
			if ( $ids ) {
				wp_easycart_product_writer::set_images( $product_id, $ids );
			}
			if ( $failed ) {
				/* translators: 1: number of pictures, 2: platform name. */
				$notes['images'] = sprintf( _n( '%1$d picture could not be copied from %2$s.', '%1$d pictures could not be copied from %2$s.', $failed, 'wp-easycart' ), $failed, $this->platform() );
			}
			return $ids;
		}

		/**
		 * The product's categories ( imported ones by the map; on an update, categories the store added itself stay ).
		 *
		 * @param int   $product_id Product.
		 * @param array $source_ids The platform's category ids.
		 * @param bool  $existing   An update.
		 * @param array $job        Job.
		 */
		protected function save_categories( $product_id, $source_ids, $existing, &$job ) {
			global $wpdb;
			$category_ids = array();
			foreach ( (array) $source_ids as $source_id ) {
				$category_ids[] = wp_easycart_import::map_target( $this->id(), $job['site'], 'category', (string) $source_id );
			}
			$category_ids = array_values( array_unique( array_filter( $category_ids ) ) );
			if ( ! $category_ids && ! $existing ) {
				return;
			}
			$keep = array();
			if ( $existing ) {
				$imported = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT target_id FROM ec_import_map WHERE source = %s AND source_site = %s AND entity = 'category'", $this->id(), $job['site'] ) ) );
				foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT category_id FROM ec_categoryitem WHERE product_id = %d', $product_id ) ) as $current ) {
					if ( ! in_array( (int) $current, $imported, true ) ) {
						$keep[] = (int) $current;
					}
				}
			}
			wp_easycart_product_writer::set_categories( $product_id, array_merge( $category_ids, $keep ) );
		}

		/**
		 * A category through the catalog writer ( its parent by the map ), recorded.
		 *
		 * @param array  $job       Job.
		 * @param string $source_id Source id.
		 * @param array  $category  name, parent ( source id ), description, image, active, path.
		 */
		protected function import_category( &$job, $source_id, $category ) {
			$name = trim( wp_specialchars_decode( isset( $category['name'] ) ? (string) $category['name'] : '', ENT_QUOTES ) );
			if ( '' === $name ) {
				return;
			}
			$existing = wp_easycart_import::map_target( $this->id(), $job['site'], 'category', $source_id );
			if ( $existing && 'update' !== $this->field( $job['settings'], 'existing', 'skip' ) ) {
				$this->record(
					$job,
					'category',
					$source_id,
					'skipped',
					array(
						'target_id' => $existing,
						'label'     => $name,
						'created'   => false,
					)
				);
				return;
			}
			$data = array(
				'category_id' => (int) $existing,
				'name'        => $name,
				'parent_id'   => ! empty( $category['parent'] ) ? wp_easycart_import::map_target( $this->id(), $job['site'], 'category', (string) $category['parent'] ) : 0,
				'is_active'   => ! isset( $category['active'] ) || ! empty( $category['active'] ),
				'description' => isset( $category['description'] ) ? wp_kses_post( (string) $category['description'] ) : '',
			);
			if ( ! empty( $category['image'] ) ) {
				$attachment = wp_easycart_product_writer::attachment( (string) $category['image'], 0, $name );
				if ( ! is_wp_error( $attachment ) && $attachment ) {
					$data['image'] = (string) wp_get_attachment_url( (int) $attachment );
				}
			}
			$category_id = wp_easycart_catalog_writer::save_category( $data );
			if ( is_wp_error( $category_id ) ) {
				$this->record(
					$job,
					'category',
					$source_id,
					'failed',
					array(
						'label'   => $name,
						'message' => $category_id->get_error_message(),
					)
				);
				return;
			}
			$this->record(
				$job,
				'category',
				$source_id,
				$existing ? 'updated' : 'imported',
				array(
					'target_id' => (int) $category_id,
					'label'     => $name,
					'path'      => isset( $category['path'] ) ? (string) $category['path'] : null,
				)
			);
		}

		/**
		 * A GTIN for Search & AI ( the store's own stays ).
		 *
		 * @param int    $product_id Product.
		 * @param string $gtin       GTIN.
		 */
		protected function save_gtin( $product_id, $gtin ) {
			global $wpdb;
			$gtin = preg_replace( '/\D+/', '', (string) $gtin );
			if ( ! in_array( strlen( $gtin ), array( 8, 12, 13, 14 ), true ) ) {
				return;
			}
			$raw        = $wpdb->get_var( $wpdb->prepare( 'SELECT attribute_value FROM ec_product_google_attributes WHERE product_id = %d', $product_id ) );
			$attributes = json_decode( (string) $raw, true );
			$attributes = is_array( $attributes ) ? $attributes : array();
			if ( ! empty( $attributes['gtin'] ) ) {
				return;
			}
			$attributes['gtin']              = $gtin;
			$attributes['identifier_exists'] = 'yes';
			$json                            = (string) wp_json_encode( $attributes );
			if ( null !== $raw ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product_google_attributes SET attribute_value = %s WHERE product_id = %d', $json, $product_id ) );
			} else {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_product_google_attributes( product_id, attribute_value ) VALUES( %d, %s )', $product_id, $json ) );
			}
		}

		/**
		 * Variation sets and their variations.
		 *
		 * @param int   $product_id Product.
		 * @param array $sets       list of array( name, type basic-combo | basic-swatch, items => list of array( name, price, swatch ) ).
		 * @param array $variants   list of array( choices => set name => choice name, sku, price, quantity, tracking, weight, cost,
		 *                          image, enabled ).
		 * @param array $notes      Notes.
		 */
		protected function save_variation_sets( $product_id, $sets, $variants, &$notes ) {
			global $wpdb;
			if ( count( $sets ) > 5 ) {
				/* translators: %s: option names. */
				$notes['options'] = sprintf( __( 'A product has at most five variation sets: %s left out.', 'wp-easycart' ), implode( ', ', wp_list_pluck( array_slice( $sets, 5 ), 'name' ) ) );
				$sets             = array_slice( $sets, 0, 5 );
			}
			$write = array();
			$slots = array();
			foreach ( $sets as $set ) {
				$items = array();
				foreach ( $set['items'] as $item ) {
					$row = array(
						'key'   => (string) $item['name'],
						'name'  => (string) $item['name'],
						'price' => isset( $item['price'] ) ? (float) $item['price'] : 0,
					);
					if ( ! empty( $item['swatch'] ) ) {
						$row['swatch'] = (string) $item['swatch'];
					}
					$items[] = $row;
				}
				if ( ! $items ) {
					continue;
				}
				$write[] = array(
					'name'  => (string) $set['name'],
					'label' => (string) $set['name'],
					'type'  => isset( $set['type'] ) ? (string) $set['type'] : 'basic-combo',
					'items' => $items,
				);
				$slots[] = (string) $set['name'];
			}
			$saved = wp_easycart_product_writer::save_options( $product_id, $write );
			if ( is_wp_error( $saved ) ) {
				$notes['variations'] = $saved->get_error_message();
				return;
			}
			if ( ! $write || ! $variants ) {
				return;
			}
			$rows        = array();
			$per_variant = false;
			$unmatched   = 0;
			foreach ( $variants as $variant ) {
				$items = array();
				foreach ( (array) $variant['choices'] as $set_name => $value ) {
					$slot = array_search( (string) $set_name, $slots, true );
					if ( false === $slot ) {
						continue;
					}
					$map   = isset( $saved['items'][ $slot + 1 ] ) ? (array) $saved['items'][ $slot + 1 ] : array();
					$found = isset( $map[ (string) $value ] ) ? (int) $map[ (string) $value ] : 0;
					if ( ! $found ) {
						foreach ( $map as $key => $item_id ) {
							if ( 0 === strcasecmp( (string) $key, (string) $value ) ) {
								$found = (int) $item_id;
								break;
							}
						}
					}
					if ( $found ) {
						$items[ $slot + 1 ] = $found;
					}
				}
				if ( count( $items ) !== count( $slots ) ) {
					++$unmatched;
					continue;
				}
				$row = array(
					'items'    => $items,
					'sku'      => isset( $variant['sku'] ) ? (string) $variant['sku'] : '',
					'enabled'  => ! isset( $variant['enabled'] ) || ! empty( $variant['enabled'] ),
					'tracking' => ! empty( $variant['tracking'] ),
					'quantity' => isset( $variant['quantity'] ) ? max( 0, (int) $variant['quantity'] ) : 0,
				);
				if ( ! empty( $variant['tracking'] ) ) {
					$per_variant = true;
				}
				foreach ( array( 'price', 'weight', 'cost', 'image' ) as $key ) {
					if ( isset( $variant[ $key ] ) && null !== $variant[ $key ] && '' !== $variant[ $key ] ) {
						$row[ $key ] = $variant[ $key ];
					}
				}
				$rows[] = $row;
			}
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET use_optionitem_quantity_tracking = %d WHERE product_id = %d', $per_variant ? 1 : 0, $product_id ) );
			$kept = wp_easycart_product_writer::save_variants( $product_id, $rows, array( 'rollup' => $per_variant ) );
			$keep = array_map( 'intval', array_values( (array) $kept ) );
			if ( $keep ) {
				$off = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_optionitemquantity WHERE product_id = %d AND is_enabled = 1 AND optionitemquantity_id NOT IN ( ' . implode( ',', $keep ) . ' )', $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_optionitemquantity SET is_enabled = 0 WHERE product_id = %d AND optionitemquantity_id NOT IN ( ' . implode( ',', $keep ) . ' )', $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
				if ( $off ) {
					/* translators: 1: number of combinations, 2: platform name. */
					$notes['combinations'] = sprintf( _n( '%1$d choice combination %2$s has no variation for was switched off: switch it on in Options & variants if you sell it.', '%1$d choice combinations %2$s has no variation for were switched off: switch them on in Options & variants if you sell them.', $off, 'wp-easycart' ), $off, $this->platform() );
				}
			}
			if ( $unmatched ) {
				/* translators: %d: number of variations. */
				$notes['unmatched'] = sprintf( _n( '%d variation uses a choice the product does not have and was left out.', '%d variations use a choice the product does not have and were left out.', $unmatched, 'wp-easycart' ), $unmatched );
			}
			if ( $per_variant ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET show_stock_quantity = 0 WHERE product_id = %d', $product_id ) );
				wp_easycart_product_writer::rollup_stock( $product_id );
			}
		}

		/**
		 * Modifiers and questions the product owns ( D14: on every plan ). An update draws them again.
		 *
		 * @param int   $product_id Product.
		 * @param array $modifiers  list of array( kind checkbox | combo | radio | text | textarea | date | file, name, required,
		 *                          items => list of array( name, price ) ).
		 * @param bool  $existing   An update.
		 * @param array $notes      Notes.
		 */
		protected function save_modifiers( $product_id, $modifiers, $existing, &$notes ) {
			global $wpdb;
			if ( $existing ) {
				foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_id FROM ec_option WHERE owner_product_id = %d AND option_type NOT IN ( 'basic-combo', 'basic-swatch' )", $product_id ) ) as $option_id ) {
					wp_easycart_product_writer::detach_modifier( $product_id, (int) $option_id );
				}
			}
			foreach ( $modifiers as $modifier ) {
				$kind = (string) $modifier['kind'];
				$name = trim( (string) $modifier['name'] );
				if ( '' === $name ) {
					continue;
				}
				if ( in_array( $kind, array( 'checkbox', 'combo', 'radio' ), true ) ) {
					$items = array();
					foreach ( isset( $modifier['items'] ) ? (array) $modifier['items'] : array() as $item ) {
						if ( '' !== trim( (string) $item['name'] ) ) {
							$items[] = array(
								'name'  => (string) $item['name'],
								'price' => max( 0, (float) ( isset( $item['price'] ) ? $item['price'] : 0 ) ),
							);
						}
					}
					if ( ! $items ) {
						continue;
					}
					$made = wp_easycart_product_writer::add_owned_modifier(
						$product_id,
						array(
							'name'     => $name,
							'type'     => $kind,
							'required' => ! empty( $modifier['required'] ),
							'items'    => $items,
						)
					);
				} elseif ( in_array( $kind, array( 'text', 'textarea', 'date', 'file' ), true ) ) {
					$made = wp_easycart_product_writer::add_owned_input(
						$product_id,
						array(
							'type'     => $kind,
							'label'    => $name,
							'required' => ! empty( $modifier['required'] ),
						)
					);
				} else {
					/* translators: %s: option name. */
					$made = new WP_Error( 'wp_easycart_import_modifier', sprintf( __( 'The option %s is a kind WP EasyCart doesn’t have: left out.', 'wp-easycart' ), $name ) );
				}
				if ( is_wp_error( $made ) ) {
					$notes[ 'modifier-' . md5( $name ) ] = $made->get_error_message();
				}
			}
		}

		/**
		 * Record a product the platform could not hand over, or the product it became.
		 *
		 * @param array  $job        Job.
		 * @param string $source_id  Source id.
		 * @param string $label      Name.
		 * @param mixed  $product_id Product id or WP_Error.
		 * @param bool   $existing   An update.
		 * @param array  $notes      Notes.
		 * @param string $path       The old address ( redirects ).
		 * @param string $hash       What the source said changed.
		 */
		protected function record_product( &$job, $source_id, $label, $product_id, $existing, $notes, $path = '', $hash = '' ) {
			if ( is_wp_error( $product_id ) ) {
				$this->record(
					$job,
					'product',
					$source_id,
					'failed',
					array(
						'label'   => $label,
						'message' => $product_id->get_error_message(),
						'path'    => $path,
					)
				);
				return;
			}
			$this->record(
				$job,
				'product',
				$source_id,
				$existing ? 'updated' : 'imported',
				array(
					'target_id' => (int) $product_id,
					'label'     => $label,
					'message'   => implode( ' ', array_filter( $notes ) ),
					'path'      => $path,
					'hash'      => md5( (string) $hash ),
				)
			);
		}

		// ---- Customers and past orders ----.

		/**
		 * A customer through wp_easycart_import_history, recorded.
		 *
		 * @param array  $job       Job.
		 * @param string $source_id Source id.
		 * @param string $label     Name and email.
		 * @param array  $data      wp_easycart_import_history::customer()'s data.
		 * @param string $no_email  Words when the platform sent no email.
		 */
		protected function import_customer( &$job, $source_id, $label, $data, $no_email = '' ) {
			$known = wp_easycart_import::map_target( $this->id(), $job['site'], 'customer', $source_id );
			if ( $known && wp_easycart_customer_writer::row( $known ) ) {
				$this->record( $job, 'customer', $source_id, 'skipped', array( 'label' => $label ) );
				return;
			}
			if ( empty( $data['email'] ) && '' !== $no_email ) {
				$this->record(
					$job,
					'customer',
					$source_id,
					'failed',
					array(
						'label'   => $label,
						'message' => $no_email,
					)
				);
				return;
			}
			$result = wp_easycart_import_history::customer( $data );
			if ( is_wp_error( $result ) ) {
				$this->record(
					$job,
					'customer',
					$source_id,
					'failed',
					array(
						'label'   => $label,
						'message' => $result->get_error_message(),
					)
				);
				return;
			}
			if ( $result['created'] ) {
				$this->record(
					$job,
					'customer',
					$source_id,
					'imported',
					array(
						'target_id' => $result['id'],
						'label'     => $label,
					)
				);
				return;
			}
			$this->record(
				$job,
				'customer',
				$source_id,
				$result['filled'] ? 'updated' : 'skipped',
				array(
					'target_id' => $result['id'],
					'label'     => $label,
					'created'   => false,
					'message'   => $result['filled'] ? __( 'Your store already had this account: its missing name or addresses were filled in.', 'wp-easycart' ) : __( 'Your store already had this account: it was left as it is, and its orders are linked to it.', 'wp-easycart' ),
				)
			);
		}

		/**
		 * The store account an order belongs to: the customer the import made, else the account with its email.
		 *
		 * @param array  $job         Job.
		 * @param string $customer_id The platform's customer.
		 * @param string $email       Email.
		 * @return int
		 */
		protected function order_account( $job, $customer_id, $email ) {
			$user_id = '' !== (string) $customer_id ? wp_easycart_import::map_target( $this->id(), $job['site'], 'customer', (string) $customer_id ) : 0;
			if ( ! $user_id && '' !== (string) $email ) {
				$user_id = wp_easycart_customer_writer::email_owner( (string) $email );
			}
			return (int) $user_id;
		}

		/**
		 * An order through wp_easycart_import_history, recorded.
		 *
		 * @param array  $job       Job.
		 * @param string $source_id Source id.
		 * @param string $label     Label.
		 * @param array  $data      wp_easycart_import_history::order()'s data.
		 * @param array  $notes     Notes.
		 * @return int The account it belongs to ( 0 = a guest or not made ).
		 */
		protected function import_order( &$job, $source_id, $label, $data, $notes = array() ) {
			if ( wp_easycart_import::map_target( $this->id(), $job['site'], 'order', $source_id ) ) {
				$this->record( $job, 'order', $source_id, 'skipped', array( 'label' => $label ) );
				return 0;
			}
			$data['external_id'] = $this->id() . ':' . $source_id;
			$result              = wp_easycart_import_history::order( $data, array( 'platform' => $this->platform() ) );
			if ( is_wp_error( $result ) ) {
				$this->record(
					$job,
					'order',
					$source_id,
					'failed',
					array(
						'label'   => $label,
						'message' => $result->get_error_message(),
					)
				);
				return 0;
			}
			$this->record(
				$job,
				'order',
				$source_id,
				$result['created'] ? 'imported' : 'skipped',
				array(
					'target_id' => $result['id'],
					'label'     => $label,
					'created'   => $result['created'],
					'message'   => $result['created'] ? implode( ' ', array_slice( array_unique( array_filter( $notes ) ), 0, 3 ) ) : __( 'Your store already had this order.', 'wp-easycart' ),
				)
			);
			return $result['created'] && ! empty( $data['user_id'] ) ? (int) $data['user_id'] : 0;
		}

		/**
		 * How many items of a kind a run has been through.
		 *
		 * @param array  $job    Job.
		 * @param string $entity Entity.
		 * @return int
		 */
		protected function done_of( $job, $entity ) {
			if ( empty( $job['counts'][ $entity ] ) ) {
				return 0;
			}
			$c = $job['counts'][ $entity ];
			return (int) $c['imported'] + (int) $c['updated'] + (int) $c['skipped'] + (int) $c['failed'];
		}

		/**
		 * Room left in a trial for an entity ( null = not a trial ).
		 *
		 * @param array  $job    Job.
		 * @param string $entity Entity.
		 * @return int|null
		 */
		protected function trial_room( $job, $entity ) {
			return empty( $job['trial'] ) ? null : max( 0, wp_easycart_import::TRIAL - $this->done_of( $job, $entity ) );
		}

		/**
		 * The shared choices for a hosted platform: existing products, drafts, redirects only when the domain moves here ( D3 ).
		 *
		 * @param string $address The old store's address, for the redirect words.
		 * @return array
		 */
		protected function hosted_fields( $address ) {
			return array(
				'existing'  => array(
					'type'    => 'select',
					'label'   => __( 'Products already in your store', 'wp-easycart' ),
					'desc'    => __( 'A product imported before, or one with the same SKU.', 'wp-easycart' ),
					'options' => array(
						'skip'   => __( 'Leave them as they are', 'wp-easycart' ),
						/* translators: %s: platform name. */
						'update' => sprintf( __( 'Update them from %s', 'wp-easycart' ), $this->platform() ),
					),
					'default' => 'skip',
				),
				'drafts'    => array(
					'type'    => 'select',
					'label'   => __( 'Drafts and archived products', 'wp-easycart' ),
					'desc'    => __( 'Products for sale come across switched on.', 'wp-easycart' ),
					'options' => array(
						'inactive' => __( 'Bring them in switched off', 'wp-easycart' ),
						'skip'     => __( 'Leave them out', 'wp-easycart' ),
					),
					'default' => 'inactive',
				),
				'redirects' => array(
					'type'    => 'toggle',
					'label'   => __( 'My domain is moving here', 'wp-easycart' ),
					/* translators: %s: the old store's address. */
					'desc'    => '' !== $address ? sprintf( __( 'Tick this when %s will point at this site: old product and category links then go to their new pages.', 'wp-easycart' ), $address ) : __( 'Tick this when your store’s domain will point at this site: old product and category links then go to their new pages.', 'wp-easycart' ),
					'default' => '0',
				),
			);
		}

		/**
		 * Every phase is done: redirects for a domain moving here ( D3 ), the key goes ( D5 ).
		 *
		 * @param array    $job   Job.
		 * @param string[] $bases The old address bases ( products, collections ).
		 */
		protected function finish_hosted( &$job, $bases ) {
			if ( '1' === $this->field( $job['settings'], 'redirects', '0' ) ) {
				wp_easycart_import::redirect_bases( $bases );
				update_option( wp_easycart_import::REDIRECTS_OPTION, '1', false );
			}
			if ( empty( $job['trial'] ) ) {
				update_option( 'ec_option_cart_importer_' . $this->id() . '_imported', time(), false );
			}
			$this->finish_key( $job );
		}
	}

endif;
