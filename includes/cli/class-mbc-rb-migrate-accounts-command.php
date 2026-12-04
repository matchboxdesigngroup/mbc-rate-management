<?php

/**
 * `wp rb-rates migrate-accounts`: copy the theme's `accounts` posts into the
 * MBC Rate Management plugin's products.
 *
 * Creates, for each `account-categories` term, a `product-type` term; the
 * product attributes that match the account fields; and one `product` per
 * account. Everything it creates is marked with `_mbc_migrated_from`:
 *
 * - product (post meta):           source `accounts` post ID
 * - product-type (term meta):      source `account-categories` term ID
 * - product-attribute (post meta): source ACF field name, `apy:<category slug>`
 *                                  for the per-type APY attributes
 *
 * Account posts and categories are only read, never changed.
 *
 * @package MBC_Rate_Management
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

if ( ! class_exists( 'MBC_RB_Migrate_Accounts_Command' ) ) {

	/**
	 * Migrates Rising Bank's accounts to MBC Rate Management products.
	 */
	class MBC_RB_Migrate_Accounts_Command {

		/** Marker meta key on everything the migration creates. */
		const MARK = '_mbc_migrated_from';

		/** The account's Title Highlight Color, kept on the product (not displayed). */
		const HIGHLIGHT_META = 'rb_title_highlight_color';

		/** Plugin ACF field keys (acf-json in mbc-rate-management). */
		const FIELD_DATA_TYPE    = 'field_67e1ad6b0ac0d';
		const FIELD_MARKERS      = 'field_6836126cd1630';
		const FIELD_MANAGED      = 'field_6840b3ff7b7f5';
		const FIELD_ATTRIBUTES   = 'field_68250327dd3ce';
		const FIELD_PRODUCT_TYPE = 'field_683f576f1f50b';

		/** Heading of the product name column, as on today's rates table. */
		const TITLE_LABEL = 'Account';

		/**
		 * Product type names by account category slug. Other categories keep their name.
		 *
		 * @var array<string,string>
		 */
		private $type_names = array(
			'cds'      => 'CDs',
			'checking' => 'Checking',
			'savings'  => 'Savings',
		);

		/**
		 * Columns in today's table order: ACF field name => attribute settings.
		 *
		 * `per_type` attributes get one attribute per product type, because their
		 * footnote text comes from the category description, which differs per
		 * category, and footnote text belongs to the attribute.
		 *
		 * @var array<string,array>
		 */
		private $attributes = array(
			'minimum_opening_deposit'     => array(
				'title' => 'Minimum Opening Deposit',
				'type'  => 'text',
			),
			'rate'                        => array(
				'title'   => 'Rate',
				'type'    => 'percent',
				'managed' => true,
			),
			'apy'                         => array(
				'title'    => 'APY',
				'type'     => 'percent',
				'managed'  => true,
				'marker'   => '*',
				'per_type' => true,
			),
			'minimum_balance_to_earn_apy' => array(
				'title' => 'Minimum Balance to Earn APY',
				'type'  => 'text',
			),
			'interest_credited'           => array(
				'title' => 'Interest Credited',
				'type'  => 'text',
			),
			'fdic_insured'                => array(
				'title' => 'FDIC Insured',
				'type'  => 'text',
			),
			'account_maximum'             => array(
				'title' => 'Account Maximum',
				'type'  => 'text',
			),
			'account_opening_link'        => array(
				'title' => 'Account Opening Link',
				'type'  => 'button',
			),
		);

		/** @var bool */
		private $dry_run = false;

		/** @var bool */
		private $update = false;

		/** @var int Fake IDs for things a dry run would create. */
		private $fake_id = 0;

		/** @var string[] */
		private $warnings = array();

		/** @var array<string,int> Attribute IDs handled in this run, by marker. */
		private $attribute_ids = array();

		/**
		 * Copy accounts into products. Safe to re-run.
		 *
		 * Creates the product types (one per account category), the product
		 * attributes and one product per account (title, menu order, type,
		 * values). Category descriptions become the APY footnote. Things it
		 * created before are found by their `_mbc_migrated_from` meta and left as
		 * they are, unless --update is given. Account posts are never changed.
		 *
		 * ## OPTIONS
		 *
		 * [--dry-run]
		 * : Report what would happen without writing anything.
		 *
		 * [--update]
		 * : Overwrite products, types and attributes created by an earlier run
		 * with the accounts' current values. This replaces any rate edits made on
		 * the products since.
		 *
		 * [--undo]
		 * : Delete every product, product type and attribute the migration
		 * created (found by `_mbc_migrated_from`). Accounts are untouched.
		 *
		 * [--yes]
		 * : Skip the confirmation for --undo and --update.
		 *
		 * ## EXAMPLES
		 *
		 *     wp rb-rates migrate-accounts --dry-run
		 *     wp rb-rates migrate-accounts
		 *     wp rb-rates migrate-accounts --undo --yes
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Flags.
		 */
		public function __invoke( $args, $assoc_args ) {
			$this->dry_run = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
			$this->update  = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'update', false );
			$undo          = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'undo', false );

			$this->check_requirements( $undo );

			if ( $this->dry_run ) {
				WP_CLI::log( 'Dry run: nothing will be written.' );
			}

			if ( $undo ) {
				if ( ! $this->dry_run ) {
					WP_CLI::confirm( 'Delete every product, product type and product attribute created by the accounts migration?', $assoc_args );
				}
				$this->undo();
				return;
			}

			if ( $this->update && ! $this->dry_run ) {
				WP_CLI::confirm( 'Overwrite migrated products, types and attributes with the accounts\' current values (rate edits made on products since will be lost)?', $assoc_args );
			}

			// Titles use <br>; under WP-CLI there is no user with unfiltered_html, so
			// kses would strip it. The source is our own database.
			kses_remove_filters();

			$categories = get_terms(
				array(
					'taxonomy'   => 'account-categories',
					'hide_empty' => false,
				)
			);
			if ( is_wp_error( $categories ) ) {
				WP_CLI::error( $categories->get_error_message() );
			}

			$types = array();
			foreach ( $categories as $category ) {
				$types[ $category->term_id ] = $this->migrate_category( $category );
			}

			$rows = array();
			foreach ( $this->get_accounts() as $account ) {
				$rows[] = $this->migrate_account( $account, $types );
			}

			if ( function_exists( 'mbc_clear_type_columns_cache' ) ) {
				mbc_clear_type_columns_cache();
			}

			\WP_CLI\Utils\format_items( 'table', $rows, array( 'account', 'product', 'action', 'type', 'menu_order', 'title' ) );

			foreach ( $this->warnings as $warning ) {
				WP_CLI::warning( $warning );
			}

			$summary = sprintf( '%d accounts processed.', count( $rows ) );
			if ( $this->dry_run ) {
				WP_CLI::success( 'Dry run finished. ' . $summary );
			} else {
				WP_CLI::success( $summary );
			}
		}

		/**
		 * Stop unless the plugin, ACF and the accounts post type are loaded.
		 *
		 * @param bool $undo Whether this is an undo, which doesn't need the source.
		 */
		private function check_requirements( $undo ) {
			$missing = array();
			foreach ( array( 'product', 'product-attribute' ) as $post_type ) {
				if ( ! post_type_exists( $post_type ) ) {
					$missing[] = "post type `$post_type`";
				}
			}
			if ( ! taxonomy_exists( 'product-type' ) ) {
				$missing[] = 'taxonomy `product-type`';
			}
			if ( ! function_exists( 'update_field' ) ) {
				$missing[] = 'Advanced Custom Fields';
			}
			if ( ! function_exists( 'mbc_get_type_columns' ) ) {
				$missing[] = 'the MBC Rate Management plugin';
			}
			if ( ! $undo ) {
				if ( ! post_type_exists( 'accounts' ) ) {
					$missing[] = 'post type `accounts`';
				}
				if ( ! taxonomy_exists( 'account-categories' ) ) {
					$missing[] = 'taxonomy `account-categories`';
				}
			}

			if ( $missing ) {
				WP_CLI::error( 'Missing: ' . implode( ', ', $missing ) . '. Activate MBC Rate Management (and ACF Pro) first.' );
			}
		}

		/**
		 * Every account that isn't trashed, in menu order.
		 *
		 * @return WP_Post[]
		 */
		private function get_accounts() {
			return get_posts(
				array(
					'post_type'        => 'accounts',
					'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
					'posts_per_page'   => -1,
					'orderby'          => array(
						'menu_order' => 'ASC',
						'ID'         => 'ASC',
					),
					'suppress_filters' => true,
				)
			);
		}

		/**
		 * Create (or find) the product type and attributes for an account category.
		 *
		 * @param WP_Term $category Account category.
		 * @return array{id:int,name:string,attributes:array<string,int>} Type ID and attribute IDs by field.
		 */
		private function migrate_category( $category ) {
			$name    = isset( $this->type_names[ $category->slug ] ) ? $this->type_names[ $category->slug ] : $category->name;
			$term_id = $this->find_term( $category->term_id );
			$created = false;

			if ( ! $term_id ) {
				$created = true;
				if ( $this->dry_run ) {
					$term_id = --$this->fake_id;
				} else {
					$term = wp_insert_term( $name, 'product-type', array( 'slug' => $category->slug ) );
					if ( is_wp_error( $term ) ) {
						WP_CLI::error( sprintf( 'Could not create product type "%s": %s', $name, $term->get_error_message() ) );
					}
					$term_id = (int) $term['term_id'];
					update_term_meta( $term_id, self::MARK, $category->term_id );
				}
				WP_CLI::log( sprintf( 'Product type "%s": %s.', $name, $this->dry_run ? 'would create' : "created ($term_id)" ) );
			} elseif ( $this->update ) {
				if ( ! $this->dry_run ) {
					wp_update_term( $term_id, 'product-type', array( 'name' => $name ) );
				}
				WP_CLI::log( sprintf( 'Product type "%s" (%d): %s.', $name, $term_id, $this->dry_run ? 'would update' : 'updated' ) );
			} else {
				WP_CLI::log( sprintf( 'Product type "%s" (%d): exists, left as is.', $name, $term_id ) );
			}

			$footnote   = $this->footnote_from_description( $category->description );
			$attributes = array();
			foreach ( $this->attributes as $field => $settings ) {
				$per_type             = ! empty( $settings['per_type'] );
				$source               = $per_type ? $field . ':' . $category->slug : $field;
				$title                = $per_type ? sprintf( '%s (%s)', $settings['title'], $name ) : $settings['title'];
				$attributes[ $field ] = $this->migrate_attribute( $source, $title, $settings, $per_type ? $footnote : null );
			}

			if ( $created || $this->update ) {
				$this->set_type_columns( $term_id, $attributes );
			} elseif ( $this->type_lacks_attributes( $term_id, $attributes ) ) {
				$this->add_missing_attributes( $term_id, $attributes );
			}

			return array(
				'id'         => $term_id,
				'name'       => $name,
				'attributes' => $attributes,
			);
		}

		/**
		 * Whether an existing product type is missing any of its migrated attributes
		 * (e.g. one was deleted and has just been created again).
		 *
		 * @param int               $term_id    Product type term ID.
		 * @param array<string,int> $attributes Attribute IDs by field.
		 * @return bool
		 */
		private function type_lacks_attributes( $term_id, $attributes ) {
			if ( $term_id <= 0 ) {
				return false;
			}
			$current = array_map( 'intval', (array) get_field( self::FIELD_ATTRIBUTES, 'product-type_' . $term_id, false ) );

			return (bool) array_diff( array_values( $attributes ), $current );
		}

		/**
		 * Add migrated attributes an existing type is missing (e.g. re-created
		 * after being deleted), leaving its other attributes and column settings
		 * alone. The plugin shows attributes without column settings at the end.
		 *
		 * @param int               $term_id    Product type term ID.
		 * @param array<string,int> $attributes Attribute IDs by field.
		 */
		private function add_missing_attributes( $term_id, $attributes ) {
			$current = array_map( 'intval', (array) get_field( self::FIELD_ATTRIBUTES, 'product-type_' . $term_id, false ) );
			$missing = array_values( array_diff( array_values( $attributes ), $current ) );

			WP_CLI::log( sprintf( 'Product type %d: %s %d missing attribute(s).', $term_id, $this->dry_run ? 'would add' : 'added', count( $missing ) ) );
			if ( ! $this->dry_run ) {
				update_field( self::FIELD_ATTRIBUTES, array_merge( array_filter( $current ), $missing ), 'product-type_' . $term_id );
			}
		}

		/**
		 * Give a product type its attributes, column headings and title heading.
		 *
		 * @param int               $term_id    Product type term ID.
		 * @param array<string,int> $attributes Attribute IDs by field, in column order.
		 */
		private function set_type_columns( $term_id, $attributes ) {
			if ( $this->dry_run ) {
				return;
			}

			update_field( self::FIELD_ATTRIBUTES, array_values( $attributes ), 'product-type_' . $term_id );

			$columns = array();
			foreach ( $attributes as $field => $attr_id ) {
				$columns[] = array(
					'id'      => $attr_id,
					// Per-type attributes are titled "APY (CDs)"; the heading stays "APY".
					'label'   => $this->attributes[ $field ]['title'],
					'visible' => true,
					'phone'   => true,
				);
			}
			update_term_meta( $term_id, 'mbc_columns', $columns );
			update_term_meta( $term_id, 'mbc_title_label', self::TITLE_LABEL );
		}

		/**
		 * Create (or find) one product attribute.
		 *
		 * @param string      $source   Marker value: field name, or field:category.
		 * @param string      $title    Attribute title.
		 * @param array       $settings Attribute settings from $this->attributes.
		 * @param string|null $footnote Footnote text, or null for none.
		 * @return int Attribute post ID (negative in a dry run).
		 */
		private function migrate_attribute( $source, $title, $settings, $footnote ) {
			if ( isset( $this->attribute_ids[ $source ] ) ) {
				return $this->attribute_ids[ $source ];
			}
			$this->attribute_ids[ $source ] = $this->save_attribute( $source, $title, $settings, $footnote );

			return $this->attribute_ids[ $source ];
		}

		/**
		 * Find, create or update one product attribute (see migrate_attribute()).
		 *
		 * @param string      $source   Marker value.
		 * @param string      $title    Attribute title.
		 * @param array       $settings Attribute settings.
		 * @param string|null $footnote Footnote text, or null for none.
		 * @return int Attribute post ID (negative in a dry run).
		 */
		private function save_attribute( $source, $title, $settings, $footnote ) {
			$attr_id = $this->find_post( 'product-attribute', $source );

			if ( $attr_id && ! $this->update ) {
				return $attr_id;
			}

			if ( $this->dry_run ) {
				WP_CLI::log( sprintf( 'Attribute "%s": %s.', $title, $attr_id ? 'would update' : 'would create' ) );
				return $attr_id ? $attr_id : --$this->fake_id;
			}

			$post = array(
				'post_type'   => 'product-attribute',
				'post_title'  => $title,
				'post_status' => 'publish',
			);
			if ( $attr_id ) {
				$post['ID'] = $attr_id;
				$result     = wp_update_post( wp_slash( $post ), true );
			} else {
				$result = wp_insert_post( wp_slash( $post ), true );
			}
			if ( is_wp_error( $result ) ) {
				WP_CLI::error( sprintf( 'Could not save attribute "%s": %s', $title, $result->get_error_message() ) );
			}
			$attr_id = (int) $result;

			update_post_meta( $attr_id, self::MARK, $source );
			update_field( self::FIELD_DATA_TYPE, $settings['type'], $attr_id );
			update_field( self::FIELD_MARKERS, isset( $settings['marker'] ) ? $settings['marker'] : '', $attr_id );
			update_field( self::FIELD_MANAGED, ! empty( $settings['managed'] ) ? 1 : 0, $attr_id );

			if ( null !== $footnote && '' !== $footnote ) {
				update_post_meta( $attr_id, 'mbc_footnote_text', wp_slash( $footnote ) );
			} else {
				delete_post_meta( $attr_id, 'mbc_footnote_text' );
			}

			WP_CLI::log( sprintf( 'Attribute "%s": %s (%d).', $title, isset( $post['ID'] ) ? 'updated' : 'created', $attr_id ) );

			return $attr_id;
		}

		/**
		 * Turn a category description into attribute footnote text.
		 *
		 * Drops the leading "*" (the attribute's footnote marker shows it), turns
		 * paragraphs into line breaks and keeps only the HTML footnotes allow.
		 * Shortcodes such as [current_date] are kept as written.
		 *
		 * @param string $description Category description.
		 * @return string Footnote text.
		 */
		private function footnote_from_description( $description ) {
			$text = trim( str_replace( array( "\r\n", "\r" ), "\n", (string) $description ) );
			$text = preg_replace( '/^\*(?!\*)\s*/', '', $text );
			$text = preg_replace( "/\n{2,}/", '<br><br>', $text );
			$text = str_replace( "\n", '<br>', $text );

			$allowed = function_exists( 'mbc_footnote_allowed_html' ) ? mbc_footnote_allowed_html() : array(
				'a'      => array( 'href' => true ),
				'br'     => array(),
				'em'     => array(),
				'strong' => array(),
			);

			return trim( wp_kses( $text, $allowed ) );
		}

		/**
		 * Create, update or skip the product for one account.
		 *
		 * @param WP_Post $account Account post.
		 * @param array   $types   Types from migrate_category(), by category term ID.
		 * @return array Report row.
		 */
		private function migrate_account( $account, $types ) {
			$report = array(
				'account'    => $account->ID,
				'product'    => '',
				'action'     => '',
				'type'       => '',
				'menu_order' => $account->menu_order,
				'title'      => $account->post_title,
			);

			$categories = get_the_terms( $account->ID, 'account-categories' );
			if ( empty( $categories ) || is_wp_error( $categories ) ) {
				$report['action'] = 'skipped';
				$this->warnings[] = sprintf( 'Account %d "%s" has no category, so it was skipped.', $account->ID, $account->post_title );
				return $report;
			}
			if ( count( $categories ) > 1 ) {
				$this->warnings[] = sprintf( 'Account %d "%s" has %d categories; only "%s" was used.', $account->ID, $account->post_title, count( $categories ), $categories[0]->name );
			}
			$type           = $types[ $categories[0]->term_id ];
			$report['type'] = $type['name'];

			$product_id        = $this->find_post( 'product', $account->ID );
			$report['product'] = $product_id ? $product_id : '';

			if ( $product_id && ! $this->update ) {
				$report['action'] = 'exists';
				return $report;
			}

			$row = $this->build_row( $account, $type['attributes'] );

			if ( $this->dry_run ) {
				$report['action'] = $product_id ? 'would update' : 'would create';
				return $report;
			}

			$post = array(
				'post_type'   => 'product',
				'post_title'  => $account->post_title,
				'post_name'   => $account->post_name,
				'post_status' => $account->post_status,
				'menu_order'  => $account->menu_order,
			);
			if ( $product_id ) {
				// Keep the product's own status (e.g. archived) when updating.
				unset( $post['post_status'] );
				$post['ID'] = $product_id;
				$result     = wp_update_post( wp_slash( $post ), true );
			} else {
				$result = wp_insert_post( wp_slash( $post ), true );
			}
			if ( is_wp_error( $result ) ) {
				$report['action'] = 'failed';
				$this->warnings[] = sprintf( 'Account %d "%s": %s', $account->ID, $account->post_title, $result->get_error_message() );
				return $report;
			}

			$report['action']  = $product_id ? 'updated' : 'created';
			$product_id        = (int) $result;
			$report['product'] = $product_id;

			update_post_meta( $product_id, self::MARK, $account->ID );
			wp_set_object_terms( $product_id, array( $type['id'] ), 'product-type' );
			update_field( self::FIELD_PRODUCT_TYPE, $type['id'], $product_id );
			update_post_meta(
				$product_id,
				'product_attributes_data',
				wp_slash(
					array(
						'rows'            => array( $row ),
						'enable_repeater' => false,
					)
				)
			);

			$highlight = (string) get_post_meta( $account->ID, 'title_highlight_color', true );
			if ( '' !== $highlight ) {
				update_post_meta( $product_id, self::HIGHLIGHT_META, $highlight );
			} else {
				delete_post_meta( $product_id, self::HIGHLIGHT_META );
			}

			return $report;
		}

		/**
		 * Build a product's value row from an account's fields.
		 *
		 * @param WP_Post           $account    Account post.
		 * @param array<string,int> $attributes Attribute IDs by field.
		 * @return array Row keyed by attribute ID.
		 */
		private function build_row( $account, $attributes ) {
			$row = array();

			foreach ( $attributes as $field => $attr_id ) {
				$settings = $this->attributes[ $field ];
				$raw      = get_post_meta( $account->ID, $field, true );

				if ( 'button' === $settings['type'] ) {
					$link = is_array( $raw ) ? $raw : maybe_unserialize( $raw );
					if ( is_array( $link ) && ! empty( $link['url'] ) ) {
						$row[ $attr_id ] = array(
							'text'      => isset( $link['title'] ) ? sanitize_text_field( $link['title'] ) : '',
							'url'       => esc_url_raw( $link['url'] ),
							'newWindow' => isset( $link['target'] ) && '_blank' === $link['target'],
						);
					}
					continue;
				}

				if ( 'fdic_insured' === $field ) {
					// The theme printed "Yes" for a truthy ACF true/false, "No" otherwise.
					$value = ! empty( $raw ) ? 'Yes' : 'No';
				} else {
					$value = trim( sanitize_text_field( is_scalar( $raw ) ? (string) $raw : '' ) );
				}

				if ( '' === $value ) {
					$this->warnings[] = sprintf( 'Account %d "%s" has no %s, so its product is hidden from tables until it is filled in.', $account->ID, $account->post_title, $settings['title'] );
					continue;
				}

				if ( ! empty( $settings['managed'] ) && function_exists( 'mbc_format_rate_value' ) ) {
					$formatted = mbc_format_rate_value( $value, $settings['type'] );
					if ( is_wp_error( $formatted ) ) {
						$this->warnings[] = sprintf( 'Account %d "%s": %s "%s" is not a rate the Rates page accepts; copied as is.', $account->ID, $account->post_title, $settings['title'], $value );
					} else {
						$value = $formatted;
					}
				}

				$row[ $attr_id ] = $value;
			}

			return $row;
		}

		/**
		 * Delete everything the migration created.
		 */
		private function undo() {
			$counts = array(
				'product'           => 0,
				'product-attribute' => 0,
				'product-type'      => 0,
			);

			foreach ( array( 'product', 'product-attribute' ) as $post_type ) {
				foreach ( $this->find_all_posts( $post_type ) as $post_id ) {
					if ( ! $this->dry_run ) {
						wp_delete_post( $post_id, true );
					}
					++$counts[ $post_type ];
				}
			}

			$terms = get_terms(
				array(
					'taxonomy'   => 'product-type',
					'hide_empty' => false,
					'fields'     => 'ids',
					'meta_query' => array(
						array(
							'key'     => self::MARK,
							'compare' => 'EXISTS',
						),
					),
				)
			);
			foreach ( is_wp_error( $terms ) ? array() : $terms as $term_id ) {
				if ( ! $this->dry_run ) {
					wp_delete_term( $term_id, 'product-type' );
				}
				++$counts['product-type'];
			}

			if ( function_exists( 'mbc_clear_type_columns_cache' ) ) {
				mbc_clear_type_columns_cache();
			}

			$message = sprintf(
				'%d products, %d product attributes and %d product types',
				$counts['product'],
				$counts['product-attribute'],
				$counts['product-type']
			);
			WP_CLI::success( ( $this->dry_run ? 'Would delete ' : 'Deleted ' ) . $message . '. Accounts were not touched.' );
		}

		/**
		 * Find a post the migration created, by its marker.
		 *
		 * @param string     $post_type Post type.
		 * @param int|string $source    Marker value.
		 * @return int Post ID, 0 if none.
		 */
		private function find_post( $post_type, $source ) {
			$ids = get_posts(
				array(
					'post_type'        => $post_type,
					// Every status, so archived or trashed items aren't created again.
					'post_status'      => array_merge( array_keys( get_post_stati() ), array( 'trash' ) ),
					'posts_per_page'   => 2,
					'fields'           => 'ids',
					'orderby'          => 'ID',
					'order'            => 'ASC',
					'suppress_filters' => true,
					'meta_query'       => array(
						array(
							'key'   => self::MARK,
							'value' => (string) $source,
						),
					),
				)
			);

			if ( count( $ids ) > 1 ) {
				$this->warnings[] = sprintf( 'More than one %s is marked as migrated from %s; using %d.', $post_type, $source, $ids[0] );
			}

			return $ids ? (int) $ids[0] : 0;
		}

		/**
		 * All posts of a type the migration created, in any status.
		 *
		 * @param string $post_type Post type.
		 * @return int[] Post IDs.
		 */
		private function find_all_posts( $post_type ) {
			return array_map(
				'intval',
				get_posts(
					array(
						'post_type'        => $post_type,
						'post_status'      => array_merge( array_keys( get_post_stati() ), array( 'trash' ) ),
						'posts_per_page'   => -1,
						'fields'           => 'ids',
						'suppress_filters' => true,
						'meta_query'       => array(
							array(
								'key'     => self::MARK,
								'compare' => 'EXISTS',
							),
						),
					)
				)
			);
		}

		/**
		 * Find a product type the migration created from a category.
		 *
		 * @param int $category_id Account category term ID.
		 * @return int Product type term ID, 0 if none.
		 */
		private function find_term( $category_id ) {
			$terms = get_terms(
				array(
					'taxonomy'   => 'product-type',
					'hide_empty' => false,
					'fields'     => 'ids',
					'number'     => 1,
					'meta_query' => array(
						array(
							'key'   => self::MARK,
							'value' => (string) $category_id,
						),
					),
				)
			);

			return ! is_wp_error( $terms ) && $terms ? (int) $terms[0] : 0;
		}
	}
}

WP_CLI::add_command( 'rb-rates migrate-accounts', 'MBC_RB_Migrate_Accounts_Command' );
