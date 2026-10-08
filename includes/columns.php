<?php
/**
 * Product type column settings.
 *
 * One source of truth for which attribute columns a product type shows, in
 * what order, and how. Used by the Product Table block, the product edit
 * screen and the Rates page.
 *
 * Column settings are stored on the product type term as `mbc_columns`
 * (written by the column builder). Until a type has them, the ACF
 * "Choose Attributes" field order is used with default settings.
 *
 * @package MBC_Product_Table
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get the ordered column settings for a product type.
 *
 * Each column is an array with:
 * - id              (int)    Product attribute post ID.
 * - title           (string) Attribute name.
 * - label           (string) Column heading on the site (defaults to title).
 * - data_type       (string) 'text' or 'button'.
 * - format          (string) 'percent', 'currency', 'text' or 'button'.
 * - footnote_marker (string) Footnote marker set on the attribute.
 * - managed         (bool)   Whether the attribute is a managed rate.
 * - phone           (bool)   Whether the column shows on phones.
 *
 * @param int $term_id Product type term ID.
 * @return array[] Ordered columns. Empty if the type has none.
 */
function mbc_get_type_columns( $term_id ) {
	static $cache = array();

	$term_id = absint( $term_id );
	if ( ! $term_id ) {
		return array();
	}

	if ( isset( $cache[ $term_id ] ) ) {
		return $cache[ $term_id ];
	}

	$settings = array();
	$saved    = get_term_meta( $term_id, 'mbc_columns', true );

	if ( is_array( $saved ) && ! empty( $saved ) ) {
		foreach ( $saved as $column ) {
			if ( ! empty( $column['id'] ) ) {
				$settings[] = $column;
			}
		}
	} elseif ( function_exists( 'get_field' ) ) {
		$selected = get_field( 'choose_attributes', 'product-type_' . $term_id );
		foreach ( (array) $selected as $attr ) {
			$attr_id = is_object( $attr ) ? $attr->ID : absint( $attr );
			if ( $attr_id ) {
				$settings[] = array( 'id' => $attr_id );
			}
		}
	}

	$columns = array();
	foreach ( $settings as $setting ) {
		$column = mbc_build_column( $setting );
		if ( $column && ! isset( $columns[ $column['id'] ] ) ) {
			$columns[ $column['id'] ] = $column;
		}
	}

	$cache[ $term_id ] = array_values( $columns );

	return $cache[ $term_id ];
}

/**
 * Build one column from its saved settings and the attribute's fields.
 *
 * @param array $setting Saved settings: id, plus optional label and phone.
 * @return array|null Column, or null if the attribute no longer exists.
 */
function mbc_build_column( $setting ) {
	$attr = get_post( absint( $setting['id'] ) );
	if ( ! $attr || 'product-attribute' !== $attr->post_type || 'trash' === $attr->post_status ) {
		return null;
	}

	$data_type = function_exists( 'get_field' ) ? get_field( 'data_type', $attr->ID ) : '';
	$data_type = 'button' === $data_type ? 'button' : 'text';
	$label     = isset( $setting['label'] ) ? trim( (string) $setting['label'] ) : '';

	return array(
		'id'              => $attr->ID,
		'title'           => $attr->post_title,
		'label'           => '' !== $label ? $label : $attr->post_title,
		'data_type'       => $data_type,
		'format'          => mbc_get_attribute_format( $attr, $data_type ),
		'footnote_marker' => function_exists( 'get_field' ) ? (string) get_field( 'footnote_markers', $attr->ID ) : '',
		'managed'         => function_exists( 'get_field' ) ? (bool) get_field( 'managed_rate', $attr->ID ) : false,
		'phone'           => isset( $setting['phone'] ) ? (bool) $setting['phone'] : true,
	);
}

/**
 * Get how an attribute's values should be formatted.
 *
 * Uses the attribute's `mbc_format` meta when set, otherwise infers it from
 * the attribute name.
 *
 * @param WP_Post $attr      Product attribute post.
 * @param string  $data_type 'text' or 'button'.
 * @return string 'percent', 'currency', 'text' or 'button'.
 */
