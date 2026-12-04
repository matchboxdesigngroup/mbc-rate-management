<?php
/**
 * Product edit screen: boot data for the Rate details app and the
 * "Shown on" box.
 *
 * The meta boxes are registered in MBC_Product_Meta::add_meta_boxes(). The
 * product's fields are saved by MBC_Product_Meta::save_meta_box_data().
 *
 * @package MBC_Rate_Management
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Title WP's page attributes box "Template". It otherwise takes the post
 * type's "Product Attributes" label, the same name the rate fields used.
 *
 * @param object $labels Post type labels.
 * @return object Labels.
 */
function mbc_product_attributes_box_label( $labels ) {
	$labels->attributes = __( 'Template', 'mbc-rate-management' );

	return $labels;
}
add_filter( 'post_type_labels_product', 'mbc_product_attributes_box_label' );

/**
 * Tidy the Template list for products: leave out templates made for other
 * post types ("single-wpsl_stores") and give untitled ones a readable name.
 *
 * @param string[] $templates Template names keyed by slug or file.
 * @return string[] Templates.
 */
function mbc_product_templates( $templates ) {
	foreach ( $templates as $slug => $name ) {
		$base = preg_replace( '/\.php$/', '', basename( (string) $slug ) );
		if ( 0 === strpos( $base, 'single-' ) && 0 !== strpos( $base, 'single-product' ) ) {
			unset( $templates[ $slug ] );
			continue;
		}
		if ( $name === $slug || $name === $base ) {
			$templates[ $slug ] = ucwords( str_replace( array( '-', '_' ), ' ', $base ) );
		}
	}

	return $templates;
}
add_filter( 'theme_product_templates', 'mbc_product_templates' );

/**
 * Get a product type in the shape of the `wp/v2/product-type` REST response
 * (`id`, `name`, `mbc_table`), which the app loads when the type changes.
 *
 * @param int $term_id Product type term ID.
 * @return array|null Type, or null if it doesn't exist.
 */
function mbc_get_product_type_for_app( $term_id ) {
	$term = get_term( $term_id, 'product-type' );
	if ( ! $term || is_wp_error( $term ) ) {
		return null;
	}

	return array(
		'id'        => $term->term_id,
		'name'      => html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5 ),
		'mbc_table' => array(
			'title_label' => mbc_get_type_title_label( $term->term_id ),
			'columns'     => mbc_get_type_columns( $term->term_id ),
		),
	);
}

/**
 * Collect the product types of Product Table blocks, including nested ones.
 *
 * @param array[] $blocks Parsed blocks.
 * @return int[] Product type term IDs.
 */
function mbc_find_product_table_types( $blocks ) {
	$types = array();
	foreach ( $blocks as $block ) {
		if ( 'matchbox/product-table' === $block['blockName'] && ! empty( $block['attrs']['productType'] ) ) {
			$types[] = absint( $block['attrs']['productType'] );
		}
		if ( ! empty( $block['innerBlocks'] ) ) {
			$types = array_merge( $types, mbc_find_product_table_types( $block['innerBlocks'] ) );
		}
	}

	return $types;
}

/**
 * Get the published pages showing a Product Table block, by product type.
 *
 * @return array[] Lists of { title, url, edit_url }, keyed by term ID.
 */
function mbc_get_product_type_pages() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One search of post content, only on the product edit screen.
	$posts = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT ID, post_type, post_content FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_content LIKE %s ORDER BY post_title",
			'%' . $wpdb->esc_like( '<!-- wp:matchbox/product-table' ) . '%'
		)
	);

	$pages = array();
	foreach ( $posts as $post ) {
		if ( ! is_post_type_viewable( $post->post_type ) ) {
			continue;
		}

		foreach ( array_unique( mbc_find_product_table_types( parse_blocks( $post->post_content ) ) ) as $type_id ) {
			$pages[ $type_id ][] = array(
				'title'    => html_entity_decode( get_the_title( $post->ID ), ENT_QUOTES | ENT_HTML5 ),
				'url'      => get_permalink( $post->ID ),
				'edit_url' => current_user_can( 'edit_post', $post->ID ) ? get_edit_post_link( $post->ID, 'raw' ) : '',
			);
		}
	}

	return $pages;
}

/**
 * Get the boot data for the product edit app.
 *
 * @param WP_Post $post Product.
 * @return array Boot data.
 */
function mbc_get_product_edit_data( $post ) {
	$types   = get_the_terms( $post->ID, 'product-type' );
	$type_id = $types && ! is_wp_error( $types ) ? $types[0]->term_id : 0;
	$type    = $type_id ? mbc_get_product_type_for_app( $type_id ) : null;
	$rows    = mbc_get_product_rows( $post->ID );
	$email   = mbc_get_rate_email_status_for_client();

	return array(
		'postId'       => $post->ID,
		'typeId'       => $type_id,
		'types'        => $type ? array( $type_id => $type ) : (object) array(),
		'rows'         => $rows ? $rows : array( (object) array() ),
		'pages'        => (object) mbc_get_product_type_pages(),
		'emailMessage' => $email['message'],
		'typeEditUrl'  => current_user_can( 'manage_categories' ) ? admin_url( 'term.php?taxonomy=product-type&tag_ID=' ) : '',
		'ratesUrl'     => current_user_can( 'manage_rates' ) ? admin_url( 'admin.php?page=rates' ) : '',
		'lastChanged'  => $rows ? mbc_get_rate_last_changed( $post->ID )['label'] : '',
	);
}
