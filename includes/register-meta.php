<?php
/**
 * Register custom post meta for product attributes data.
 *
 * @package MBC_Product_Table
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register custom post meta for product attributes data.
 *
 * This allows us to store and retrieve product attributes data in a structured way.
 */
function mbc_register_product_attributes_data_meta() {
	register_post_meta(
		'product',
		'product_attributes_data',
		array(
			'type'          => 'object',
			'single'        => true,
			'show_in_rest'  => array(
				'schema' => array(
					'type'                 => 'object',
					'properties'           => array(
						'rows'            => array(
							'type'  => 'array',
							'items' => array(
								'type'                 => 'object',
								'additionalProperties' => true,
							),
						),
						'selectedColumns' => array(
							'type'  => 'array',
							'items' => array(
								'type' => 'number',
							),
						),
					),
					'additionalProperties' => false,
				),
			),
			'auth_callback' => function () {
				return current_user_can( 'edit_posts' );
			},
		)
	);
}
add_action( 'init', 'mbc_register_product_attributes_data_meta' );

// Register meta for REST API.
register_rest_field(
	'product',
	'product_attributes_data',
	array(
		'get_callback'    => function ( $post ) {
			$meta = get_post_meta( $post['id'], 'product_attributes_data', true );
			error_log( 'REST API meta for product ' . $post['id'] . ': ' . print_r( $meta, true ) );
			return $meta;
		},
		'update_callback' => null,
		'schema'          => null,
	)
);

// Add meta to the REST API response.
add_filter(
	'rest_prepare_product',
	function ( $response, $post, $request ) {
		$meta                   = get_post_meta( $post->ID, 'product_attributes_data', true );
		$response->data['meta'] = array(
			'product_attributes_data' => $meta,
		);
		return $response;
	},
	10,
	3
);
