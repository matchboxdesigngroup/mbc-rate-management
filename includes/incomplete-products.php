<?php
/**
 * Incomplete products.
 *
 * A product is left out of product tables on the site when its first row is
 * missing a value for any visible, non-button column of its type. These
 * helpers share that rule between the block and the admin screens where
 * rates are edited, so editors are warned before a product disappears.
 *
 * @package MBC_Product_Table
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get a product's value rows.
 *
 * @param int $product_id Product post ID.
 * @return array[] Rows keyed by attribute ID. Empty if the product has none.
 */
function mbc_get_product_rows( $product_id ) {
	$data = get_post_meta( absint( $product_id ), 'product_attributes_data', true );

	return isset( $data['rows'] ) && is_array( $data['rows'] ) ? array_values( array_filter( $data['rows'], 'is_array' ) ) : array();
}

/**
 * Get the visible columns a set of rows is missing for a product type.
 *
 * @param array[] $rows    Rows from mbc_get_product_rows().
 * @param int     $term_id Product type term ID.
 * @return string[] Column labels. Empty if nothing is missing.
 */
function mbc_get_missing_columns( $rows, $term_id ) {
	$first   = $rows ? $rows[0] : array();
	$missing = array();

	foreach ( mbc_get_type_columns( $term_id ) as $column ) {
		if ( ! $column['visible'] || 'button' === $column['data_type'] ) {
			continue;
		}

		$value = isset( $first[ $column['id'] ] ) ? $first[ $column['id'] ] : '';
		if ( ! is_scalar( $value ) || '' === trim( (string) $value ) ) {
			$missing[] = $column['label'];
		}
	}

	return $missing;
}

/**
 * Get the columns that keep a product out of its product tables.
 *
 * @param int          $product_id Product post ID.
 * @param array[]|null $rows       Rows to check. Defaults to the saved rows.
 * @return string[] Column labels across the product's types. Empty if complete.
 */
function mbc_get_product_missing_columns( $product_id, $rows = null ) {
	$types = get_the_terms( $product_id, 'product-type' );
	if ( ! $types || is_wp_error( $types ) ) {
		return array();
	}

	if ( null === $rows ) {
		$rows = mbc_get_product_rows( $product_id );
	}

	$missing = array();
	foreach ( $types as $type ) {
		$missing = array_merge( $missing, mbc_get_missing_columns( $rows, $type->term_id ) );
	}

	return array_values( array_unique( $missing ) );
}

/**
 * Get the warning shown where rates are edited.
 *
 * @param string[] $missing Column labels from mbc_get_product_missing_columns().
 * @return string Warning text.
 */
function mbc_get_hidden_product_message( $missing ) {
	return sprintf(
		/* translators: %s: comma-separated column names. */
		__( 'Hidden from rate tables on the site until these are filled in: %s.', 'mbc-product-table' ),
		implode( ', ', $missing )
	);
}
