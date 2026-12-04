<?php
/**
 * Admin screen apps: the Rates page, the product edit screen and the
 * product type column builder. Built from src/admin/ into build/admin/.
 *
 * @package MBC_Rate_Management
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueue one admin app with its built dependencies and boot data.
 *
 * @param string $name        Entry name in build/admin/, e.g. 'rates'.
 * @param string $object_name Global the boot data is assigned to.
 * @param array  $data        Boot data.
 * @param array  $styles      Extra style handles the app's CSS depends on.
 * @return bool Whether the app was enqueued.
 */
function mbc_enqueue_admin_app( $name, $object_name, $data, $styles = array() ) {
	$asset_file = MBC_RATE_MANAGEMENT_PLUGIN_DIR . 'build/admin/' . $name . '.asset.php';
	if ( ! file_exists( $asset_file ) ) {
		return false;
	}

	$asset  = require $asset_file;
	$handle = 'mbc-admin-' . $name;

	wp_enqueue_script(
		$handle,
		MBC_RATE_MANAGEMENT_PLUGIN_URL . 'build/admin/' . $name . '.js',
		$asset['dependencies'],
		$asset['version'],
		true
	);

	wp_add_inline_script(
		$handle,
		'window.' . $object_name . ' = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
		'before'
	);

	if ( file_exists( MBC_RATE_MANAGEMENT_PLUGIN_DIR . 'build/admin/' . $name . '.css' ) ) {
		wp_enqueue_style(
			$handle,
			MBC_RATE_MANAGEMENT_PLUGIN_URL . 'build/admin/' . $name . '.css',
			array_merge( array( 'wp-components' ), $styles ),
			$asset['version']
		);
	} else {
		wp_enqueue_style( 'wp-components' );
	}

	// Previews reuse the block CSS, which reads the theme's colours from
	// theme.json custom properties. The front end prints those, admin
	// screens don't, so add only the variables here.
	if ( in_array( 'matchbox-product-table-style', $styles, true ) && function_exists( 'wp_get_global_stylesheet' ) ) {
		wp_add_inline_style( 'matchbox-product-table-style', wp_get_global_stylesheet( array( 'variables' ) ) );
	}

	return true;
}

/**
 * Enqueue the app for the current admin screen.
 *
 * @param string $hook_suffix Admin page hook.
 */
function mbc_enqueue_admin_apps( $hook_suffix ) {
	$screen = get_current_screen();
	if ( ! $screen ) {
		return;
	}

	if ( 'toplevel_page_rates' === $hook_suffix && current_user_can( 'manage_rates' ) ) {
		mbc_enqueue_admin_app(
			'rates',
			'mbcRates',
			array(
				'types'         => mbc_get_rates_data(),
				'email'         => mbc_get_rate_email_status_for_client(),
				'attributesUrl' => current_user_can( 'edit_posts' ) ? admin_url( 'edit.php?post_type=product-attribute' ) : '',
			)
		);
		return;
	}

	if ( 'product' === $screen->post_type && 'post' === $screen->base ) {
		global $post;
		if ( $post instanceof WP_Post ) {
			mbc_enqueue_admin_app( 'product-edit', 'mbcProductEdit', mbc_get_product_edit_data( $post ), array( 'matchbox-product-table-style' ) );
		}
		return;
	}

	if ( 'product-type' === $screen->taxonomy && in_array( $screen->base, array( 'edit-tags', 'term' ), true ) ) {
		$term_id = 'term' === $screen->base && isset( $_GET['tag_ID'] ) ? absint( $_GET['tag_ID'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only.
		mbc_enqueue_admin_app( 'type-columns', 'mbcTypeColumns', mbc_get_type_columns_data( $term_id ), array( 'matchbox-product-table-style' ) );
	}
}
add_action( 'admin_enqueue_scripts', 'mbc_enqueue_admin_apps' );
