<?php
/**
 * Product Tables Block Render Callback.
 *
 * Renders a table for wide containers and a card list for narrow ones. A
 * container query in style.scss shows one and hides the other, so screen
 * readers only ever get one of them.
 *
 * @package MBC_Rate_Management
 * @category Blocks
 * @author Matchbox Design Group
 * @license GPL-2.0-or-later https://www.gnu.org/licenses/gpl-2.0.html
 */

/**
 * Render callback for the Product Tables block.
 *
 * @param array $attributes Block attributes.
 * @return string Rendered HTML.
 */
function mbc_render_product_tables_block( $attributes ) {
	$is_preview      = mbc_product_table_is_editor_preview();
	$product_type_id = isset( $attributes['productType'] ) ? absint( $attributes['productType'] ) : 0;

	if ( ! $product_type_id ) {
		return mbc_product_table_notice( __( 'Please select a product type in the block settings.', 'mbc-rate-management' ), $is_preview );
	}

	$product_type = get_term( $product_type_id, 'product-type' );
	if ( ! $product_type || is_wp_error( $product_type ) ) {
		return mbc_product_table_notice( __( 'Invalid product type selected.', 'mbc-rate-management' ), $is_preview );
	}

	$is_minimal = isset( $attributes['tableLayout'] ) && '2' === (string) $attributes['tableLayout'];

	// Visible columns in the type's order, split into values and buttons.
	$value_columns  = array();
	$button_columns = array();
	foreach ( mbc_get_type_columns( $product_type_id ) as $column ) {
		if ( ! $column['visible'] ) {
			continue;
		}
		if ( 'button' === $column['data_type'] ) {
			$button_columns[] = $column;
		} else {
			$value_columns[] = $column;
		}
	}

	if ( ! $value_columns ) {
		return mbc_product_table_notice( __( 'This product type has no visible columns.', 'mbc-rate-management' ), $is_preview );
	}

	// Standard puts buttons last. Minimal links the name with the first button instead.
	$columns     = $is_minimal ? $value_columns : array_merge( $value_columns, $button_columns );
	$link_column = $is_minimal && $button_columns ? $button_columns[0] : null;

	$items = mbc_product_table_items( $product_type_id, $is_preview, mbc_product_table_sort_order( $attributes ) );

	if ( ! $items ) {
		return mbc_product_table_notice( __( 'No products found for this type.', 'mbc-rate-management' ), $is_preview );
	}

	$uid = wp_unique_id( 'mbc-product-table-' );

	// Footnotes: only value columns with both a marker and text get a list entry.
	// Button headings show no label, so their footnotes would have nothing pointing at them.
	$footnotes = array();
	foreach ( $value_columns as $column ) {
		if ( '' !== $column['footnote_marker'] && '' !== $column['footnote_text'] ) {
			$footnotes[ $column['id'] ] = array(
				'id'     => $uid . '-fn-' . $column['id'],
				'marker' => $column['footnote_marker'],
				'text'   => $column['footnote_text'],
				'phone'  => $column['phone'],
			);
		}
	}

	$title_label = isset( $attributes['titleColumnLabel'] ) ? trim( (string) $attributes['titleColumnLabel'] ) : '';
	if ( '' === $title_label ) {
		$title_label = mbc_get_type_title_label( $product_type_id );
	}

	$context = array(
		'columns'     => $columns,
		'footnotes'   => $footnotes,
		'link_column' => $link_column,
		'heading'     => 'h' . mbc_product_table_heading_level( $attributes ),
		'type_id'     => $product_type_id,
	);

	$wrapper = array( 'class' => 'mbc-pt mbc-pt--' . ( $is_minimal ? 'minimal' : 'standard' ) );
	if ( ! empty( $attributes['anchor'] ) ) {
		$wrapper['id'] = $attributes['anchor'];
	}
	$wrapper_attributes = get_block_wrapper_attributes( $wrapper );

	ob_start();
	?>
	<div <?php echo $wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
		<?php // Focusable so keyboard users can scroll a table wider than its container. ?>
		<div class="mbc-pt__table-wrap" role="region" tabindex="0" aria-labelledby="<?php echo esc_attr( $uid . '-caption' ); ?>">
			<table class="mbc-pt__table">
				<caption id="<?php echo esc_attr( $uid . '-caption' ); ?>" class="mbc-pt__sr-only">
					<?php
					/* translators: %s: product type name. */
					echo esc_html( sprintf( __( '%s rates', 'mbc-rate-management' ), $product_type->name ) );
					?>
				</caption>
				<thead>
					<tr>
						<th scope="col" class="mbc-pt__col-name"><?php echo esc_html( $title_label ); ?></th>
						<?php foreach ( $columns as $column ) : ?>
							<?php if ( 'button' === $column['data_type'] ) : ?>
								<th scope="col" class="mbc-pt__col-action"><span class="mbc-pt__sr-only"><?php esc_html_e( 'Action', 'mbc-rate-management' ); ?></span></th>
							<?php else : ?>
								<th scope="col" class="<?php echo esc_attr( mbc_product_table_cell_class( $column ) ); ?>"><?php mbc_product_table_label( $column, $footnotes ); ?></th>
							<?php endif; ?>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $items as $item ) : ?>
						<?php $row_class = mbc_product_table_row_class( $item, $product_type_id, $item['missing'] ? array( 'mbc-pt__hidden-row' ) : array() ); ?>
						<tr<?php echo '' !== $row_class ? ' class="' . esc_attr( $row_class ) . '"' : ''; ?>>
							<th scope="row" class="mbc-pt__col-name">
								<?php mbc_product_table_name( $item, $context ); ?>
							</th>
							<?php foreach ( $columns as $column ) : ?>
								<td class="<?php echo esc_attr( mbc_product_table_cell_class( $column ) ); ?>">
									<?php
									if ( 'button' === $column['data_type'] ) {
										mbc_product_table_button( $item, $column );
									} else {
										mbc_product_table_values( $item, $column );
									}
									?>
								</td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<ul class="mbc-pt__cards" role="list" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product type name. */ __( '%s rates', 'mbc-rate-management' ), $product_type->name ) ); ?>">
			<?php foreach ( $items as $item ) : ?>
				<?php mbc_product_table_card( $item, $context ); ?>
			<?php endforeach; ?>
		</ul>

		<?php if ( $footnotes ) : ?>
			<ul class="mbc-pt__footnotes" role="list">
				<?php foreach ( $footnotes as $footnote ) : ?>
					<li id="<?php echo esc_attr( $footnote['id'] ); ?>" tabindex="-1"<?php echo $footnote['phone'] ? '' : ' class="mbc-pt__footnote--no-phone"'; ?>>
						<span class="mbc-pt__footnote-marker"><?php echo esc_html( $footnote['marker'] ); ?></span>
						<span class="mbc-pt__footnote-text"><?php echo mbc_footnote_html( $footnote['text'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by wp_kses() in mbc_footnote_html(). ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Whether this render is the block editor preview (ServerSideRender).
 *
 * @return bool
 */
function mbc_product_table_is_editor_preview() {
	if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
		return false;
	}

	$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';

	return 0 === strpos( $route, '/wp/v2/block-renderer/' ) && current_user_can( 'edit_posts' );
}

/**
 * Get the heading level for card titles.
 *
 * @param array $attributes Block attributes.
 * @return int Level from 2 to 6, 3 by default.
 */
function mbc_product_table_heading_level( $attributes ) {
	$level = isset( $attributes['cardHeadingLevel'] ) ? absint( $attributes['cardHeadingLevel'] ) : 3;

	return $level >= 2 && $level <= 6 ? $level : 3;
}

/**
 * Render a notice. Visitors see nothing; editors see the message.
 *
 * @param string $message    Message.
 * @param bool   $is_preview Whether this is the editor preview.
 * @return string HTML.
 */
function mbc_product_table_notice( $message, $is_preview ) {
	if ( ! $is_preview ) {
		return '';
	}

	return '<div ' . get_block_wrapper_attributes( array( 'class' => 'mbc-pt mbc-pt--notice' ) ) . '><p class="mbc-pt__notice">' . esc_html( $message ) . '</p></div>';
}

/**
 * Sort orders the blocks offer.
 *
 * - title-number: by the first number in the title, then by title (MBC's
 *   CDs: "3 Month", "6 Month", "12 Month").
 * - menu-order:   by the product's menu order, then by title.
 *
 * @return string[] Sort keys.
 */
function mbc_product_table_sort_orders() {
	return array( 'title-number', 'menu-order' );
}

/**
 * Get the sort order from block attributes.
 *
 * @param array $attributes Block attributes.
 * @return string A key from mbc_product_table_sort_orders(), title-number by default.
 */
function mbc_product_table_sort_order( $attributes ) {
	$sort = isset( $attributes['sortOrder'] ) ? (string) $attributes['sortOrder'] : '';

	return in_array( $sort, mbc_product_table_sort_orders(), true ) ? $sort : 'title-number';
}

/**
 * Get the products to show, in the given order.
 *
 * Products missing a value in their first row are left out on the site
 * (see mbc_get_missing_columns()). In the editor preview they stay, flagged
 * with what is missing.
 *
 * @param int    $product_type_id Product type term ID.
 * @param bool   $is_preview      Whether this is the editor preview.
 * @param string $sort            A key from mbc_product_table_sort_orders().
 * @return array[] Items with keys id, title (may contain <br>), rows and missing (labels).
 */
function mbc_product_table_items( $product_type_id, $is_preview, $sort = 'title-number' ) {
	$products = get_posts(
		array(
			'post_type'      => 'product',
			'posts_per_page' => -1,
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => 'product-type',
					'field'    => 'term_id',
					'terms'    => $product_type_id,
				),
			),
		)
	);

	usort(
		$products,
		function ( $a, $b ) use ( $sort ) {
			if ( 'menu-order' === $sort ) {
				$diff = (int) $a->menu_order - (int) $b->menu_order;
			} else {
				preg_match( '/\d+/', $a->post_title, $matches_a );
				preg_match( '/\d+/', $b->post_title, $matches_b );

				$diff = ( isset( $matches_a[0] ) ? intval( $matches_a[0] ) : 0 ) - ( isset( $matches_b[0] ) ? intval( $matches_b[0] ) : 0 );
			}

			return $diff ? $diff : strcmp( $a->post_title, $b->post_title );
		}
	);

	$items = array();
	foreach ( $products as $product ) {
		$rows    = mbc_get_product_rows( $product->ID );
		$missing = mbc_get_missing_columns( $rows, $product_type_id );

		if ( $missing && ! $is_preview ) {
			continue;
		}

		$items[] = array(
			'id'      => $product->ID,
			'title'   => get_the_title( $product ),
			'rows'    => $rows ? $rows : array( array() ),
			'missing' => $missing,
		);
	}

	return $items;
}

