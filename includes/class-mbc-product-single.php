<?php
/**
 * Handles display of product attributes on single product pages.
 *
 * @package MBC_Product_Table
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product Single Display Class.
 */
class MBC_Product_Single {
	/**
	 * Plugin instance.
	 *
	 * @var MBC_Product_Single
	 */
	private static $instance = null;

	/**
	 * Get plugin instance.
	 *
	 * @return MBC_Product_Single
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
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'genesis_entry_content', array( $this, 'display_product_attributes' ), 15 );
	}

	/**
	 * Enqueue scripts and styles.
	 */
	public function enqueue_scripts() {
		if ( ! is_singular( 'product' ) ) {
			return;
		}

		wp_enqueue_style(
			'mbc-product-single',
			plugin_dir_url( __DIR__ ) . 'build/style.css',
			array(),
			filemtime( plugin_dir_path( __DIR__ ) . 'build/style.css' )
		);
	}

	/**
	 * Display product attributes on single product pages.
	 */
	public function display_product_attributes() {
		if ( ! is_singular( 'product' ) ) {
			return;
		}

		$product_id = get_the_ID();
		$data       = get_post_meta( $product_id, 'product_attributes_data', true );

		if ( empty( $data['rows'] ) ) {
			return;
		}

		$product_types = get_the_terms( $product_id, 'product-type' );
		if ( empty( $product_types ) || is_wp_error( $product_types ) ) {
			return;
		}

		$attribute_ids = array();
		foreach ( $product_types as $type ) {
			$selected = get_field( 'choose_attributes', 'product-type_' . $type->term_id );
			if ( is_array( $selected ) ) {
				$attribute_ids = array_merge( $attribute_ids, $selected );
			}
		}
		$attribute_ids = array_unique( $attribute_ids );

		if ( empty( $attribute_ids ) ) {
			return;
		}

		echo '<div class="product-attributes">';
		foreach ( $attribute_ids as $attr_id ) {
			$attr_post = get_post( $attr_id );
			if ( ! $attr_post ) {
				continue;
			}

			$value = isset( $data['rows'][0][ $attr_id ] ) ? $data['rows'][0][ $attr_id ] : '';
			if ( empty( $value ) ) {
				continue;
			}

			$data_type     = get_field( 'data_type', $attr_id );
			$display_value = $this->format_attribute_value( $value, $data_type );

			if ( ! empty( $display_value ) ) {
				printf(
					'<div class="product-attribute">
						<span class="attribute-label">%s</span>
						<span class="attribute-value">%s</span>
					</div>',
					esc_html( $attr_post->post_title ),
					wp_kses_post( $display_value )
				);
			}
		}
		echo '</div>';
	}

	/**
	 * Format attribute value based on data type.
	 *
	 * @param mixed  $value     The attribute value.
	 * @param string $data_type The data type.
	 * @return string The formatted value.
	 */
	private function format_attribute_value( $value, $data_type ) {
		switch ( $data_type ) {
			case 'button':
				if ( ! is_array( $value ) || empty( $value['text'] ) || empty( $value['url'] ) ) {
					return '';
				}
				$target = ! empty( $value['newWindow'] ) ? ' target="_blank" rel="noopener noreferrer"' : '';
				return sprintf(
					'<a href="%s" class="button"%s>%s</a>',
					esc_url( $value['url'] ),
					$target,
					esc_html( $value['text'] )
				);

			case 'url':
				if ( empty( $value ) ) {
					return '';
				}
				return sprintf(
					'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
					esc_url( $value ),
					esc_html( $value )
				);

			case 'email':
				if ( empty( $value ) ) {
					return '';
				}
				return sprintf(
					'<a href="mailto:%s">%s</a>',
					esc_attr( $value ),
					esc_html( $value )
				);

			default:
				return esc_html( $value );
		}
	}
}

// Initialize the class.
MBC_Product_Single::get_instance();
