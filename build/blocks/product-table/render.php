<?php
/**
 * Product Tables Block Render Callback.
 *
 * Renders a table for wide containers and a card list for narrow ones. A
 * container query in style.scss shows one and hides the other, so screen
 * readers only ever get one of them.
 *
 * @package MBC_Product_Table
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
		return mbc_product_table_notice( __( 'Please select a product type in the block settings.', 'mbc-product-table' ), $is_preview );
	}

	$product_type = get_term( $product_type_id, 'product-type' );
	if ( ! $product_type || is_wp_error( $product_type ) ) {
		return mbc_product_table_notice( __( 'Invalid product type selected.', 'mbc-product-table' ), $is_preview );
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
		return mbc_product_table_notice( __( 'This product type has no visible columns.', 'mbc-product-table' ), $is_preview );
	}

	// Standard puts buttons last. Minimal links the name with the first button instead.
	$columns     = $is_minimal ? $value_columns : array_merge( $value_columns, $button_columns );
	$link_column = $is_minimal && $button_columns ? $button_columns[0] : null;

	// The first percent column (usually APY) is the lead number.
	$lead_id = 0;
	foreach ( $value_columns as $column ) {
		if ( 'percent' === $column['format'] ) {
			$lead_id = $column['id'];
			break;
		}
	}

	$items = mbc_product_table_items( $product_type_id, $value_columns, $is_preview );

	if ( ! $items ) {
		return mbc_product_table_notice( __( 'No products found for this type.', 'mbc-product-table' ), $is_preview );
	}

	$uid = wp_unique_id( 'mbc-product-table-' );

	// Footnotes: only columns with both a marker and text get a list entry.
	$footnotes = array();
	foreach ( $columns as $column ) {
		if ( '' !== $column['footnote_marker'] && '' !== $column['footnote_text'] ) {
			$footnotes[ $column['id'] ] = array(
				'id'     => $uid . '-fn-' . $column['id'],
				'marker' => $column['footnote_marker'],
				'text'   => $column['footnote_text'],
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
		'is_minimal'  => $is_minimal,
		'lead_id'     => $lead_id,
		'link_column' => $link_column,
	);

	$wrapper = array( 'class' => 'mbc-pt mbc-pt--' . ( $is_minimal ? 'minimal' : 'standard' ) );
	if ( ! empty( $attributes['anchor'] ) ) {
		$wrapper['id'] = $attributes['anchor'];
	}
	$wrapper_attributes = get_block_wrapper_attributes( $wrapper );

	ob_start();
	?>
	<div <?php echo $wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
		<div class="mbc-pt__table-wrap">
			<table class="mbc-pt__table">
				<caption class="mbc-pt__sr-only">
					<?php
					/* translators: %s: product type name. */
					echo esc_html( sprintf( __( '%s rates', 'mbc-product-table' ), $product_type->name ) );
					?>
				</caption>
				<thead>
					<tr>
						<th scope="col" class="mbc-pt__col-name"><?php echo esc_html( $title_label ); ?></th>
						<?php foreach ( $columns as $column ) : ?>
							<?php if ( 'button' === $column['data_type'] ) : ?>
								<th scope="col" class="mbc-pt__col-action"><span class="mbc-pt__sr-only"><?php esc_html_e( 'Action', 'mbc-product-table' ); ?></span></th>
							<?php else : ?>
								<th scope="col" class="<?php echo esc_attr( mbc_product_table_cell_class( $column, $lead_id ) ); ?>"><?php mbc_product_table_label( $column, $footnotes ); ?></th>
							<?php endif; ?>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $items as $item ) : ?>
						<tr<?php echo $item['missing'] ? ' class="mbc-pt__hidden-row"' : ''; ?>>
							<th scope="row" class="mbc-pt__col-name">
								<?php mbc_product_table_name( $item, $context ); ?>
							</th>
							<?php foreach ( $columns as $column ) : ?>
								<td class="<?php echo esc_attr( mbc_product_table_cell_class( $column, $lead_id ) ); ?>">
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

		<ul class="mbc-pt__cards" role="list" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product type name. */ __( '%s rates', 'mbc-product-table' ), $product_type->name ) ); ?>">
			<?php foreach ( $items as $item ) : ?>
				<?php mbc_product_table_card( $item, $context ); ?>
			<?php endforeach; ?>
		</ul>

		<?php if ( $footnotes ) : ?>
			<ul class="mbc-pt__footnotes" role="list">
				<?php foreach ( $footnotes as $footnote ) : ?>
					<li id="<?php echo esc_attr( $footnote['id'] ); ?>" tabindex="-1">
						<span class="mbc-pt__footnote-marker"><?php echo esc_html( $footnote['marker'] ); ?></span>
						<span class="mbc-pt__footnote-text"><?php echo wp_kses( $footnote['text'], mbc_footnote_allowed_html() ); ?></span>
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
 * Get the products to show, sorted by the number in their title.
 *
 * Products missing a value in their first row are left out on the site. In
 * the editor preview they stay, flagged with what is missing.
 *
 * @param int     $product_type_id Product type term ID.
 * @param array[] $value_columns   Visible non-button columns.
 * @param bool    $is_preview      Whether this is the editor preview.
 * @return array[] Items with keys title, rows and missing (labels).
 */