/**
 * Get a text value from a row.
 *
 * @param array $row     Row values keyed by attribute ID.
 * @param int   $attr_id Attribute ID.
 * @return string Trimmed value, empty if not set.
 */
function mbc_product_table_text( $row, $attr_id ) {
	$value = isset( $row[ $attr_id ] ) ? $row[ $attr_id ] : '';

	return is_scalar( $value ) ? trim( (string) $value ) : '';
}

/**
 * Get the first usable link for a button column across a product's rows.
 *
 * @param array $item    Item from mbc_product_table_items().
 * @param array $column  Button column.
 * @return array|null Link with keys url, text and new_window.
 */
function mbc_product_table_link( $item, $column ) {
	foreach ( $item['rows'] as $row ) {
		$value = isset( $row[ $column['id'] ] ) ? $row[ $column['id'] ] : null;
		$url   = is_array( $value ) && isset( $value['url'] ) ? esc_url_raw( $value['url'] ) : '';
		if ( '' !== $url ) {
			$text = isset( $value['text'] ) ? trim( (string) $value['text'] ) : '';

			return array(
				'url'        => $url,
				'text'       => '' !== $text ? $text : $column['label'],
				'new_window' => ! empty( $value['newWindow'] ),
			);
		}
	}

	return null;
}

/**
 * Get the class attribute value for a product's table row and phone card.
 *
 * The plugin adds no classes of its own beyond the ones passed in. Themes
 * use the mbc_product_table_row_class filter to add their own, for example
 * from a product's post meta, and style them.
 *
 * @param array    $item            Item from mbc_product_table_items().
 * @param int      $product_type_id Product type term ID.
 * @param string[] $classes         The plugin's own classes.
 * @return string Space-separated class names, empty if none.
 */
