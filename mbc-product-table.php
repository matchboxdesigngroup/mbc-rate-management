<?php // phpcs:disable WordPress.Files.FileName.InvalidClassFileName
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

// Define plugin constants.
define( 'MBC_PRODUCT_TABLE_VERSION', '1.0.0' );
define( 'MBC_PRODUCT_TABLE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MBC_PRODUCT_TABLE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Include required files.
require_once MBC_PRODUCT_TABLE_PLUGIN_DIR . 'includes/class-mbc-product-meta.php';
require_once MBC_PRODUCT_TABLE_PLUGIN_DIR . 'includes/class-mbc-product-meta-ui.php';
require_once MBC_PRODUCT_TABLE_PLUGIN_DIR . 'includes/register-meta.php';
require_once MBC_PRODUCT_TABLE_PLUGIN_DIR . 'includes/admin-ui.php';

/**
 * Main plugin class.
 */
class MBC_Product_Table {
	/**
	 * Plugin instance.
	 *
	 * @var MBC_Product_Table
	 */
	private static $instance = null;

	/**
	 * Get plugin instance.
	 *
	 * @return MBC_Product_Table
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
		MBC_Product_Table::get_instance();
		MBC_Product_Meta::get_instance();
	}
);
