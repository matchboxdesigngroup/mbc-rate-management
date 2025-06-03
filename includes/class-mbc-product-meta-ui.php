<?php
/**
 * Handles UI enhancements for product meta boxes.
 *
 * @package MBC_Product_Table
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product Meta UI Handler Class.
 */
class MBC_Product_Meta_UI {
	/**
	 * Plugin instance.
	 *
	 * @var MBC_Product_Meta_UI
	 */
	private static $instance = null;

	/**
	 * Get plugin instance.
	 *
	 * @return MBC_Product_Meta_UI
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
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'admin_footer', array( $this, 'render_styles' ) );
	}

	/**
	 * Enqueue scripts.
	 */
	public function enqueue_scripts() {
		$screen = get_current_screen();
		if ( 'product' !== $screen->post_type ) {
			return;
		}

		// Note: This script is loaded directly from src/ rather than build/ because:
		// 1. It's a simple jQuery script for meta box UI.
		// 2. It's not part of the block editor build process( @wordpress / scripts ).
		// 3. It doesn't require bundling/minification.
		// 4. It's only used in the post editor, not the block editor.
		wp_enqueue_script(
			'mbc-product-meta',
			plugin_dir_url( __DIR__ ) . 'src/product-meta.js',
			array( 'jquery' ),
			filemtime( plugin_dir_path( __DIR__ ) . 'src/product-meta.js' ),
			true
		);
	}

	/**
	 * Render styles.
	 */
	public function render_styles() {
		$screen = get_current_screen();
		if ( 'product' !== $screen->post_type ) {
			return;
		}
		?>
		<style>
			.mbc-product-attributes {
				padding: 10px;
			}
			.mbc-repeater-toggle {
				margin-bottom: 20px;
				padding: 10px;
				background: #f8f9fa;
				border: 1px solid #ddd;
				border-radius: 4px;
			}
			.mbc-repeater-toggle label {
				font-weight: 600;
			}
			.mbc-attribute-row {
				margin-bottom: 30px;
				padding: 15px;
				border: 1px solid #ddd;
				background: #fff;
			}
			.mbc-row-header {
				display: flex;
				justify-content: space-between;
				align-items: center;
				margin-bottom: 15px;
				padding-bottom: 10px;
				border-bottom: 1px solid #eee;
			}
			.mbc-row-header h4 {
				margin: 0;
			}
			.mbc-attribute-field {
				margin-bottom: 15px;
			}
			.mbc-attribute-field label {
				display: block;
				font-weight: 600;
				margin-bottom: 5px;
			}
			.mbc-attribute-field input[type="text"],
			.mbc-attribute-field input[type="url"],
			.mbc-attribute-field input[type="email"],
			.mbc-attribute-field input[type="number"] {
				width: 100%;
				max-width: 400px;
			}
			.button-fields {
				display: flex;
				flex-direction: column;
				gap: 10px;
				max-width: 400px;
			}
			.button-fields label {
				font-weight: normal;
			}
			.add-row {
				margin-top: 15px;
			}
		</style>
		<?php
	}
}

// Initialize the class.
MBC_Product_Meta_UI::get_instance();