function mbc_product_table_row_class( $item, $product_type_id, $classes = array() ) {
	/**
	 * Filters the classes on a product's Product Table row (<tr>) and phone card (<li>).
	 *
	 * @param string[] $classes         Class names. The card always has mbc-pt__card.
	 * @param array    $item            Product: id, title, rows and missing.
	 * @param int      $product_type_id Product type term ID.
	 */
	$filtered = apply_filters( 'mbc_product_table_row_class', $classes, $item, $product_type_id );

	if ( ! is_array( $filtered ) ) {
		$filtered = $classes;
	}

	$names = array();
	foreach ( $filtered as $name ) {
		$name = is_scalar( $name ) ? sanitize_html_class( (string) $name ) : '';
		if ( '' !== $name ) {
			$names[ $name ] = true;
		}
	}

	return implode( ' ', array_keys( $names ) );
}

/**
 * Get the class for a value or button cell.
 *
 * @param array $column Column.
 * @return string Class names.
 */
function mbc_product_table_cell_class( $column ) {
	return 'mbc-pt__cell mbc-pt__cell--' . $column['format'];
}

/**
 * Output a column label with its footnote marker.
 *
 * Marker and text: the marker links to the footnote. Marker only: plain
 * marker. Text only: nothing.
 *
 * @param array $column    Column.
 * @param array $footnotes Footnotes keyed by attribute ID.
 */
