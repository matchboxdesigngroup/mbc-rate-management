<?php
/**
 * Product Card Block Render Callback.
 *
 * Shows one product: its type's visible columns in order as a definition
 * list, the type's buttons, and the footnotes for the columns shown.
 *
 * Uses the data helpers from the Product Table render callback, so the two
 * blocks agree on columns, links and which products are complete.
 *
 * @package MBC_Rate_Management
 * @category Blocks
 * @author Matchbox Design Group
 * @license GPL-2.0-or-later https://www.gnu.org/licenses/gpl-2.0.html
 */

/**
 * Render callback for the Product Card block.
 *
 * @param array $attributes Block attributes.
 * @return string Rendered HTML.
 */
function mbc_render_product_card_block( $attributes ) {
	$is_preview = mbc_product_table_is_editor_preview();
	$product_id = isset( $attributes['productId'] ) ? absint( $attributes['productId'] ) : 0;

	if ( ! $product_id ) {
		return mbc_product_card_notice( __( 'Choose a product in the block settings.', 'mbc-rate-management' ), $is_preview );
	}

	$product = get_post( $product_id );
	if ( ! $product || 'product' !== $product->post_type ) {
		return mbc_product_card_notice( __( 'The selected product no longer exists.', 'mbc-rate-management' ), $is_preview );
	}

	$types = get_the_terms( $product, 'product-type' );
	if ( ! $types || is_wp_error( $types ) ) {
		return mbc_product_card_notice( __( 'This product has no product type, so there are no columns to show.', 'mbc-rate-management' ), $is_preview );
	}
	$product_type_id = $types[0]->term_id;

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
		return mbc_product_card_notice( __( "This product's type has no visible columns.", 'mbc-rate-management' ), $is_preview );
	}

	// Same rule as the Product Table: hidden on the site when unpublished or
	// missing a value in its first row. The editor shows it, flagged.
	$rows   = mbc_get_product_rows( $product_id );
	$hidden = mbc_get_missing_columns( $rows, $product_type_id );
	$notes  = array();
	if ( $hidden ) {
		/* translators: %s: comma-separated column names. */
		$notes[] = sprintf( __( 'Hidden on site: missing %s', 'mbc-rate-management' ), implode( ', ', $hidden ) );
	}
	if ( 'publish' !== $product->post_status ) {
		$hidden  = true;
		$notes[] = __( 'Hidden on site: the product is not published', 'mbc-rate-management' );
	}
	if ( $hidden && ! $is_preview ) {
		return '';
	}

	$item = array(
		'id'      => $product_id,
		'title'   => get_the_title( $product ),
		'rows'    => $rows ? $rows : array( array() ),
		'missing' => $hidden,
	);

	$uid = wp_unique_id( 'mbc-product-card-' );

	// Footnotes: only value columns with both a marker and text, and a value
	// in at least one tier (empty values aren't shown), get a list entry.
	$footnotes = array();
	foreach ( $value_columns as $column ) {
		$has_value = '' !== implode( '', mbc_product_table_tier_values( $item, $column ) );
		if ( $has_value && '' !== $column['footnote_marker'] && '' !== $column['footnote_text'] ) {
			$footnotes[ $column['id'] ] = array(
				'id'     => $uid . '-fn-' . $column['id'],
				'marker' => $column['footnote_marker'],
				'text'   => $column['footnote_text'],
			);
		}
	}

	// Values that are the same in every tier show once; the rest show per tier.
	$shared_columns = array();
	$tier_columns   = array();
	foreach ( $value_columns as $column ) {
		if ( 1 === count( mbc_product_table_tier_values( $item, $column ) ) ) {
			$shared_columns[] = $column;
		} else {
			$tier_columns[] = $column;
		}
	}

	$style   = isset( $attributes['cardStyle'] ) && 'minimal' === $attributes['cardStyle'] ? 'minimal' : 'standard';
	$classes = 'mbc-pc mbc-pc--' . $style . ( $hidden ? ' mbc-pc--hidden' : '' );
	$wrapper = array( 'class' => $classes );
	if ( ! empty( $attributes['anchor'] ) ) {
		$wrapper['id'] = $attributes['anchor'];
	}
	$wrapper_attributes = get_block_wrapper_attributes( $wrapper );

	$show_title = ! isset( $attributes['showTitle'] ) || false !== $attributes['showTitle'];
	$heading    = 'h' . mbc_product_card_heading_level( $attributes );

	ob_start();
	?>
	<div <?php echo $wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
		<?php if ( $show_title ) : ?>
			<<?php echo esc_attr( $heading ); ?> class="mbc-pc__title"><?php echo mbc_product_title_html( $item['title'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in mbc_product_title_html(). ?></<?php echo esc_attr( $heading ); ?>>
		<?php endif; ?>

		<?php foreach ( $notes as $note ) : ?>
			<p class="mbc-pc__editor-note"><?php echo esc_html( $note ); ?></p>
		<?php endforeach; ?>

		<?php if ( $shared_columns ) : ?>
			<?php mbc_product_card_values( $item['rows'][0], $shared_columns, $footnotes ); ?>
		<?php endif; ?>

		<?php if ( $tier_columns ) : ?>
			<ol class="mbc-pc__tiers" aria-label="<?php esc_attr_e( 'Balance tiers', 'mbc-rate-management' ); ?>">
				<?php foreach ( $item['rows'] as $row ) : ?>
					<li><?php mbc_product_card_values( $row, $tier_columns, $footnotes ); ?></li>
				<?php endforeach; ?>
			</ol>
		<?php endif; ?>

		<?php
		$links = array();
		foreach ( $button_columns as $column ) {
			$link = mbc_product_table_link( $item, $column );
			if ( $link ) {
				$links[] = $link;
			}
		}
		?>
		<?php if ( $links ) : ?>
			<div class="mbc-pc__actions">
				<?php foreach ( $links as $link ) : ?>
					<?php mbc_product_card_button( $link, $item, $style ); ?>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<?php if ( $footnotes ) : ?>
			<ul class="mbc-pc__footnotes" role="list">
				<?php foreach ( $footnotes as $footnote ) : ?>
					<li id="<?php echo esc_attr( $footnote['id'] ); ?>" tabindex="-1">
						<span class="mbc-pc__footnote-marker"><?php echo esc_html( $footnote['marker'] ); ?></span>
						<span class="mbc-pc__footnote-text"><?php echo mbc_footnote_html( $footnote['text'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by wp_kses() in mbc_footnote_html(). ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Render a notice. Visitors see nothing; editors see the message.
 *
 * @param string $message    Message.
 * @param bool   $is_preview Whether this is the editor preview.
 * @return string HTML.
 */
function mbc_product_card_notice( $message, $is_preview ) {
	if ( ! $is_preview ) {
		return '';
	}

	return '<div ' . get_block_wrapper_attributes( array( 'class' => 'mbc-pc mbc-pc--notice' ) ) . '><p class="mbc-pc__notice">' . esc_html( $message ) . '</p></div>';
}

/**
 * Get the heading level for the product name.
 *
 * @param array $attributes Block attributes.
 * @return int Level from 2 to 6, 3 by default.
 */
function mbc_product_card_heading_level( $attributes ) {
	$level = isset( $attributes['headingLevel'] ) ? absint( $attributes['headingLevel'] ) : 3;

	return $level >= 2 && $level <= 6 ? $level : 3;
}

/**
 * Output a label/value list for one row.
 *
 * Empty values are left out.
 *
 * @param array   $row       Row values keyed by attribute ID.
 * @param array[] $columns   Value columns.
 * @param array   $footnotes Footnotes keyed by attribute ID.
 */
function mbc_product_card_values( $row, $columns, $footnotes ) {
	$entries = array();
	foreach ( $columns as $column ) {
		$value = mbc_product_table_text( $row, $column['id'] );
		if ( '' !== $value ) {
			$entries[] = array( $column, $value );
		}
	}

	if ( ! $entries ) {
		return;
	}

	echo '<dl class="mbc-pc__values">';
	foreach ( $entries as $entry ) {
		list( $column, $value ) = $entry;
		echo '<div class="mbc-pc__value mbc-pc__value--' . esc_attr( $column['format'] ) . '"><dt>';
		mbc_product_card_label( $column, $footnotes );
		echo '</dt><dd>' . esc_html( $value ) . '</dd></div>';
	}
	echo '</dl>';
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
function mbc_product_card_label( $column, $footnotes ) {
	echo esc_html( $column['label'] );

	if ( isset( $footnotes[ $column['id'] ] ) ) {
		printf(
			'<sup class="mbc-pc__fn-ref"><a href="#%1$s"><span class="mbc-pc__sr-only"> %2$s </span>%3$s</a></sup>',
			esc_attr( $footnotes[ $column['id'] ]['id'] ),
			esc_html__( 'Footnote', 'mbc-rate-management' ),
			esc_html( $column['footnote_marker'] )
		);
	} elseif ( '' !== $column['footnote_marker'] ) {
		echo '<sup class="mbc-pc__fn-ref">' . esc_html( $column['footnote_marker'] ) . '</sup>';
	}
}

/**
 * Output a button link.
 *
 * The accessible name is "{button text} for the {product}" (for example
 * "Apply for the Premier Savings"), so it starts with the visible text.
 *
 * @param array  $link  Link from mbc_product_table_link().
 * @param array  $item  Product item.
 * @param string $style 'standard' or 'minimal'.
 */
function mbc_product_card_button( $link, $item, $style ) {
	echo '<a class="mbc-pc__button' . ( 'standard' === $style ? ' wp-element-button' : '' ) . '" ';
	/* translators: 1: button text, 2: product name. */
	mbc_product_table_link_attributes( $link, sprintf( __( '%1$s for the %2$s', 'mbc-rate-management' ), $link['text'], mbc_product_title_text( $item['title'] ) ) );
	echo '>' . esc_html( $link['text'] );
	if ( 'minimal' === $style ) {
		echo '<svg class="mbc-pc__chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M9 6l6 6-6 6"/></svg>';
	}
	if ( $link['new_window'] ) {
		echo '<span class="mbc-pc__sr-only"> ' . esc_html__( '(opens in a new tab)', 'mbc-rate-management' ) . '</span>';
	}
	echo '</a>';
}
