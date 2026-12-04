<?php
/**
 * WP-CLI: swap the theme's rate blocks for the MBC Rate Management plugin's blocks.
 *
 *   kindling/rates-table    -> matchbox/product-table (product type, sorted by menu order)
 *   kindling/rate-accordion -> matchbox/product-card  (single product)
 *
 * Run `wp rb-rates migrate-accounts` first: the swap finds each block's new
 * product type or product through the `_mbc_migrated_from` meta that the
 * migration writes on product-type terms and products.
 *
 * Only the kindling block comments change; the rest of post_content stays
 * byte for byte. Before a post is written, its original content is saved in
 * post meta (`_rb_rates_swap_original`) and the update makes a revision, so
 * `--undo` can put it back. Safe to re-run: posts without kindling rate
 * blocks are skipped.
 *
 * @package MBC_Rate_Management
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

if ( ! class_exists( 'MBC_RB_Swap_Blocks_Command' ) ) {

	/**
	 * Swaps kindling rate blocks for plugin blocks, and undoes the swap.
	 */
	class MBC_RB_Swap_Blocks_Command {

		const META_ORIGINAL = '_rb_rates_swap_original';
		const META_RESULT   = '_rb_rates_swap_result';
		const META_SOURCE   = '_mbc_migrated_from';

		const TABLE_BLOCK = 'matchbox/product-table';
		const CARD_BLOCK  = 'matchbox/product-card';

		/**
		 * Matches a kindling rate block comment, self-closing or with a closing comment.
		 * Group 1: block name suffix. Group 2: the attributes JSON, if any.
		 */
		const BLOCK_PATTERN = '#<!--\s+wp:kindling/(rates-table|rate-accordion)(?:\s+(\{.*?\}))?\s+(?:/-->|-->.*?<!--\s+/wp:kindling/\1\s+-->)#s';

		/**
		 * Errors found while planning, keyed by post ID.
		 *
		 * @var array
		 */
		private $errors = array();

		/**
		 * Replace kindling/rates-table and kindling/rate-accordion blocks with the plugin's blocks.
		 *
		 * Checks every post type except revisions, in any status but trash and
		 * auto-draft. Stops without writing anything if any block can't be mapped.
		 *
		 * ## OPTIONS
		 *
		 * [--dry-run]
		 * : List the changes without writing them.
		 *
		 * [--undo]
		 * : Restore the content saved before the swap and remove the swap meta.
		 *
		 * [--force]
		 * : With --undo, also restore posts edited since the swap (their later edits are lost).
		 *
		 * ## EXAMPLES
		 *
		 *     wp rb-rates swap-blocks --dry-run
		 *     wp rb-rates swap-blocks
		 *     wp rb-rates swap-blocks --undo
		 *
		 * @param array $args       Positional arguments (unused).
		 * @param array $assoc_args Flags.
		 */
		public function __invoke( $args, $assoc_args ) {
			$dry_run = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );

			if ( \WP_CLI\Utils\get_flag_value( $assoc_args, 'undo', false ) ) {
				$this->undo( $dry_run, (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false ) );
				return;
			}

			$this->swap( $dry_run );
		}

		/**
		 * Plans every change first, then writes only if nothing failed to map.
		 *
		 * @param bool $dry_run Print only.
		 */
		private function swap( $dry_run ) {
			if ( ! taxonomy_exists( 'product-type' ) || ! post_type_exists( 'product' ) ) {
				WP_CLI::error( 'The MBC Rate Management plugin is not active (no product post type or product-type taxonomy).' );
			}

			$plans = array();
			foreach ( $this->find_posts( '%<!-- wp:kindling/rate%' ) as $post ) {
				$new_content = $this->convert( $post );
				if ( null !== $new_content && $new_content !== $post->post_content ) {
					$plans[] = array( $post, $new_content );
				}
			}

			if ( $this->errors ) {
				foreach ( $this->errors as $post_id => $messages ) {
					foreach ( $messages as $message ) {
						WP_CLI::warning( sprintf( 'Post %d: %s', $post_id, $message ) );
					}
				}
				WP_CLI::error( 'Nothing was changed. Fix the mappings above (did `wp rb-rates migrate-accounts` run?) and try again.' );
			}

			if ( ! $plans ) {
				WP_CLI::success( 'No kindling rate blocks found. Nothing to do.' );
				return;
			}

			if ( $dry_run ) {
				WP_CLI::success( sprintf( 'Dry run: %d post(s) would change.', count( $plans ) ) );
				return;
			}

			$this->without_kses(
				function () use ( $plans ) {
					foreach ( $plans as $plan ) {
						list( $post, $new_content ) = $plan;

						// Keep the very first original if a partial earlier run left one.
						if ( '' === (string) get_post_meta( $post->ID, self::META_ORIGINAL, true ) ) {
							update_post_meta( $post->ID, self::META_ORIGINAL, wp_slash( $post->post_content ) );
						}

						$this->write_content( $post->ID, $new_content );
						update_post_meta( $post->ID, self::META_RESULT, md5( get_post_field( 'post_content', $post->ID, 'raw' ) ) );
						WP_CLI::log( sprintf( 'Updated post %d.', $post->ID ) );
					}
				}
			);

			WP_CLI::success( sprintf( '%d post(s) updated. Undo with `wp rb-rates swap-blocks --undo`.', count( $plans ) ) );
		}

		/**
		 * Restores the saved originals.
		 *
		 * @param bool $dry_run Print only.
		 * @param bool $force   Restore posts edited since the swap too.
		 */
		private function undo( $dry_run, $force ) {
			// Every post type and status: 'any' would leave out types excluded from search, like wp_block.
			$post_ids = get_posts(
				array(
					'post_type'        => array_values( get_post_types() ),
					'post_status'      => array_keys( get_post_stati() ),
					'posts_per_page'   => -1,
					'fields'           => 'ids',
					'orderby'          => 'ID',
					'order'            => 'ASC',
					'meta_key'         => self::META_ORIGINAL, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'suppress_filters' => true,
				)
			);

			if ( ! $post_ids ) {
				WP_CLI::success( 'No swapped posts found. Nothing to undo.' );
				return;
			}

			$restored = 0;
			$skipped  = 0;

			$this->without_kses(
				function () use ( $post_ids, $dry_run, $force, &$restored, &$skipped ) {
					foreach ( $post_ids as $post_id ) {
						$original = (string) get_post_meta( $post_id, self::META_ORIGINAL, true );
						$current  = (string) get_post_field( 'post_content', $post_id, 'raw' );
						$edited   = md5( $current ) !== (string) get_post_meta( $post_id, self::META_RESULT, true );

						if ( $edited && ! $force ) {
							WP_CLI::warning( sprintf( 'Post %d was edited after the swap; skipped. Use --force to restore it anyway (those edits are lost).', $post_id ) );
							++$skipped;
							continue;
						}

						if ( $dry_run ) {
							WP_CLI::log( sprintf( 'Would restore post %d.', $post_id ) );
							++$restored;
							continue;
						}

						$this->write_content( $post_id, $original );
						delete_post_meta( $post_id, self::META_ORIGINAL );
						delete_post_meta( $post_id, self::META_RESULT );
						WP_CLI::log( sprintf( 'Restored post %d.', $post_id ) );
						++$restored;
					}
				}
			);

			$message = sprintf( '%s %d post(s), skipped %d.', $dry_run ? 'Dry run: would restore' : 'Restored', $restored, $skipped );
			if ( $skipped ) {
				WP_CLI::warning( $message );
			} else {
				WP_CLI::success( $message );
			}
		}

		/**
		 * Posts whose content matches a LIKE pattern, in every post type but revisions.
		 *
		 * @param string $like SQL LIKE pattern.
		 * @return WP_Post[]
		 */
		private function find_posts( $like ) {
			global $wpdb;

			$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts}
					WHERE post_content LIKE %s
					AND post_type <> 'revision'
					AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' )
					ORDER BY ID",
					$like
				)
			);

			return array_filter( array_map( 'get_post', $ids ) );
		}

		/**
		 * Returns the post's content with each kindling rate block replaced, logging each one.
		 *
		 * @param WP_Post $post Post.
		 * @return string|null New content, or null if a block couldn't be mapped.
		 */
		private function convert( $post ) {
			$failed  = false;
			$content = preg_replace_callback(
				self::BLOCK_PATTERN,
				function ( $match ) use ( $post, &$failed ) {
					$parsed = parse_blocks( $match[0] );
					$attrs  = isset( $parsed[0]['attrs'] ) && is_array( $parsed[0]['attrs'] ) ? $parsed[0]['attrs'] : array();
					$data   = isset( $attrs['data'] ) && is_array( $attrs['data'] ) ? $attrs['data'] : array();

					$new = 'rates-table' === $match[1]
						? $this->table_block( $post->ID, $data )
						: $this->card_block( $post->ID, $data );

					if ( null === $new ) {
						$failed = true;
						return $match[0];
					}

					// Keep the editor's extra class and anchor, if any.
					foreach ( array( 'className', 'anchor' ) as $key ) {
						if ( ! empty( $attrs[ $key ] ) ) {
							$new['attrs'][ $key ] = $attrs[ $key ];
						}
					}

					$replacement = serialize_block( $new );
					WP_CLI::log( sprintf( 'Post %d (%s, %s "%s"): kindling/%s -> %s', $post->ID, $post->post_status, $post->post_type, $post->post_title, $match[1], $replacement ) );
					return $replacement;
				},
				$post->post_content
			);

			if ( null === $content ) {
				$this->errors[ $post->ID ][] = 'Could not scan the content (regex error ' . preg_last_error() . ').';
				return null;
			}

			// A kindling rate block the pattern didn't match (unexpected markup) would be left behind.
			if ( ! $failed && preg_match( '#<!--\s+wp:kindling/rate(s-table|-accordion)[\s/]#', $content ) ) {
				$this->errors[ $post->ID ][] = 'Has kindling rate block markup the script does not recognise.';
				return null;
			}

			return $failed ? null : $content;
		}

		/**
		 * Product Table block for a rates-table block.
		 *
		 * @param int   $post_id Post ID (for errors).
		 * @param array $data    ACF block data.
		 * @return array|null Block, or null if unmapped.
		 */
		private function table_block( $post_id, $data ) {
			$category_id = isset( $data['choose_category'] ) ? absint( $data['choose_category'] ) : 0;
			if ( ! $category_id ) {
				$this->errors[ $post_id ][] = 'A kindling/rates-table block has no category selected.';
				return null;
			}

			$terms = get_terms(
				array(
					'taxonomy'   => 'product-type',
					'hide_empty' => false,
					'fields'     => 'ids',
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'   => self::META_SOURCE,
							'value' => (string) $category_id,
						),
					),
				)
			);

			if ( is_wp_error( $terms ) || 1 !== count( $terms ) ) {
				$this->errors[ $post_id ][] = sprintf(
					'Account category %d maps to %d product types (expected 1).',
					$category_id,
					is_wp_error( $terms ) ? 0 : count( $terms )
				);
				return null;
			}

			return $this->block(
				self::TABLE_BLOCK,
				array(
					'productType' => (string) $terms[0],
					'sortOrder'   => 'menu-order',
				)
			);
		}

		/**
		 * Product Card block for a rate-accordion block.
		 *
		 * @param int   $post_id Post ID (for errors).
		 * @param array $data    ACF block data.
		 * @return array|null Block, or null if unmapped.
		 */
		private function card_block( $post_id, $data ) {
			$account_id = isset( $data['account'] ) ? absint( $data['account'] ) : 0;
			if ( ! $account_id ) {
				$this->errors[ $post_id ][] = 'A kindling/rate-accordion block has no account selected.';
				return null;
			}

			$products = get_posts(
				array(
					'post_type'        => 'product',
					'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
					'posts_per_page'   => -1,
					'fields'           => 'ids',
					'suppress_filters' => true,
					'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'   => self::META_SOURCE,
							'value' => (string) $account_id,
						),
					),
				)
			);

			if ( 1 !== count( $products ) ) {
				$this->errors[ $post_id ][] = sprintf( 'Account %d maps to %d products (expected 1).', $account_id, count( $products ) );
				return null;
			}

			// The accordion's summary already names the account, so the card leaves out its own title.
			return $this->block(
				self::CARD_BLOCK,
				array(
					'productId' => (int) $products[0],
					'showTitle' => false,
				)
			);
		}

		/**
		 * A parsed-block array for serialize_block().
		 *
		 * @param string $name  Block name.
		 * @param array  $attrs Attributes.
		 * @return array
		 */
		private function block( $name, $attrs ) {
			return array(
				'blockName'    => $name,
				'attrs'        => $attrs,
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			);
		}

		/**
		 * Writes post_content through wp_update_post so a revision is kept.
		 *
		 * @param int    $post_id Post ID.
		 * @param string $content Raw content.
		 */
		private function write_content( $post_id, $content ) {
			$result = wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => wp_slash( $content ),
				),
				true
			);

			if ( is_wp_error( $result ) ) {
				WP_CLI::error( sprintf( 'Post %d: %s', $post_id, $result->get_error_message() ) );
			}

			if ( get_post_field( 'post_content', $post_id, 'raw' ) !== $content ) {
				WP_CLI::error( sprintf( 'Post %d: the saved content differs from what was written. Stopping.', $post_id ) );
			}
		}

		/**
		 * Runs a callback with content filtering off, so saving as no user (WP-CLI)
		 * doesn't strip markup the page already has.
		 *
		 * @param callable $callback Callback.
		 */
		private function without_kses( $callback ) {
			$had_filters = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
			kses_remove_filters();
			try {
				$callback();
			} finally {
				if ( $had_filters ) {
					kses_init_filters();
				}
			}
		}
	}

	WP_CLI::add_command( 'rb-rates swap-blocks', 'MBC_RB_Swap_Blocks_Command' );
}
