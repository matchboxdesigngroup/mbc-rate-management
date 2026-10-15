<?php
/**
 * Product type column settings.
 *
 * One source of truth for which attribute columns a product type has, in
 * what order, and how they display. Used by the Product Table block and the
 * product edit screen.
 *
 * The ACF "Choose Attributes" field decides which attributes a type has.
 * The `mbc_columns` term meta (written by the column builder) only changes
 * how they display: order, heading, visibility and whether they show on
 * phones. Attributes missing from `mbc_columns` are added at the end with
 * default settings, so they are never lost.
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
 * - footnote_text   (string) Footnote text set on the attribute (limited HTML).
 * - managed         (bool)   Whether the attribute is a managed rate.
 * - visible         (bool)   Whether the column shows in the table.
 * - phone           (bool)   Whether the column shows on phones.
 *
 * Hidden columns are still returned so the attribute stays editable on
 * products. Filter on `visible` when displaying.
 *
 * @param int $term_id Product type term ID.
 * @return array[] Ordered columns. Empty if the type has none.
 */
function mbc_get_type_columns( $term_id ) {
	$term_id = absint( $term_id );
	if ( ! $term_id ) {
		return array();
	}

	$cache = &mbc_type_columns_cache();
	if ( isset( $cache[ $term_id ] ) ) {
		return $cache[ $term_id ];
	}

	// Which attributes the type has comes from ACF "Choose Attributes".
	$attribute_ids = array();
	if ( function_exists( 'get_field' ) ) {
		foreach ( (array) get_field( 'choose_attributes', 'product-type_' . $term_id ) as $attr ) {
			$attr_id = is_object( $attr ) ? $attr->ID : absint( $attr );
			if ( $attr_id ) {
				$attribute_ids[ $attr_id ] = true;
			}
		}
	}

	// Saved display settings first, in their order, for attributes the type still has.
	$settings = array();
	$saved    = get_term_meta( $term_id, 'mbc_columns', true );
	foreach ( (array) $saved as $setting ) {
		$attr_id = isset( $setting['id'] ) ? absint( $setting['id'] ) : 0;
		if ( isset( $attribute_ids[ $attr_id ] ) && ! isset( $settings[ $attr_id ] ) ) {
			$settings[ $attr_id ] = $setting;
		}
	}

	// Then any attributes without saved settings, with defaults.
	foreach ( array_keys( $attribute_ids ) as $attr_id ) {
		if ( ! isset( $settings[ $attr_id ] ) ) {
			$settings[ $attr_id ] = array( 'id' => $attr_id );
		}
	}

	$columns = array();
	foreach ( $settings as $setting ) {
		$column = mbc_build_column( $setting );
		if ( $column ) {
			$columns[] = $column;
		}
	}

	$cache[ $term_id ] = $columns;

	return $columns;
}

/**
 * Get the request-level column cache.
 *
 * @return array Cache keyed by term ID, by reference.
 */
function &mbc_type_columns_cache() {
	static $cache = array();

	return $cache;
}

/**
 * Clear the request-level column cache.
 */
function mbc_clear_type_columns_cache() {
	$cache = &mbc_type_columns_cache();
	$cache = array();
}

/**
 * Clear the column cache when column settings change.
 *
 * @param int    $meta_id  Meta ID.
 * @param int    $term_id  Term ID.
 * @param string $meta_key Meta key.
 */
function mbc_maybe_clear_type_columns_cache( $meta_id, $term_id, $meta_key ) {
	if ( in_array( $meta_key, array( 'mbc_columns', 'mbc_title_label' ), true ) ) {
		mbc_clear_type_columns_cache();
	}
}
add_action( 'added_term_meta', 'mbc_maybe_clear_type_columns_cache', 10, 3 );
add_action( 'updated_term_meta', 'mbc_maybe_clear_type_columns_cache', 10, 3 );
add_action( 'deleted_term_meta', 'mbc_maybe_clear_type_columns_cache', 10, 3 );
add_action( 'edited_product-type', 'mbc_clear_type_columns_cache' );
add_action( 'save_post_product-attribute', 'mbc_clear_type_columns_cache' );
add_action( 'acf/save_post', 'mbc_clear_type_columns_cache', 20 );

/**
 * Build one column from its saved settings and the attribute's fields.
 *
 * @param array $setting Saved settings: id, plus optional label, visible and phone.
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
		'footnote_marker' => function_exists( 'get_field' ) ? trim( (string) get_field( 'footnote_markers', $attr->ID ) ) : '',
		'footnote_text'   => mbc_get_attribute_footnote_text( $attr->ID ),
		'managed'         => function_exists( 'get_field' ) ? (bool) get_field( 'managed_rate', $attr->ID ) : false,
		'visible'         => isset( $setting['visible'] ) ? rest_sanitize_boolean( $setting['visible'] ) : true,
		'phone'           => isset( $setting['phone'] ) ? rest_sanitize_boolean( $setting['phone'] ) : true,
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
 * Get all attribute IDs for a product type, in column order.
 *
 * Includes hidden columns, so use this for editing product values.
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
							'id'      => array( 'type' => 'integer' ),
							'label'   => array( 'type' => 'string' ),
							'visible' => array( 'type' => 'boolean' ),
							'phone'   => array( 'type' => 'boolean' ),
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
 * @return array[] List of { id, label, visible, phone }.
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
			'id'      => $id,
			'label'   => isset( $column['label'] ) ? sanitize_text_field( $column['label'] ) : '',
			'visible' => ! isset( $column['visible'] ) || rest_sanitize_boolean( $column['visible'] ),
			'phone'   => ! isset( $column['phone'] ) || rest_sanitize_boolean( $column['phone'] ),
		);
	}

	return $clean;
}
