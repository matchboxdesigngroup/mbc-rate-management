<?php
/**
 * Product Tables Block Render Callback.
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
	$product_type_id = isset( $attributes['productType'] ) ? $attributes['productType'] : '';

	if ( empty( $product_type_id ) ) {
		return '<p>' . esc_html__( 'Please select a product type in the block settings.', 'mbc-product-table' ) . '</p>';
	}

	// Get the product type term.
	$product_type = get_term( $product_type_id, 'product-type' );
	if ( ! $product_type || is_wp_error( $product_type ) ) {
		return '<p>' . esc_html__( 'Invalid product type selected.', 'mbc-product-table' ) . '</p>';
	}

	// Query products of this type.
	$args     = array(
		'post_type'      => 'product',
		'posts_per_page' => -1,
		'tax_query'      => array(
			array(
				'taxonomy' => 'product-type',
				'field'    => 'term_id',
				'terms'    => $product_type_id,
			),
		),
	);
	$products = get_posts( $args );

	// Sort products by numeric values in title.
	usort(
		$products,
		function ( $a, $b ) {
			// Extract numbers from titles.
			preg_match( '/\d+/', $a->post_title, $matches_a );
			preg_match( '/\d+/', $b->post_title, $matches_b );

			$a_num = isset( $matches_a[0] ) ? intval( $matches_a[0] ) : 0;
			$b_num = isset( $matches_b[0] ) ? intval( $matches_b[0] ) : 0;

			return $a_num - $b_num;
		}
	);

	if ( empty( $products ) ) {
		return '<p>' . esc_html__( 'No products found for this type.', 'mbc-product-table' ) . '</p>';
	}

	// Collect all unique attribute IDs from all products.
	$all_attribute_ids = array();
	$product_data_map  = array();

	foreach ( $products as $product ) {
		$product_data = get_post_meta( $product->ID, 'product_attributes_data', true );
		$rows         = isset( $product_data['rows'] ) ? $product_data['rows'] : array();

		// Store product data for later use.
		$product_data_map[ $product->ID ] = $rows;

		// Collect all attribute IDs from all rows.
		foreach ( $rows as $row_data ) {
			if ( is_array( $row_data ) ) {
				foreach ( array_keys( $row_data ) as $attr_id ) {
					if ( ! in_array( $attr_id, $all_attribute_ids ) ) {
						$all_attribute_ids[] = $attr_id;
					}
				}
			}
		}
	}

	// Get attribute details for all found attributes.
	$attribute_details = array();
	foreach ( $all_attribute_ids as $attr_id ) {
		$attr_post = get_post( $attr_id );
		if ( $attr_post ) {
			$attribute_details[ $attr_id ] = array(
				'title'            => $attr_post->post_title,
				'data_type'        => get_field( 'data_type', $attr_id ),
				'footnote_markers' => get_field( 'footnote_markers', $attr_id ),
			);
		}
	}

	// Order columns as chosen on the product type; any others follow alphabetically.
	$type_attributes = get_field( 'choose_attributes', 'product-type_' . $product_type_id );
	$type_order      = array();
	foreach ( (array) $type_attributes as $type_attr ) {
		$type_attr_id = is_object( $type_attr ) ? $type_attr->ID : intval( $type_attr );
		if ( $type_attr_id ) {
			$type_order[] = $type_attr_id;
		}
	}
	$type_order = array_flip( $type_order );

	uksort(
		$attribute_details,
		function ( $a, $b ) use ( $attribute_details, $type_order ) {
			$a_pos = isset( $type_order[ $a ] ) ? $type_order[ $a ] : PHP_INT_MAX;
			$b_pos = isset( $type_order[ $b ] ) ? $type_order[ $b ] : PHP_INT_MAX;

			if ( $a_pos !== $b_pos ) {
				return $a_pos < $b_pos ? -1 : 1;
			}

			return strcmp( $attribute_details[ $a ]['title'], $attribute_details[ $b ]['title'] );
		}
	);

	ob_start();
	?>
	<div <?php echo wp_kses_data( get_block_wrapper_attributes( array( 'class' => 'product-table-wrapper has-table-layout-' . ( isset( $attributes['tableLayout'] ) ? $attributes['tableLayout'] : '1' ) ) ) ); ?>>
	<table class="product-table">
		<thead>
		<tr class="table-row-labels">
			<th><?php echo esc_html( isset( $attributes['titleColumnLabel'] ) && ! empty( $attributes['titleColumnLabel'] ) ? $attributes['titleColumnLabel'] : __( 'Term', 'mbc-product-table' ) ); ?></th>
			<?php
			foreach ( $attribute_details as $attr_id => $attr_detail ) :
				if ( 'button' === $attr_detail['data_type'] ) :
					?>
					<th></th>
				<?php else : ?>
					<th><?php echo esc_html( $attr_detail['title'] ) . ( wp_kses_post( $attr_detail['footnote_markers'] ? '<sup>' . $attr_detail['footnote_markers'] . '</sup>' : '' ) ); ?></th>
				<?php endif; ?>
			<?php endforeach; ?>
		</tr>
		</thead>
		<tbody>
		<?php
		foreach ( $products as $product ) :
			$rows = isset( $product_data_map[ $product->ID ] ) ? $product_data_map[ $product->ID ] : array();
			$row_count = count( $rows );

			// If no rows, create a single empty row.
			if ( 0 === $row_count ) {
				?>
				<tr>
					<td><?php echo esc_html( $product->post_title ); ?></td>
					<?php foreach ( $attribute_details as $attr_id => $attr_detail ) : ?>
						<td></td>
					<?php endforeach; ?>
				</tr>
				<?php
				continue;
			}

			// Loop through each row.
			foreach ( $rows as $row_index => $row_data ) :
				?>
				<tr>
					<?php if ( 0 === $row_index ) : ?>
						<td rowspan="<?php echo esc_attr( $row_count ); ?>" class="product-table-title-cell<?php echo $row_count > 1 ? ' has-multiple-rows' : ''; ?>">
							<?php
							if ( isset( $attributes['tableLayout'] ) && '2' === $attributes['tableLayout'] ) {
								// Find first button attribute.
								$first_button_attr = null;
								foreach ( $attribute_details as $attr_id => $attr_detail ) {
									if ( 'button' === $attr_detail['data_type'] ) {
										$first_button_attr = $attr_id;
										break;
									}
								}

								// If we found a button attribute and have row data.
								if ( $first_button_attr && isset( $row_data[ $first_button_attr ] ) ) {
									$button_data = $row_data[ $first_button_attr ];
									if ( is_array( $button_data ) && ! empty( $button_data['url'] ) ) {
										?>
										<div class="wp-block-button is-style-btn-tertiary">
											<a href="<?php echo esc_url( $button_data['url'] ); ?>" <?php echo ! empty( $button_data['newWindow'] ) ? 'target="_blank"' : ''; ?> class="product-table-title-link wp-element-button has-mbc-red-color">
												<?php echo esc_html( $product->post_title ); ?>
											</a>
										</div>
										<?php
									} else {
										echo esc_html( $product->post_title );
									}
								} else {
									echo esc_html( $product->post_title );
								}
							} else {
								echo esc_html( $product->post_title );
							}
							?>
						</td>
					<?php endif; ?>
					<?php
					foreach ( $attribute_details as $attr_id => $attr_detail ) :
						$cell_value = isset( $row_data[ $attr_id ] ) ? $row_data[ $attr_id ] : '';
						?>

						<td>
						<?php
						if ( 'button' === $attr_detail['data_type'] && is_array( $cell_value ) ) :
							$btn_text   = isset( $cell_value['text'] ) ? $cell_value['text'] : '';
							$btn_url    = isset( $cell_value['url'] ) ? $cell_value['url'] : '#';
							$new_window = ! empty( $cell_value['newWindow'] );
							?>
							<a href="<?php echo esc_url( $btn_url ); ?>" <?php echo $new_window ? 'target="_blank"' : ''; ?> class="product-table-button wp-element-button btn-primary">
							<?php echo esc_html( $btn_text ); ?>
							</a>
						<?php else : ?>
							<?php echo esc_html( $cell_value ); ?>
						<?php endif; ?>
						</td>
					<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
		<?php endforeach; ?>
		</tbody>
	</table>
	</div>
	<?php
	return ob_get_clean();
}
