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
	// Debug output.
	error_log( 'Rates Slider Render Callback Called' );
	error_log( 'Attributes: ' . print_r( $attributes, true ) );

	// Get selected terms from block attributes.
	$selected_items = $attributes['selectedItems'] ?? array();

	if ( empty( $selected_items ) ) {
		error_log( 'No selected items found' );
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
		error_log( 'No posts found with matching titles' );
		return '';
	}

	// Query products with personal-cds taxonomy and matching terms.
	$args = array(
		'post_type'      => 'product',
		'posts_per_page' => -1,
		'post__in'       => $post_ids,
		'tax_query'      => array(
			array(
				'taxonomy' => 'product_type',
				'field'    => 'name',
				'terms'    => 'personal-cds',
			),
		),
	);

	error_log( 'WP_Query args: ' . print_r( $args, true ) );

	$query  = new WP_Query( $args );
	$output = '';

	if ( $query->have_posts() ) :
		error_log( 'Found ' . $query->post_count . ' posts' );
		$output .= '<div class="swiper rates-slider">';
		$output .= '<div class="swiper-wrapper">';

		while ( $query->have_posts() ) :
			$query->the_post();
			$product = get_post();

			// Get APY from product attribute.
			$apy      = get_post_meta( $product->ID, 'apy', true );
			$footnote = ''; // Add footnote handling if needed.

			// Add asterisk to APY if there is a footnote.
			$apy_has_footnote = $footnote ? ' <sup>*</sup>' : '';

			$output .= '<div class="swiper-slide">';
			$output .= '<div class="account-name">' . esc_html( get_the_title() ) . '</div>';
			$output .= $apy ? '<div class="account-apy">' . esc_html( $apy ) . ' <span>APY' . wp_kses_post( $apy_has_footnote ) . '</span></div>' : '';
			$output .= $footnote ? '<div class="account_footnote"><sup>*</sup> ' . esc_html( $footnote ) . '</div>' : '';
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
