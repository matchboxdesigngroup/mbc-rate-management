<?php
/**
 * Admin UI modifications for the product table plugin.
 *
 * @package MBC_Rate_Management
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hides the description field for product_types taxonomy terms.
 */
function mbc_hide_product_type_description() {
	$screen = get_current_screen();
	if ( $screen && 'product-type' === $screen->taxonomy ) {
		?>
		<style>
			.term-description-wrap { display: none !important; }
		</style>
		<?php
	}
}
add_action( 'admin_head', 'mbc_hide_product_type_description' );

/**
 * Hide Yoast SEO meta box from product type taxonomy term pages.
 */
function mbc_remove_yoast_meta_box() {
	// Check if Yoast SEO is active.
	if ( ! defined( 'WPSEO_VERSION' ) ) {
		return;
	}

	$screen = get_current_screen();
	if ( $screen && 'product-type' === $screen->taxonomy ) {
		?>
		<style>
			#wpseo_meta { display: none !important; }
			#wpseo_meta_box { display: none !important; }
		</style>
		<?php
	}
}
add_action( 'admin_head', 'mbc_remove_yoast_meta_box' );
