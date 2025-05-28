<?php
/**
 * Plugin Name: MBC - Product Table
 * Description: A block for displaying product tables with customizable attributes.
 * Version: 1.0.0
 * Author: Matchbox Design Group
 * Author URI: https://matchboxdesigngroup.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: mbc-product-table
 *
 * @package MBC_Product_Table
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the block using the metadata loaded from the `block.json` file.
 * Behind the scenes, it registers also all assets so they can be enqueued
 * through the block editor in the corresponding context.
 *
 * @see https://developer.wordpress.org/reference/functions/register_block_type/
 */
function mbc_product_table_init() {
	// Include the render callback.
	require_once __DIR__ . '/src/render.php';

	$block_json_file = __DIR__ . '/build/block.json';

	if ( ! file_exists( $block_json_file ) ) {
		error_log( 'MBC Product Table: block.json not found at ' . $block_json_file );
		return;
	}

	$block_type = register_block_type(
		__DIR__ . '/build',
		array(
			'render_callback' => 'mbc_render_product_tables_block',
		)
	);
}
add_action( 'init', 'mbc_product_table_init' );
