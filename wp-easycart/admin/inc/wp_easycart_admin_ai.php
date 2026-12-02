<?php
/**
 * Write with AI ( 6.0.7 ): the site's AI, through WordPress 7.0's AI Client and the provider set up under Settings › Connectors, for
 * the product builder and the product editor's text fields ( description, short description, specifications, the search engine listing ).
 * Nothing is sent but the product's own facts and the text the merchant asks to improve; nothing is saved until the merchant saves.
 *
 * @package wp-easycart
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_ai' ) ) :

	/**
	 * The site's AI for product text.
	 */
	final class wp_easycart_admin_ai {

		/**
		 * The product editor's fields Write with AI fills: element id => kind.
		 *
		 * @var array
		 */
		const FIELDS = array(
			'description'          => 'description',
			'short_description'    => 'short_description',
			'specifications'       => 'specifications',
			'seo_description'      => 'seo_description',
			'seo_keywords'         => 'seo_keywords',
			'post_excerpt'         => 'excerpt',
			'ecdv2_yoast_metadesc' => 'seo_description',
			'ecdv2_yoast_title'    => 'seo_title',
		);

		/**
		 * The answer of state() for this request.
		 *
		 * @var array|null
		 */
		private static $state = null;

		/**
		 * Whether the last generate() call showed the AI the photo it was given ( a model that takes images ).
		 *
		 * @since 6.0.9
		 * @var bool
		 */
		public static $saw_image = false;

		/**
		 * The site's AI: WordPress has the AI Client and allows AI ( client ), a provider can write text ( ready ), and where a person
		 * who can set one up does so ( url, Settings › Connectors ).
		 *
		 * @return array client, ready, url.
		 */
		public static function state() {
			if ( null !== self::$state ) {
				return self::$state;
			}
			$out = array(
				'client' => false,
				'ready'  => false,
				'url'    => '',
			);
			if ( function_exists( 'wp_ai_client_prompt' ) && ( ! function_exists( 'wp_supports_ai' ) || wp_supports_ai() ) ) {
				$out['client'] = true;
				try {
					$out['ready'] = (bool) self::prompt( __( 'A product description.', 'wp-easycart' ), 'description' )->is_supported_for_text_generation(); /* no request: matches the prompt against the site's models */
				} catch ( Throwable $e ) {
					$out['ready'] = false;
				}
				if ( current_user_can( 'manage_options' ) && file_exists( ABSPATH . 'wp-admin/options-connectors.php' ) ) {
					$out['url'] = admin_url( 'options-connectors.php' );
				}
			}
			/**
			 * Whether Write with AI can write ( a provider for text is set up ).
			 *
			 * @since 6.0.7
			 * @param bool $ready The AI Client's answer.
			 */
			$out['ready'] = (bool) apply_filters( 'wp_easycart_admin_ai_ready', $out['ready'] );
			self::$state  = $out;
			return $out;
		}

		/**
		 * Forget the answer of state() ( tests ).
		 */
		public static function forget() {
			self::$state = null;
		}

		/**
		 * The kinds of text it writes, each with its instruction and room.
		 *
		 * @return array kind => array( rules, tokens, temperature ).
		 */
		public static function kinds() {
			$facts_only = 'Use only the facts given: never invent materials, sizes, measurements, certifications, prices, discounts, '
				. 'shipping or return terms.';
			$plain      = 'Plain text only: no headings, no bold, no emojis, no quotation marks around the text.';
			return array(
				'description'       => array(
					'rules'  => 'You write product descriptions for an online shop. ' . $plain . ' Two short paragraphs, 50 to 110 words in all, '
						. 'then up to four short lines starting with "- " for the most useful details. ' . $facts_only . ' Friendly and clear, '
						. 'without exaggeration.',
					'tokens' => 700,
					'temp'   => 0.7,
				),
				'short_description' => array(
					'rules'  => 'You write the short description an online shop shows beside a product on its listing pages. ' . $plain . ' One or '
						. 'two sentences, at most 200 characters, saying what it is and why someone would want it. ' . $facts_only,
					'tokens' => 200,
					'temp'   => 0.6,
				),
				'excerpt'           => array(
					'rules'  => 'You write the excerpt of an online shop\'s product page: the summary WordPress shows in search results inside '
						. 'the site and in feeds. ' . $plain . ' One or two sentences, at most 300 characters. ' . $facts_only,
					'tokens' => 250,
					'temp'   => 0.6,
				),
				'specifications'    => array(
					'rules'  => 'You list a product\'s specifications for an online shop. Answer only with lines in the form "Label: value", one '
						. 'fact a line, at most 12 lines, the most useful first: brand, what it comes in, size, weight and the like. No other '
						. 'words, no headings, no bullets. List only facts stated in what you are given; never guess a material, measurement or '
						. 'anything else. When few facts are given, list only those.',
					'tokens' => 400,
					'temp'   => 0.2,
				),
				'seo_description'   => array(
					'rules'  => 'You write the meta description search engines show under a product page\'s title. ' . $plain . ' One or two '
						. 'sentences, 120 to 155 characters, naming the product early and saying why it is worth a click. ' . $facts_only,
					'tokens' => 160,
					'temp'   => 0.6,
				),
				'seo_title'         => array(
					'rules'  => 'You write the title search engines show for a product page. ' . $plain . ' At most 60 characters: the product\'s '
						. 'name first, then what it is or its best detail. Never the shop\'s name. ' . $facts_only,
					'tokens' => 60,
					'temp'   => 0.5,
				),
				/* 6.0.8: a product photo's alt text ( the photo check's Write with AI ) */
				'photo_alt'         => array(
					'rules'  => 'You write the alt text of a product photo in an online shop: what the photo shows, for people using a screen reader and '
						. 'for search engines. ' . $plain . ' One phrase or short sentence, at most 125 characters, naming the product and what can be '
						. 'seen. Never start with "image of" or "photo of". ' . $facts_only,
					'tokens' => 80,
					'temp'   => 0.4,
				),
				'seo_keywords'      => array(
					'rules'  => 'You write the search phrases a shopper would type to find a product. Answer only with 5 to 10 short phrases in '
						. 'lower case, separated by commas, the most likely first. No other words. ' . $facts_only,
					'tokens' => 120,
					'temp'   => 0.5,
				),
				/* 6.0.9: the customs code "Suggest a code" fills in ( the product shipping plan's D8 ); the seller checks it. */
				'hs_code'           => array(
					'rules'  => 'You suggest the Harmonized System ( HS ) code that customs forms ask for, for a product an online shop ships '
						. 'abroad. Answer with exactly three lines and no other words. Line 1: "Code: " then the 6-digit international HS '
						. 'subheading as 4 digits, a dot and 2 digits ( for example 6109.10 ); never a national 8 or 10 digit code. Line 2: '
						. '"Covers: " then what that subheading covers, in at most 12 words. Line 3: "Description: " then what the item is and '
						. 'what it is made of as a customs form says it, in at most 6 words and always in English ( for example Cotton '
						. 't-shirt ). When the facts don\'t say the material, choose the most likely subheading and keep the description '
						. 'general. Never invent facts.',
					'tokens' => 120,
					'temp'   => 0.1,
				),
			);
		}

		/**
		 * The AI Client's prompt for one kind of text, with its instruction and the site's language.
		 *
		 * @param string $prompt What to write about.
		 * @param string $kind   A kinds() key.
		 * @param int    $tokens The most the answer may use ( 0 = the kind's ).
		 * @return object WP_AI_Client_Prompt_Builder.
		 */
		public static function prompt( $prompt, $kind, $tokens = 0 ) {
			$kinds    = self::kinds();
			$spec     = isset( $kinds[ $kind ] ) ? $kinds[ $kind ] : $kinds['description'];
			$language = function_exists( 'locale_get_display_language' ) ? locale_get_display_language( get_locale(), 'en' ) : '';
			$language = '' !== (string) $language ? $language . ' ( ' . get_locale() . ' )' : get_locale();
			$rules    = $spec['rules'] . ' Write in ' . $language . '.';
			return wp_ai_client_prompt( $prompt )->using_system_instruction( $rules )->using_temperature( $spec['temp'] )->using_max_tokens( $tokens > 0 ? (int) $tokens : $spec['tokens'] );
		}

		/**
		 * A photo as the AI is shown it: a copy about 768 pixels wide ( medium_large, else large, else medium ), else the file itself
		 * when it is at most 4 MB; JPEG, PNG, WebP or GIF only.
		 *
		 * @since 6.0.9
		 * @param int $attachment_id Attachment.
		 * @return array|null path, mime.
		 */
		public static function image_file( $attachment_id ) {
			$file = $attachment_id ? (string) get_attached_file( (int) $attachment_id ) : '';
			if ( '' === $file || ! file_exists( $file ) ) {
				return null;
			}
			$meta = wp_get_attachment_metadata( (int) $attachment_id );
			$path = '';
			foreach ( array( 'medium_large', 'large', 'medium' ) as $size ) {
				if ( is_array( $meta ) && ! empty( $meta['sizes'][ $size ]['file'] ) && file_exists( dirname( $file ) . '/' . $meta['sizes'][ $size ]['file'] ) ) {
					$path = dirname( $file ) . '/' . $meta['sizes'][ $size ]['file'];
					break;
				}
			}
			if ( '' === $path && filesize( $file ) <= 4 * MB_IN_BYTES ) {
				$path = $file;
			}
			$mime = '' !== $path && function_exists( 'wp_get_image_mime' ) ? (string) wp_get_image_mime( $path ) : '';
			if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ), true ) ) {
				return null;
			}
			return array(
				'path' => $path,
				'mime' => $mime,
			);
		}

		/**
		 * Text from the site's AI. Filter wp_easycart_admin_ai_text answers first ( tests, other services ).
		 *
		 * 6.0.9: args image ( an attachment id ) shows the AI that photo when the site's model takes images ( $saw_image says whether
		 * it did ); an answer with no text ( a model that reasons before it answers can spend the whole allowance on that ) is asked
		 * once more with room to answer.
		 *
		 * @param string $prompt The facts and what to write.
		 * @param string $kind   A kinds() key.
		 * @param array  $facts  The facts the prompt was made from, for the filter.
		 * @param array  $args   image: an attachment id the text is about.
		 * @return string|WP_Error Plain text, cleaned for its kind; WP_Error with the AI service's own message.
		 */
		public static function generate( $prompt, $kind, $facts = array(), $args = array() ) {
			self::$saw_image = false;
			/**
			 * Text for Write with AI before the AI Client is asked; null asks it.
			 *
			 * @since 6.0.7
			 * @param string|WP_Error|null $text   Text, or null.
			 * @param string               $prompt What the AI would be asked.
			 * @param string               $kind   description | short_description | excerpt | specifications | seo_description | seo_title |
			 *                                     seo_keywords | photo_alt | hs_code ( 6.0.9 ).
			 * @param array                $facts  The product's facts.
			 * @param array                $args   image ( 6.0.9 ).
			 */
			$text = apply_filters( 'wp_easycart_admin_ai_text', null, $prompt, $kind, $facts, $args );
			if ( null === $text ) {
				$state = self::state();
				if ( ! $state['ready'] ) {
					return new WP_Error( 'wp_easycart_ai', __( 'No AI service is set up on this site yet.', 'wp-easycart' ) );
				}
				$timeout = function () {
					return 60;
				};
				add_filter( 'wp_ai_client_default_request_timeout', $timeout );
				$image = ! empty( $args['image'] ) ? self::image_file( (int) $args['image'] ) : null;
				$kinds = self::kinds();
				$room  = isset( $kinds[ $kind ] ) ? (int) $kinds[ $kind ]['tokens'] : 700;
				$ask   = function ( $tokens, $with_image ) use ( $prompt, $kind, $image ) {
					if ( ! $with_image ) {
						return self::prompt( $prompt, $kind, $tokens );
					}
					return self::prompt( $prompt . "\nThe photo is attached: describe what it shows. Use the facts only for the product's name.", $kind, $tokens )->with_file( $image['path'], $image['mime'] );
				};
				try {
					/* no request: matches the photo against the site's models */
					$see   = $image && true === $ask( $room, true )->is_supported_for_text_generation();
					$text  = $ask( $room, $see )->generate_text();
					$empty = is_wp_error( $text ) ? false !== stripos( $text->get_error_message(), 'no text content' ) : '' === self::clean( (string) $text, $kind );
					if ( $empty ) {
						$text = $ask( max( 2048, $room * 8 ), $see )->generate_text();
					}
					self::$saw_image = $see && ! is_wp_error( $text );
				} catch ( Throwable $e ) {
					$text = new WP_Error( 'wp_easycart_ai', $e->getMessage() );
				}
				remove_filter( 'wp_ai_client_default_request_timeout', $timeout );
			}
			if ( is_wp_error( $text ) ) {
				return $text;
			}
			$text = self::clean( $text, $kind );
			if ( '' === $text ) {
				return new WP_Error( 'wp_easycart_ai', __( 'The AI service answered with nothing. Try again.', 'wp-easycart' ) );
			}
			return $text;
		}

		/**
		 * The AI's answer as the field takes it: tags and stray quotes out, the length its kind allows.
		 *
		 * @param string $text Text.
		 * @param string $kind A kinds() key.
		 * @return string
		 */
		public static function clean( $text, $kind ) {
			$text = trim( preg_replace( "/\n{3,}/", "\n\n", str_replace( "\r", '', wp_strip_all_tags( (string) $text ) ) ) );
			if ( in_array( $kind, array( 'short_description', 'excerpt', 'seo_description', 'seo_title', 'seo_keywords', 'photo_alt' ), true ) ) {
				$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
				$text = trim( $text, " \t\"'“”‘’«»" );
			}
			if ( 'seo_keywords' === $kind ) {
				$words = array_filter( array_map( 'trim', explode( ',', $text ) ), 'strlen' );
				$text  = implode( ', ', array_slice( array_unique( $words ), 0, 12 ) );
			}
			if ( 'specifications' === $kind ) {
				$lines = array();
				foreach ( explode( "\n", $text ) as $line ) {
					$line = trim( preg_replace( '/^[-*•\d.)\s]+/u', '', trim( $line ) ) );
					if ( '' !== $line && false !== strpos( $line, ':' ) ) {
						$lines[] = $line;
					}
				}
				$text = implode( "\n", array_slice( $lines, 0, 12 ) );
			}
			$limits = array(
				'short_description' => 260,
				'excerpt'           => 360,
				'seo_description'   => 160,
				'seo_title'         => 70,
				'photo_alt'         => 125,
			);
			if ( isset( $limits[ $kind ] ) ) {
				$text = self::clip_words( $text, $limits[ $kind ] );
			}
			return $text;
		}

		/**
		 * Text cut to a length at a word ( never in the middle of one ).
		 *
		 * @param string $text   Text.
		 * @param int    $length Characters.
		 * @return string
		 */
		public static function clip_words( $text, $length ) {
			$text = (string) $text;
			$size = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
			if ( $size <= $length ) {
				return $text;
			}
			$cut   = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $length ) : substr( $text, 0, $length );
			$space = strrpos( $cut, ' ' );
			if ( false !== $space && $space > $length / 2 ) {
				$cut = substr( $cut, 0, $space );
			}
			return rtrim( $cut, ' ,;:-–—' );
		}

		/**
		 * The text as a rich text field takes it: a description's paragraphs from blank lines and a list from lines that start with
		 * "- "; specifications as a list of "Label: value" with the label in bold.
		 *
		 * @param string $text Plain text.
		 * @param string $kind description | specifications.
		 * @return string HTML.
		 */
		public static function html( $text, $kind = 'description' ) {
			$text = trim( str_replace( "\r", '', (string) $text ) );
			if ( '' === $text ) {
				return '';
			}
			if ( 'specifications' === $kind ) {
				$html = '<ul>';
				foreach ( array_filter( array_map( 'trim', explode( "\n", $text ) ), 'strlen' ) as $line ) {
					$at    = strpos( $line, ':' );
					$html .= ( false === $at ) ? '<li>' . esc_html( $line ) . '</li>' : '<li><strong>' . esc_html( trim( substr( $line, 0, $at ) ) ) . ':</strong> ' . esc_html( trim( substr( $line, $at + 1 ) ) ) . '</li>';
				}
				return $html . '</ul>';
			}
			$html = '';
			foreach ( preg_split( "/\n\s*\n/", $text ) as $block ) {
				$lines = array_values( array_filter( array_map( 'trim', explode( "\n", $block ) ), 'strlen' ) );
				if ( ! $lines ) {
					continue;
				}
				$list = array_filter(
					$lines,
					function ( $line ) {
						return (bool) preg_match( '/^[-*•]\s+/u', $line );
					}
				);
				if ( count( $list ) === count( $lines ) ) {
					$html .= '<ul>';
					foreach ( $lines as $line ) {
						$html .= '<li>' . esc_html( preg_replace( '/^[-*•]\s+/u', '', $line ) ) . '</li>';
					}
					$html .= '</ul>';
				} else {
					$html .= '<p>' . implode( '<br>', array_map( 'esc_html', $lines ) ) . '</p>';
				}
			}
			return $html;
		}

		/**
		 * Text cut to a length, tags out.
		 *
		 * @param string $text   Text or HTML.
		 * @param int    $length Characters.
		 * @return string
		 */
		public static function clip( $text, $length ) {
			$text = trim( preg_replace( '/[ \t]+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) ) );
			return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $length ) : substr( $text, 0, $length );
		}

		/**
		 * What the product editor knows about a product, for the prompt: its saved row, read here, and the text on the page, which may
		 * not be saved yet.
		 *
		 * @param int   $product_id Product id.
		 * @param array $page       title, description, short_description, specifications, seo_description, as the page holds them.
		 * @return array|null name, kind, how, brand, categories, options, modifiers, size, weight, texts ( field => text ); null for
		 *                    no such product.
		 */
		public static function product_facts( $product_id, $page = array() ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', (int) $product_id ) );
			if ( ! $row ) {
				return null;
			}
			$page  = (array) $page;
			$name  = isset( $page['title'] ) && '' !== trim( (string) $page['title'] ) ? $page['title'] : wp_unslash( (string) $row->title );
			$facts = array(
				'name'       => self::clip( $name, 200 ),
				'kind'       => '',
				'how'        => array(),
				'brand'      => '',
				'categories' => array(),
				'options'    => array(),
				'modifiers'  => array(),
				'size'       => '',
				'weight'     => '',
				'texts'      => array(),
			);
			if ( class_exists( 'wp_easycart_admin_product_builder' ) ) {
				$facts['kind'] = self::clip( wp_easycart_admin_product_builder::kind_label( $row ), 100 );
			}
			if ( '' === $facts['kind'] && class_exists( 'wp_easycart_admin_product_types' ) ) {
				$types = wp_easycart_admin_product_types::types();
				$key   = wp_easycart_admin_product_types::key_for( $row );
				if ( isset( $types[ $key ]['label'] ) && 'physical' !== $key && 'custom' !== $key ) {
					$facts['kind'] = $types[ $key ]['label'];
				}
			}
			$ships = ! empty( $row->is_shippable );
			if ( $ships ) {
				$facts['how'][] = 'shipped to the buyer';
			}
			if ( ! empty( $row->is_download ) ) {
				$facts['how'][] = 'downloaded right after paying';
			}
			if ( ! empty( $row->is_subscription_item ) ) {
				$facts['how'][] = 'billed every period until cancelled';
			}
			if ( ! empty( $row->is_giftcard ) ) {
				$facts['how'][] = 'a gift card';
			}
			if ( ! empty( $row->is_donation ) ) {
				$facts['how'][] = 'a donation';
			}
			if ( ! empty( $row->manufacturer_id ) ) {
				$facts['brand'] = self::clip( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ec_manufacturer WHERE manufacturer_id = %d', (int) $row->manufacturer_id ) ), 100 );
			}
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT c.category_name FROM ec_categoryitem i JOIN ec_category c ON c.category_id = i.category_id WHERE i.product_id = %d ORDER BY c.category_name LIMIT 6', (int) $row->product_id ) ) as $category ) {
				$facts['categories'][] = self::clip( $category, 60 );
			}
			foreach ( array( 1, 2, 3, 4, 5 ) as $slot ) {
				$option_id = isset( $row->{'option_id_' . $slot} ) ? (int) $row->{'option_id_' . $slot} : 0;
				if ( $option_id <= 0 ) {
					continue;
				}
				$option = $wpdb->get_row( $wpdb->prepare( 'SELECT option_name, option_label FROM ec_option WHERE option_id = %d', $option_id ) );
				if ( ! $option ) {
					continue;
				}
				$vals = array();
				foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT optionitem_name FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order, optionitem_id LIMIT 30', $option_id ) ) as $val ) {
					$vals[] = self::clip( $val, 60 );
				}
				$facts['options'][] = array(
					'name' => self::clip( '' !== trim( (string) $option->option_label ) ? $option->option_label : $option->option_name, 60 ),
					'vals' => array_values( array_filter( $vals, 'strlen' ) ),
				);
			}
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT o.option_label FROM ec_option_to_product p JOIN ec_option o ON o.option_id = p.option_id WHERE p.product_id = %d ORDER BY p.option_order LIMIT 8', (int) $row->product_id ) ) as $mod ) {
				$facts['modifiers'][] = self::clip( $mod, 80 );
			}
			$facts['modifiers'] = array_values( array_filter( $facts['modifiers'], 'strlen' ) );
			$units              = class_exists( 'wp_easycart_packages' ) ? wp_easycart_packages::units() : array(
				'weight' => 'lb',
				'dim'    => 'in',
			);
			if ( $ships && (float) $row->weight > 0 ) {
				$facts['weight'] = rtrim( rtrim( number_format( (float) $row->weight, 3, '.', '' ), '0' ), '.' ) . ' ' . $units['weight'];
			}
			/* ec_product's sizes start at 1 × 1 × 1, which says nothing about the product. */
			$unset = 1.0 === (float) $row->length && 1.0 === (float) $row->width && 1.0 === (float) $row->height;
			if ( $ships && ! $unset && (float) $row->length > 0 && (float) $row->width > 0 && (float) $row->height > 0 ) {
				$dims = array();
				foreach ( array( 'length', 'width', 'height' ) as $side ) {
					$dims[] = rtrim( rtrim( number_format( (float) $row->{$side}, 2, '.', '' ), '0' ), '.' );
				}
				$facts['size'] = implode( ' × ', $dims ) . ' ' . $units['dim'];
			}
			foreach ( array( 'description', 'short_description', 'specifications', 'seo_description' ) as $field ) {
				$text = isset( $page[ $field ] ) ? $page[ $field ] : ( isset( $row->{$field} ) ? wp_unslash( (string) $row->{$field} ) : '' );
				$text = self::clip( preg_replace( '/<\/(p|li|h[1-6]|tr|div)>|<br\s*\/?>/i', "\n", (string) $text ), 'description' === $field ? 3000 : 1200 );
				if ( '' !== $text ) {
					$facts['texts'][ $field ] = $text;
				}
			}
			/**
			 * What Write with AI tells the AI about a product.
			 *
			 * @since 6.0.7
			 * @param array  $facts The facts.
			 * @param object $row   The product row.
			 */
			return apply_filters( 'wp_easycart_admin_ai_product_facts', $facts, $row );
		}

		/**
		 * The prompt for one of the editor's fields: the product's facts, then what to write ( the field's own text, when it has some,
		 * is improved and its facts kept ).
		 *
		 * @param string $kind  A kinds() key.
		 * @param array  $facts From product_facts().
		 * @param string $field The field's text on the page.
		 * @return string
		 */
		public static function product_prompt( $kind, $facts, $field = '' ) {
			$lines = array( 'Product: ' . $facts['name'] );
			if ( '' !== $facts['kind'] ) {
				$lines[] = 'What it is: ' . $facts['kind'];
			}
			if ( $facts['how'] ) {
				$lines[] = 'How it is sold: ' . implode( '; ', $facts['how'] );
			}
			if ( '' !== $facts['brand'] ) {
				$lines[] = 'Brand: ' . $facts['brand'];
			}
			if ( $facts['categories'] ) {
				$lines[] = 'Categories: ' . implode( ', ', $facts['categories'] );
			}
			foreach ( $facts['options'] as $option ) {
				if ( $option['vals'] ) {
					$lines[] = 'Comes in ' . $option['name'] . ': ' . implode( ', ', $option['vals'] );
				}
			}
			if ( $facts['modifiers'] ) {
				$lines[] = 'Shoppers can add: ' . implode( ', ', $facts['modifiers'] );
			}
			if ( '' !== $facts['weight'] ) {
				$lines[] = 'Weight: ' . $facts['weight'];
			}
			if ( '' !== $facts['size'] ) {
				$lines[] = 'Size ( length × width × height ): ' . $facts['size'];
			}
			$store = self::clip( get_bloginfo( 'name' ), 100 );
			if ( '' !== $store && 'seo_title' !== $kind ) {
				$lines[] = 'Shop: ' . $store;
			}
			$sources = array(
				'description'    => 'The product page\'s description',
				'specifications' => 'The product\'s specifications',
			);
			$own     = array(
				'description'       => 'description',
				'short_description' => 'short_description',
				'specifications'    => 'specifications',
				'seo_description'   => 'seo_description',
			);
			foreach ( $sources as $source => $label ) {
				if ( ! empty( $facts['texts'][ $source ] ) && ( ! isset( $own[ $kind ] ) || $own[ $kind ] !== $source ) ) {
					$lines[] = $label . ', for its facts: ' . $facts['texts'][ $source ];
				}
			}
			$field = self::clip( $field, 3000 );
			if ( '' !== $field ) {
				$lines[] = "The seller's current text, to improve and keep the facts of: " . $field;
			}
			$asks = array(
				'description'       => 'Write the description for this product.',
				'short_description' => 'Write the short description for this product.',
				'excerpt'           => 'Write the excerpt for this product\'s page.',
				'specifications'    => 'List this product\'s specifications.',
				'seo_description'   => 'Write the meta description for this product\'s page.',
				'seo_title'         => 'Write the search engine title for this product\'s page.',
				'seo_keywords'      => 'Write the search phrases for this product.',
				'hs_code'           => 'Suggest the HS code for this product\'s customs form.',
			);
			return ( isset( $asks[ $kind ] ) ? $asks[ $kind ] : $asks['description'] ) . "\n" . implode( "\n", $lines );
		}

		/**
		 * The Write with AI button for one of the product editor's fields, while the site's AI can write and the field is not owned by the
		 * product's managing service ( Square ). '' otherwise.
		 *
		 * @param string     $field   An element id, a FIELDS key.
		 * @param int|object $product The product.
		 * @param string     $extra   Extra classes ( WordPress's "button" beside Add Media ).
		 * @return string HTML.
		 */
		public static function button( $field, $product, $extra = '' ) {
			if ( ! isset( self::FIELDS[ $field ] ) ) {
				return '';
			}
			$state = self::state();
			if ( ! $state['ready'] ) {
				return '';
			}
			if ( 'description' === $field && class_exists( 'wp_easycart_product_lock' ) && wp_easycart_product_lock::is_locked( $product, 'description' ) ) {
				return '';
			}
			$label = self::field_label( $field );
			return '<button type="button" class="ecdv2-ai-btn' . ( '' !== $extra ? ' ' . esc_attr( $extra ) : '' ) . '" data-ecdv2-ai="' . esc_attr( $field ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: a field such as Short description. */ __( 'Write the %s with AI', 'wp-easycart' ), $label ) ) . '"><span class="ecdv2-ai-spark" aria-hidden="true"></span><span class="ecdv2-ai-btn-t">' . esc_html__( 'Write with AI', 'wp-easycart' ) . '</span></button>';
		}

		/**
		 * A field's name in the button's words.
		 *
		 * @param string $field A FIELDS key.
		 * @return string
		 */
		public static function field_label( $field ) {
			$labels = array(
				'description'          => __( 'description', 'wp-easycart' ),
				'short_description'    => __( 'short description', 'wp-easycart' ),
				'specifications'       => __( 'specifications', 'wp-easycart' ),
				'seo_description'      => __( 'meta description', 'wp-easycart' ),
				'seo_keywords'         => __( 'meta keywords', 'wp-easycart' ),
				'post_excerpt'         => __( 'excerpt', 'wp-easycart' ),
				'ecdv2_yoast_metadesc' => __( 'meta description', 'wp-easycart' ),
				'ecdv2_yoast_title'    => __( 'SEO title', 'wp-easycart' ),
			);
			return isset( $labels[ $field ] ) ? $labels[ $field ] : $field;
		}

		/**
		 * For a person who can set up an AI service while WordPress has the AI Client and none is set up: one line under the
		 * description saying where. '' otherwise.
		 *
		 * @return string HTML.
		 */
		public static function setup_hint() {
			$state = self::state();
			if ( $state['ready'] || ! $state['client'] || '' === $state['url'] ) {
				return '';
			}
			return '<p class="ecdv2-ai-hint"><span class="ecdv2-ai-spark" aria-hidden="true"></span>' . esc_html__( 'Set up an AI service in WordPress and WP EasyCart can write product text for you.', 'wp-easycart' ) . ' <a href="' . esc_url( $state['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Settings › Connectors', 'wp-easycart' ) . '</a></p>';
		}

		/**
		 * The product editor's script settings.
		 *
		 * @param int $product_id Product id.
		 * @return array
		 */
		public static function editor_config( $product_id ) {
			$state  = self::state();
			$fields = array();
			foreach ( self::FIELDS as $field => $kind ) {
				$fields[ $field ] = array(
					'kind' => $kind,
					'rich' => in_array( $field, array( 'description', 'specifications' ), true ),
				);
			}
			return array(
				'ready'   => $state['ready'],
				'action'  => 'ecv2_product_ai',
				'nonce'   => wp_create_nonce( 'wp-easycart-ecv2-product-editor' ),
				'product' => (int) $product_id,
				'fields'  => $fields,
				'text'    => array(
					'busy'    => __( 'Writing…', 'wp-easycart' ),
					'again'   => __( 'Write again', 'wp-easycart' ),
					'done'    => __( 'Written with AI. Read it before you save.', 'wp-easycart' ),
					'undo'    => __( 'Undo', 'wp-easycart' ),
					'undone'  => __( 'Put back the text you had.', 'wp-easycart' ),
					'failed'  => __( 'The text could not be written. Try again.', 'wp-easycart' ),
					'no_name' => __( 'Give the product a name first, so the AI knows what to write about.', 'wp-easycart' ),
				),
			);
		}

		/**
		 * AJAX ecv2_product_ai ( the product editor's guard ): text for one field from the site's AI. Posts field ( a FIELDS key ),
		 * product_id, page ( JSON: the page's title and texts ). Answers text and, for rich text fields, html.
		 */
		public static function ajax() {
			ecv2_product_editor_guard();
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_product_editor_guard() checked the nonce above.
			$field      = isset( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : '';
			$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
			$page       = isset( $_POST['page'] ) ? json_decode( (string) wp_unslash( $_POST['page'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; every value is stripped and cut in product_facts() / clip().
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			if ( ! isset( self::FIELDS[ $field ] ) ) {
				wp_send_json_error( array( 'message' => __( 'That field cannot be written with AI.', 'wp-easycart' ) ) );
			}
			if ( 'description' === $field && class_exists( 'wp_easycart_product_lock' ) && wp_easycart_product_lock::is_locked( $product_id, 'description' ) ) {
				wp_send_json_error( array( 'message' => __( 'This product\'s description comes from the service that manages it.', 'wp-easycart' ) ) );
			}
			$page  = is_array( $page ) ? $page : array();
			$facts = self::product_facts( $product_id, $page );
			if ( ! $facts ) {
				wp_send_json_error( array( 'message' => __( 'That product was not found.', 'wp-easycart' ) ) );
			}
			if ( '' === $facts['name'] ) {
				wp_send_json_error( array( 'message' => __( 'Give the product a name first, so the AI knows what to write about.', 'wp-easycart' ) ) );
			}
			$kind = self::FIELDS[ $field ];
			$text = self::generate( self::product_prompt( $kind, $facts, isset( $page['field'] ) ? (string) $page['field'] : '' ), $kind, $facts );
			if ( is_wp_error( $text ) ) {
				/* translators: %s: the AI service's own message. */
				wp_send_json_error( array( 'message' => sprintf( __( 'The AI service did not write it: %s', 'wp-easycart' ), $text->get_error_message() ) ) );
			}
			$out = array( 'text' => $text );
			if ( in_array( $field, array( 'description', 'specifications' ), true ) ) {
				$out['html'] = self::html( $text, $kind );
			}
			/**
			 * After Write with AI wrote text for a product field ( nothing is saved ).
			 *
			 * @since 6.0.7
			 * @param string $field      The field.
			 * @param int    $product_id The product.
			 */
			do_action( 'wp_easycart_admin_ai_written', $field, $product_id );
			wp_send_json_success( $out );
		}

		/**
		 * The editor's script and styles ( the product editor only ).
		 */
		public static function enqueue() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which screen this is, read only.
			$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			$sub    = isset( $_GET['subpage'] ) ? sanitize_key( wp_unslash( $_GET['subpage'] ) ) : 'products';
			$action = isset( $_GET['ec_admin_form_action'] ) ? sanitize_key( wp_unslash( $_GET['ec_admin_form_action'] ) ) : '';
			$id     = isset( $_GET['product_id'] ) ? absint( $_GET['product_id'] ) : 0;
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			if ( 'wp-easycart-products' !== $page || 'products' !== $sub || 'edit' !== $action || ! $id ) {
				return;
			}
			$state = self::state();
			if ( ! $state['client'] ) {
				return;
			}
			wp_enqueue_style( 'wp-easycart-product-ai-v2', plugins_url( 'wp-easycart/admin/css/product-ai-v2.css', EC_PLUGIN_DIRECTORY ), array(), EC_CURRENT_VERSION );
			if ( $state['ready'] ) {
				wp_enqueue_script( 'wp-easycart-product-ai-v2', plugins_url( 'wp-easycart/admin/js/product-ai-v2.js', EC_PLUGIN_DIRECTORY ), array( 'jquery' ), EC_CURRENT_VERSION, true );
				wp_localize_script( 'wp-easycart-product-ai-v2', 'wpecProductAi', self::editor_config( $id ) );
			}
		}
	}

	add_action( 'wp_ajax_ecv2_product_ai', array( 'wp_easycart_admin_ai', 'ajax' ) );
	add_action( 'admin_enqueue_scripts', array( 'wp_easycart_admin_ai', 'enqueue' ), 20 );

endif;
