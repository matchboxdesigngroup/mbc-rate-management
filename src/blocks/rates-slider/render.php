<?php
/**
 * Rates Slider Block Render Callback.
 *
 * Shows one slide per selected Personal CD with its APY. Products come from
 * mbc_product_table_items(), so the slider uses the Product Table's order and
 * leaves out the same incomplete products.
 *
 * @package MBC_Product_Table
 * @category Blocks
 * @author Matchbox Design Group
 * @license GPL-2.0-or-later https://www.gnu.org/licenses/gpl-2.0.html
 */

/**
 * Slug of the product type the slider draws from.
 */
const MBC_RATES_SLIDER_TYPE = 'personal-cds';

/**
 * Render callback for the Rates Slider block.
 *
 * @param array $attributes Block attributes.
 * @return string Rendered HTML.
 */
function mbc_render_rates_slider_block( $attributes ) {
	$is_preview   = mbc_product_table_is_editor_preview();
	$product_type = get_term_by( 'slug', MBC_RATES_SLIDER_TYPE, 'product-type' );

	if ( ! $product_type ) {
		return mbc_product_table_notice( __( 'The Personal CDs product type is missing.', 'mbc-rate-management' ), $is_preview );
	}

	$rate_column = mbc_rates_slider_rate_column( $product_type->term_id );
	if ( ! $rate_column ) {
		return mbc_product_table_notice( __( 'Personal CDs has no visible APY column.', 'mbc-rate-management' ), $is_preview );
	}

	$product_ids = mbc_rates_slider_product_ids( $attributes, $product_type->term_id );
	if ( ! $product_ids ) {
		return mbc_product_table_notice( __( 'Select CDs in the block settings.', 'mbc-rate-management' ), $is_preview );
	}

	$items = array();
	foreach ( mbc_product_table_items( $product_type->term_id, $is_preview ) as $item ) {
		if ( in_array( $item['id'], $product_ids, true ) ) {
			$items[] = $item;
		}
	}

	if ( ! $items ) {
		return mbc_product_table_notice( __( 'None of the selected CDs are shown on the site.', 'mbc-rate-management' ), $is_preview );
	}

	// Same rule as the Product Table: footnote text needs a marker to show.
	$marker   = $rate_column['footnote_marker'];
	$footnote = '' !== $marker ? $rate_column['footnote_text'] : '';
	$note     = isset( $attributes['note'] ) ? trim( (string) $attributes['note'] ) : '';

	$wrapper = array( 'class' => 'swiper rates-slider' );
	if ( ! empty( $attributes['anchor'] ) ) {
		$wrapper['id'] = $attributes['anchor'];
	}
	$wrapper_attributes = get_block_wrapper_attributes( $wrapper );

	ob_start();
	?>
	<div <?php echo $wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
		<div class="swiper-wrapper">
			<?php foreach ( $items as $item ) : ?>
				<?php $rate = mbc_product_table_text( $item['rows'][0], $rate_column['id'] ); ?>
				<div class="swiper-slide<?php echo $item['missing'] ? ' rates-slider__hidden' : ''; ?>">
					<div class="account-name"><?php echo esc_html( $item['title'] ); ?></div>
					<?php if ( '' !== $rate ) : ?>
						<div class="account-apy">
							<?php echo esc_html( $rate ); ?>
							<span><?php echo esc_html( $rate_column['label'] ); ?><?php echo '' !== $marker ? '<sup>' . esc_html( $marker ) . '</sup>' : ''; ?></span>
						</div>
					<?php endif; ?>
					<?php if ( $item['missing'] ) : ?>
						<div class="rates-slider__editor-note">
							<?php
							/* translators: %s: comma-separated column names. */
							echo esc_html( sprintf( __( 'Hidden on site: missing %s', 'mbc-rate-management' ), implode( ', ', $item['missing'] ) ) );
							?>
						</div>
					<?php endif; ?>
					<?php if ( '' !== $footnote ) : ?>
						<div class="account-footnote"><sup><?php echo esc_html( $marker ); ?></sup> <?php echo wp_kses( $footnote, mbc_footnote_allowed_html() ); ?></div>
					<?php endif; ?>
					<?php if ( '' !== $note ) : ?>
						<div class="account-footnote"><?php echo esc_html( $note ); ?></div>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
			<?php // Makes the slides a link to the Personal CDs rates table. Kept inside the wrapper so the pagination dots stay above it. ?>
			<a href="<?php echo esc_url( home_url( '/personal-banking/personal-cds/#personal-cd-rates' ) ); ?>" class="kindling-block-link"><span class="screen-reader-text"><?php esc_html_e( 'See all CD rates', 'mbc-rate-management' ); ?></span></a>
		</div>
		<div class="swiper-pagination"></div>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Get the column the slider shows as the rate.
 *
 * The visible column whose attribute is named APY, otherwise the type's first
 * visible percent column.
 *
 * @param int $product_type_id Product type term ID.
 * @return array|null Column from mbc_get_type_columns().
 */
function mbc_rates_slider_rate_column( $product_type_id ) {
	$fallback = null;
	foreach ( mbc_get_type_columns( $product_type_id ) as $column ) {
		if ( ! $column['visible'] ) {
			continue;
		}
		if ( 'APY' === $column['title'] ) {
			return $column;
		}
		if ( ! $fallback && 'percent' === $column['format'] ) {
			$fallback = $column;
		}
	}

	return $fallback;
}

/**
 * Get the selected product IDs.
 *
 * Blocks saved before CDs were stored by ID have `selectedItems` (titles)
 * instead. Those are matched to the type's products by title until the block
 * is next saved in the editor, which converts them.
 *
 * @param array $attributes      Block attributes.
 * @param int   $product_type_id Product type term ID.
 * @return int[] Product IDs.
 */
function mbc_rates_slider_product_ids( $attributes, $product_type_id ) {
	if ( ! empty( $attributes['products'] ) ) {
		return array_map( 'absint', (array) $attributes['products'] );
	}

	$titles = isset( $attributes['selectedItems'] ) ? array_map( 'strval', (array) $attributes['selectedItems'] ) : array();
	if ( ! $titles ) {
		return array();
	}

	$ids = array();
	foreach ( mbc_product_table_items( $product_type_id, true ) as $item ) {
		// Raw title, since the saved titles weren't texturized.
		if ( in_array( get_post_field( 'post_title', $item['id'] ), $titles, true ) ) {
			$ids[] = $item['id'];
		}
	}

	return $ids;
}