function mbc_product_table_label( $column, $footnotes ) {
	echo esc_html( $column['label'] );

	if ( isset( $footnotes[ $column['id'] ] ) ) {
		printf(
			'<sup class="mbc-pt__fn-ref"><a href="#%1$s"><span class="mbc-pt__sr-only"> %2$s </span>%3$s</a></sup>',
			esc_attr( $footnotes[ $column['id'] ]['id'] ),
			esc_html__( 'Footnote', 'mbc-rate-management' ),
			esc_html( $column['footnote_marker'] )
		);
	} elseif ( '' !== $column['footnote_marker'] ) {
		echo '<sup class="mbc-pt__fn-ref">' . esc_html( $column['footnote_marker'] ) . '</sup>';
	}
}

/**
 * Output the visually hidden "opens in a new tab" note.
 */
function mbc_product_table_new_tab_note() {
	echo '<span class="mbc-pt__sr-only"> ' . esc_html__( '(opens in a new tab)', 'mbc-rate-management' ) . '</span>';
}

/**
 * Output link attributes for a link that may open in a new tab.
 *
 * @param array  $link       Link from mbc_product_table_link().
 * @param string $aria_label Accessible name, before the new tab note.
 */
function mbc_product_table_link_attributes( $link, $aria_label ) {
	if ( $link['new_window'] ) {
		/* translators: %s: link name. */
		$aria_label = sprintf( __( '%s (opens in a new tab)', 'mbc-rate-management' ), $aria_label );
	}

	printf( 'href="%s" aria-label="%s"', esc_url( $link['url'] ), esc_attr( $aria_label ) );

	if ( $link['new_window'] ) {
		echo ' target="_blank" rel="noopener"';
	}
}

/**
 * Output the product name: a link in Minimal, plain text otherwise.
 *
 * @param array $item    Item from mbc_product_table_items().
 * @param array $context Render context.
 */