function mbc_product_table_items( $product_type_id, $value_columns, $is_preview ) {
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

	// Sort products by numeric values in title.
	usort(
		$products,
		function ( $a, $b ) {
			preg_match( '/\d+/', $a->post_title, $matches_a );
			preg_match( '/\d+/', $b->post_title, $matches_b );

			$a_num = isset( $matches_a[0] ) ? intval( $matches_a[0] ) : 0;
			$b_num = isset( $matches_b[0] ) ? intval( $matches_b[0] ) : 0;

			return $a_num - $b_num;
		}
	);

	$items = array();
	foreach ( $products as $product ) {
		$data = get_post_meta( $product->ID, 'product_attributes_data', true );
		$rows = isset( $data['rows'] ) && is_array( $data['rows'] ) ? array_values( array_filter( $data['rows'], 'is_array' ) ) : array();

		$missing = array();
		foreach ( $value_columns as $column ) {
			if ( ! $rows || '' === mbc_product_table_text( $rows[0], $column['id'] ) ) {
				$missing[] = $column['label'];
			}
		}

		if ( $missing && ! $is_preview ) {
			continue;
		}

		$items[] = array(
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
		if ( is_array( $value ) && ! empty( $value['url'] ) ) {
			$text = isset( $value['text'] ) ? trim( (string) $value['text'] ) : '';

			return array(
				'url'        => $value['url'],
				'text'       => '' !== $text ? $text : $column['label'],
				'new_window' => ! empty( $value['newWindow'] ),
			);
		}
	}

	return null;
}

/**
 * Get the class for a value or button cell.
 *
 * @param array $column  Column.
 * @param int   $lead_id Lead column attribute ID.
 * @return string Class names.
 */
function mbc_product_table_cell_class( $column, $lead_id ) {
	$classes = array( 'mbc-pt__cell', 'mbc-pt__cell--' . $column['format'] );
	if ( $column['id'] === $lead_id ) {
		$classes[] = 'mbc-pt__cell--lead';
	}

	return implode( ' ', $classes );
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
			esc_html__( 'Footnote', 'mbc-product-table' ),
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
	echo '<span class="mbc-pt__sr-only"> ' . esc_html__( '(opens in a new tab)', 'mbc-product-table' ) . '</span>';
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
		$aria_label = sprintf( __( '%s (opens in a new tab)', 'mbc-product-table' ), $aria_label );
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
		/* translators: %s: product name. */
		mbc_product_table_link_attributes( $link, sprintf( __( 'Apply for the %s', 'mbc-product-table' ), $item['title'] ) );
		echo '>' . esc_html( $item['title'] );
		echo '<svg class="mbc-pt__chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M9 6l6 6-6 6"/></svg>';
		if ( $link['new_window'] ) {
			mbc_product_table_new_tab_note();
		}
		echo '</a>';
	} else {
		echo '<span class="mbc-pt__name">' . esc_html( $item['title'] ) . '</span>';
	}

	if ( count( $item['rows'] ) > 1 ) {
		echo '<span class="mbc-pt__name-note">' . esc_html__( 'Tiered by balance', 'mbc-product-table' ) . '</span>';
	}

	if ( $item['missing'] ) {
		echo '<span class="mbc-pt__editor-note">' . esc_html(
			sprintf(
				/* translators: %s: comma-separated column names. */
				__( 'Hidden on site: missing %s', 'mbc-product-table' ),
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

	// One value for every tier (e.g. minimum to open) shows once.
	$filled = array_unique( array_filter( $values, 'strlen' ) );
	if ( count( $filled ) <= 1 ) {
		return array( $filled ? reset( $filled ) : '' );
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
	mbc_product_table_link_attributes( $link, sprintf( __( '%1$s for the %2$s', 'mbc-product-table' ), $link['text'], $item['title'] ) );
	echo '>' . esc_html( $link['text'] );
	if ( $link['new_window'] ) {
		mbc_product_table_new_tab_note();
	}
	echo '</a>';
}

/**
 * Output one product as a phone card.
 *
 * Shows only columns marked to show on phones. Single-tier products lead
 * with the lead number; tiered products list each tier.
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

	$lead         = null;
	$values       = array();
	$buttons      = array();
	$is_tiered    = count( $item['rows'] ) > 1;
	$card_classes = 'mbc-pt__card' . ( $item['missing'] ? ' mbc-pt__hidden-row' : '' );

	foreach ( $columns as $column ) {
		if ( 'button' === $column['data_type'] ) {
			$buttons[] = $column;
		} elseif ( $column['id'] === $context['lead_id'] ) {
			$lead = $column;
		} else {
			$values[] = $column;
		}
	}

	// Tiered products show the lead number first in each tier instead of up top.
	if ( $is_tiered && $lead ) {
		array_unshift( $values, $lead );
		$lead = null;
	}
	?>
	<li class="<?php echo esc_attr( $card_classes ); ?>">
		<div class="mbc-pt__card-head">
			<h3 class="mbc-pt__card-title"><?php mbc_product_table_name( $item, $context ); ?></h3>
			<?php if ( $lead ) : ?>
				<p class="mbc-pt__card-lead">
					<span class="mbc-pt__card-lead-value"><?php echo esc_html( mbc_product_table_text( $item['rows'][0], $lead['id'] ) ); ?></span>
					<span class="mbc-pt__card-lead-label"><?php mbc_product_table_label( $lead, $context['footnotes'] ); ?></span>
				</p>
			<?php endif; ?>
		</div>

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

		$class = $column['id'] === $context['lead_id'] ? ' class="mbc-pt__card-value--lead"' : '';
		echo '<div' . $class . '><dt>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static string.
		mbc_product_table_label( $column, $context['footnotes'] );
		echo '</dt><dd>' . esc_html( $value ) . '</dd></div>';
	}
	echo '</dl>';
}
