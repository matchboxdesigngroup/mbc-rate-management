<?php // phpcs:disable WordPress.Files.FileName.InvalidClassFileName
/**
 * Plugin Name: MBC - Rate Management
 * Description: Products, rates and the blocks that display them: Product Table, Product Card and Rates Slider.
 * Version: 1.2.0
 * Author: Matchbox Design Group
 * Author URI: https://matchboxdesigngroup.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: mbc-rate-management
 *
 * @package MBC_Rate_Management
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants.
define( 'MBC_RATE_MANAGEMENT_VERSION', '1.2.0' );
define( 'MBC_RATE_MANAGEMENT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MBC_RATE_MANAGEMENT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Include required files.
require_once MBC_RATE_MANAGEMENT_PLUGIN_DIR . 'includes/helpers.php';
require_once MBC_RATE_MANAGEMENT_PLUGIN_DIR . 'includes/acf.php';
require_once MBC_RATE_MANAGEMENT_PLUGIN_DIR . 'includes/columns.php';
require_once MBC_RATE_MANAGEMENT_PLUGIN_DIR . 'includes/attribute-footnote.php';
require_once MBC_RATE_MANAGEMENT_PLUGIN_DIR . 'includes/incomplete-products.php';
require_once MBC_RATE_MANAGEMENT_PLUGIN_DIR . 'includes/class-mbc-product-meta.php';
require_once MBC_RATE_MANAGEMENT_PLUGIN_DIR . 'includes/rates-admin.php';
require_once MBC_RATE_MANAGEMENT_PLUGIN_DIR . 'includes/product-edit.php';
require_once MBC_RATE_MANAGEMENT_PLUGIN_DIR . 'includes/type-columns-admin.php';
require_once MBC_RATE_MANAGEMENT_PLUGIN_DIR . 'includes/admin-assets.php';
require_once MBC_RATE_MANAGEMENT_PLUGIN_DIR . 'includes/class-mbc-product-admin-columns.php';
require_once MBC_RATE_MANAGEMENT_PLUGIN_DIR . 'includes/class-mbc-product-archive-status.php';
require_once MBC_RATE_MANAGEMENT_PLUGIN_DIR . 'includes/register-meta.php';
require_once MBC_RATE_MANAGEMENT_PLUGIN_DIR . 'includes/admin-ui.php';

// WP-CLI commands (`wp rb-rates ...`); loads nothing outside WP-CLI.
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once MBC_RATE_MANAGEMENT_PLUGIN_DIR . 'includes/cli.php';
}

/**
 * Main plugin class.
 */
class MBC_Rate_Management {
	/**
	 * Plugin instance.
	 *
	 * @var MBC_Rate_Management
	 */
	private static $instance = null;

	/**
	 * Get plugin instance.
	 *
	 * @return MBC_Rate_Management
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->init_hooks();
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		add_action( 'init', array( $this, 'init' ) );
		add_action( 'admin_head', array( $this, 'hide_product_type_description' ) );
		add_action( 'admin_head', array( $this, 'remove_yoast_meta_box' ) );
	}

	/**
	 * Initialize the plugin.
	 */
	public function init() {
		// Include the render callbacks.
		require_once __DIR__ . '/src/blocks/product-table/render.php';
		require_once __DIR__ . '/src/blocks/rates-slider/render.php';
		require_once __DIR__ . '/src/blocks/product-card/render.php';

		// Register product table block.
		$product_table_json = __DIR__ . '/build/blocks/product-table/block.json';
		if ( file_exists( $product_table_json ) ) {
			register_block_type(
				__DIR__ . '/build/blocks/product-table',
				array(
					'render_callback' => 'mbc_render_product_tables_block',
				)
			);
		}

		// Register product card block.
		$product_card_json = __DIR__ . '/build/blocks/product-card/block.json';
		if ( file_exists( $product_card_json ) ) {
			register_block_type(
				__DIR__ . '/build/blocks/product-card',
				array(
					'render_callback' => 'mbc_render_product_card_block',
				)
			);
		}

		// Register rates slider block.
		$rates_slider_json = __DIR__ . '/build/blocks/rates-slider/block.json';
		if ( file_exists( $rates_slider_json ) ) {
			register_block_type(
				__DIR__ . '/build/blocks/rates-slider',
				array(
					'render_callback' => function ( $block_attributes, $content ) {
						return mbc_render_rates_slider_block( $block_attributes );
					},
				)
			);
		}
	}

	/**
	 * Hides the description field for product_types taxonomy terms.
	 */
	public function hide_product_type_description() {
		$screen = get_current_screen();
		if ( $screen && 'product-type' === $screen->taxonomy ) {
			?>
			<style>
				.term-description-wrap { display: none !important; }
			</style>
			<?php
		}
	}

	/**
	 * Hide Yoast SEO meta box from product type taxonomy term pages.
	 */
	public function remove_yoast_meta_box() {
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
}

/**
 * Initialize the plugin.
 */
add_action(
	'plugins_loaded',
	function () {
		MBC_Rate_Management::get_instance();
		MBC_Product_Meta::get_instance();
		MBC_Product_Admin_Columns::get_instance();
		MBC_Product_Archive_Status::get_instance();
	}
);