function mbc_product_table_name( $item, $context ) {
	$link = $context['link_column'] ? mbc_product_table_link( $item, $context['link_column'] ) : null;

	if ( $link ) {
		echo '<a class="mbc-pt__name-link" ';
		/* translators: 1: button text, 2: product name. */
		mbc_product_table_link_attributes( $link, sprintf( __( '%1$s for the %2$s', 'mbc-rate-management' ), $link['text'], mbc_product_title_text( $item['title'] ) ) );
		echo '>' . mbc_product_title_html( $item['title'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by esc_html() in mbc_product_title_html().
		echo '<svg class="mbc-pt__chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M9 6l6 6-6 6"/></svg>';
		if ( $link['new_window'] ) {
			mbc_product_table_new_tab_note();
		}
		echo '</a>';
	} else {
		echo '<span class="mbc-pt__name">' . mbc_product_title_html( $item['title'] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by esc_html() in mbc_product_title_html().
	}

	if ( $item['missing'] ) {
		echo '<span class="mbc-pt__editor-note">' . esc_html(
			sprintf(
				/* translators: %s: comma-separated column names. */
				__( 'Hidden on site: missing %s', 'mbc-rate-management' ),
				implode( ', ', $item['missing'] )
			)
		) . '</span>';
	}
}

/**
 * Get a column's values for each tier, or a single value if they match.
 *
 * @param array $item   Item from mbc_product_table_items().
 * @param array $column Value column.
 * @return string[] Values, one per tier (or just one).
 */
function mbc_product_table_tier_values( $item, $column ) {
	$values = array();
	foreach ( $item['rows'] as $row ) {
		$values[] = mbc_product_table_text( $row, $column['id'] );
	}

	// The same value for every tier (e.g. minimum to open) shows once. A value
	// in only some tiers stays per tier so it isn't read as applying to all.
	if ( 1 === count( array_unique( $values ) ) ) {
		return array( $values[0] );
	}

	return $values;
}

/**
 * Output a value cell's contents, stacking balance tiers.
 *
 * @param array $item   Item from mbc_product_table_items().
 * @param array $column Value column.
 */
function mbc_product_table_values( $item, $column ) {
	$values = mbc_product_table_tier_values( $item, $column );

	if ( 1 === count( $values ) ) {
		echo esc_html( $values[0] );
		return;
	}

	foreach ( $values as $value ) {
		echo '<span class="mbc-pt__tier">' . ( '' !== $value ? esc_html( $value ) : '&nbsp;' ) . '</span>';
	}
}

/**
 * Output a button cell's contents.
 *
 * @param array  $item   Item from mbc_product_table_items().
 * @param array  $column Button column.
 * @param string $class  Extra class.
 */
function mbc_product_table_button( $item, $column, $class = '' ) {
	$link = mbc_product_table_link( $item, $column );
	if ( ! $link ) {
		return;
	}

	echo '<a class="mbc-pt__button wp-element-button' . ( $class ? ' ' . esc_attr( $class ) : '' ) . '" ';
	/* translators: 1: button text, 2: product name. */
	mbc_product_table_link_attributes( $link, sprintf( __( '%1$s for the %2$s', 'mbc-rate-management' ), $link['text'], mbc_product_title_text( $item['title'] ) ) );
	echo '>' . esc_html( $link['text'] );
	if ( $link['new_window'] ) {
		mbc_product_table_new_tab_note();
	}
	echo '</a>';
}

/**
 * Output one product as a phone card.
 *
 * Shows only columns marked to show on phones. Tiered products list each
 * tier.
 *
 * @param array $item    Item from mbc_product_table_items().
 * @param array $context Render context.
 */
function mbc_product_table_card( $item, $context ) {
	$columns = array_values(
		array_filter(
			$context['columns'],
			function ( $column ) {
				return $column['phone'];
			}
		)
	);

	$values       = array();
	$buttons      = array();
	$is_tiered    = count( $item['rows'] ) > 1;
	$card_classes = mbc_product_table_row_class( $item, $context['type_id'], $item['missing'] ? array( 'mbc-pt__card', 'mbc-pt__hidden-row' ) : array( 'mbc-pt__card' ) );

	foreach ( $columns as $column ) {
		if ( 'button' === $column['data_type'] ) {
			$buttons[] = $column;
		} else {
			$values[] = $column;
		}
	}
	?>
	<li class="<?php echo esc_attr( $card_classes ); ?>">
		<<?php echo esc_attr( $context['heading'] ); ?> class="mbc-pt__card-title"><?php mbc_product_table_name( $item, $context ); ?></<?php echo esc_attr( $context['heading'] ); ?>>

		<?php if ( $is_tiered ) : ?>
			<ol class="mbc-pt__card-tiers">
				<?php foreach ( $item['rows'] as $row ) : ?>
					<li>
						<?php mbc_product_table_card_values( array( 'rows' => array( $row ) ) + $item, $values, $context ); ?>
					</li>
				<?php endforeach; ?>
			</ol>
		<?php elseif ( $values ) : ?>
			<?php mbc_product_table_card_values( $item, $values, $context ); ?>
		<?php endif; ?>

		<?php foreach ( $buttons as $column ) : ?>
			<?php mbc_product_table_button( $item, $column, 'mbc-pt__card-button' ); ?>
		<?php endforeach; ?>
	</li>
	<?php
}

/**
 * Output a card's label/value list for one row.
 *
 * @param array   $item    Item with a single row.
 * @param array[] $columns Value columns.
 * @param array   $context Render context.
 */
function mbc_product_table_card_values( $item, $columns, $context ) {
	echo '<dl class="mbc-pt__card-values">';
	foreach ( $columns as $column ) {
		$value = mbc_product_table_text( $item['rows'][0], $column['id'] );
		if ( '' === $value ) {
			continue;
		}

		echo '<div><dt>';
		mbc_product_table_label( $column, $context['footnotes'] );
		echo '</dt><dd>' . esc_html( $value ) . '</dd></div>';
	}
	echo '</dl>';
}