function mbc_get_attribute_format( $attr, $data_type ) {
	if ( 'button' === $data_type ) {
		return 'button';
	}

	$format = get_post_meta( $attr->ID, 'mbc_format', true );
	if ( in_array( $format, array( 'percent', 'currency', 'text' ), true ) ) {
		return $format;
	}

	// Check currency words first: "Minimum Balance to Earn APY" is an amount, not a rate.
	if ( preg_match( '/\b(minimum|balance|fee|deposit|amount)\b/i', $attr->post_title ) ) {
		$format = 'currency';
	} elseif ( preg_match( '/\b(APY|APR|rate)\b/i', $attr->post_title ) ) {
		$format = 'percent';
	} else {
		$format = 'text';
	}

	/**
	 * Filters the inferred format of a product attribute.
	 *
	 * @param string  $format 'percent', 'currency' or 'text'.
	 * @param WP_Post $attr   Product attribute post.
	 */
	return apply_filters( 'mbc_attribute_format', $format, $attr );
}

/**
 * Get the attribute IDs for a product type, in column order.
 *
 * @param int $term_id Product type term ID.
 * @return int[] Attribute IDs.
 */
function mbc_get_type_attribute_ids( $term_id ) {
	return wp_list_pluck( mbc_get_type_columns( $term_id ), 'id' );
}

/**
 * Get the heading for a product type's product name column.
 *
 * @param int $term_id Product type term ID.
 * @return string Heading, 'Term' by default.
 */
function mbc_get_type_title_label( $term_id ) {
	$label = trim( (string) get_term_meta( absint( $term_id ), 'mbc_title_label', true ) );

	return '' !== $label ? $label : __( 'Term', 'mbc-product-table' );
}

/**
 * Register the column settings term meta and expose resolved columns over REST.
 */
function mbc_register_column_settings() {
	$auth = function ( $allowed, $meta_key, $term_id ) {
		return current_user_can( 'edit_term', $term_id );
	};

	register_term_meta(
		'product-type',
		'mbc_columns',
		array(
			'type'              => 'array',
			'single'            => true,
			'default'           => array(),
			'sanitize_callback' => 'mbc_sanitize_column_settings',
			'auth_callback'     => $auth,
			'show_in_rest'      => array(
				'schema' => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'properties'           => array(
							'id'    => array( 'type' => 'integer' ),
							'label' => array( 'type' => 'string' ),
							'phone' => array( 'type' => 'boolean' ),
						),
						'additionalProperties' => false,
					),
				),
			),
		)
	);

	register_term_meta(
		'product-type',
		'mbc_title_label',
		array(
			'type'              => 'string',
			'single'            => true,
			'default'           => '',
			'sanitize_callback' => 'sanitize_text_field',
			'auth_callback'     => $auth,
			'show_in_rest'      => true,
		)
	);

	register_rest_field(
		'product-type',
		'mbc_table',
		array(
			'get_callback' => function ( $term ) {
				return array(
					'title_label' => mbc_get_type_title_label( $term['id'] ),
					'columns'     => mbc_get_type_columns( $term['id'] ),
				);
			},
			'schema'       => array(
				'description' => __( 'Resolved product table columns for this product type.', 'mbc-product-table' ),
				'type'        => 'object',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
		)
	);
}
add_action( 'init', 'mbc_register_column_settings', 20 );

/**
 * Sanitize saved column settings.
 *
 * @param mixed $value Raw value.
 * @return array[] List of { id, label, phone }.
 */
function mbc_sanitize_column_settings( $value ) {
	$clean = array();
	$seen  = array();

	foreach ( (array) $value as $column ) {
		$id = isset( $column['id'] ) ? absint( $column['id'] ) : 0;
		if ( ! $id || isset( $seen[ $id ] ) ) {
			continue;
		}

		$seen[ $id ] = true;
		$clean[]     = array(
			'id'    => $id,
			'label' => isset( $column['label'] ) ? sanitize_text_field( $column['label'] ) : '',
			'phone' => ! isset( $column['phone'] ) || (bool) $column['phone'],
		);
	}

	return $clean;
}
