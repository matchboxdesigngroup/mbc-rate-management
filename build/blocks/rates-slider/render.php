<?php
/**
 * Rates Slider Block.
 *
 * @package mbc-product-table
 */

/**
 * Render the rates slider block.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function mbc_render_rates_slider_block( $attributes ) {

	// Get selected terms from block attributes.
	$selected_items = $attributes['selectedItems'] ?? array();

	if ( empty( $selected_items ) ) {
		return '';
	}

	// First, get the post IDs for the selected titles.
	$title_query = new WP_Query(
		array(
			'post_type'      => 'product',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'post_title__in' => $selected_items,
		)
	);

	$post_ids = $title_query->posts;

	if ( empty( $post_ids ) ) {
		return '';
	}

	// Query products with matching terms.
	$args = array(
		'post_type'      => 'product',
		'posts_per_page' => -1,
		'post__in'       => $post_ids,
		'tax_query'      => array(
			array(
				'taxonomy' => 'product-type',
				'field'    => 'slug',
				'terms'    => 'personal-cds',
			),
		),
	);

	$query  = new WP_Query( $args );
	$output = '';

	if ( ! function_exists( 'lookup_attribute_title' ) ) {
		function lookup_attribute_title( $id ) {
			$post = get_post( intval( $id ) );
			if ( $post && ! is_wp_error( $post ) && 'product-attribute' === $post->post_type ) {
				return $post->post_title;
			}
			return null;
		}
	}

	if ( $query->have_posts() ) :
		$output .= '<div class="swiper rates-slider">';
		$output .= '<div class="swiper-wrapper">';

		while ( $query->have_posts() ) :
			$query->the_post();
			$product = get_post();

			$attributes_data = get_post_meta( $product->ID, 'product_attributes_data', true );

			if ( ! empty( $attributes_data['rows'] ) && is_array( $attributes_data['rows'] ) ) {
				foreach ( $attributes_data['rows'] as $row_index => $row ) {
					$new_row = array();
					foreach ( $row as $id => $value ) {
						$title = lookup_attribute_title( $id );

						$new_row[ $title ] = $value;
					}
					$attributes_data['rows'][ $row_index ] = $new_row;
				}
			}

			$mapped = $attributes_data;
			foreach ( $mapped['rows'] as $row ) {
				var_dump( $row );
				// e.g. process each attribute:
				foreach ( $row as $title => $value ) {
					// if ( 'APY' === $title ) {
					// echo 'test';
					// }

				}
			}

			$footnote_markers = '';

			if ( ! empty( $attributes_data['rows'][0] ) ) {
				$apy = isset( $attributes_data['rows'][0]['APY'] ) ? $attributes_data['rows'][0]['APY'] : '';

				// Get the APY attribute post to access its ACF fields.
				$apy_attribute = get_post( 5239 );

				if ( $apy_attribute ) {
					$footnote_markers = get_field( 'footnote_markers', $apy_attribute->ID );
				}
			}

			$footnote_markers_html = $footnote_markers ? ' <sup>' . esc_html( $footnote_markers ) . '</sup>' : '';

			$output .= '<div class="swiper-slide">';
			$output .= '<div class="account-name">' . esc_html( get_the_title() ) . '</div>';
			$output .= $apy ? '<div class="account-apy">' . esc_html( $apy ) . ' <span>APY' . wp_kses_post( $footnote_markers_html ) . '</span></div>' : '';
			$output .= '<div class="account_footnote"><sup>*</sup> Take advantage of our current rates while they last</div>';
			$output .= '</div>'; // Close swiper-slide.
		endwhile;

		wp_reset_postdata();

		// Link to personal cd rates page with anchor to rates table.
		$output .= '<a href="' . esc_url( site_url( '/personal-banking/personal-cds#personal-cd-rates' ) ) . '" class="kindling-block-link"></a>';
		$output .= '</div>'; // Close swiper-wrapper.
		$output .= '<div class="swiper-pagination"></div>';
		$output .= '</div>'; // Close swiper rates-slider.
	else :
		error_log( 'No posts found matching query' );
	endif;

	return $output;
}
