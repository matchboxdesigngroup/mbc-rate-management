<?php
/**
 * Handles admin columns for product attributes.
 *
 * @package MBC_Rate_Management
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product Admin Columns Handler Class.
 */
class MBC_Product_Admin_Columns {
	/**
	 * Plugin instance.
	 *
	 * @var MBC_Product_Admin_Columns
	 */
	private static $instance = null;

	/**
	 * Get plugin instance.
	 *
	 * @return MBC_Product_Admin_Columns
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
		add_filter( 'manage_product_posts_columns', array( $this, 'add_product_columns' ) );
		add_action( 'manage_product_posts_custom_column', array( $this, 'render_product_columns' ), 10, 2 );
		add_filter( 'manage_product-attribute_posts_columns', array( $this, 'add_attribute_list_columns' ) );
		add_action( 'manage_product-attribute_posts_custom_column', array( $this, 'render_attribute_list_columns' ), 10, 2 );
		add_filter( 'manage_product_posts_columns', array( $this, 'replace_date_column' ) );
		add_filter( 'post_date_column_time', array( $this, 'modify_date_column_time' ), 10, 2 );
		add_filter( 'post_date_column_status', array( $this, 'remove_date_column_status' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( $this, 'add_product_type_filter' ) );
		add_filter( 'post_row_actions', array( $this, 'remove_quick_edit_action' ), 10, 2 );
		add_action( 'admin_menu', array( $this, 'move_product_attributes_menu' ), 999 );
	}

	/**
	 * Add custom columns to the product list table.
	 *
	 * @param array $columns Existing columns.
	 * @return array Modified columns.
	 */
	public function add_product_columns( $columns ) {
		// Get all unique attribute IDs from all products.
		$all_attribute_ids = $this->get_all_attribute_ids();

		// Add attribute columns after title.
		$new_columns = array();
		foreach ( $columns as $key => $value ) {
			$new_columns[ $key ] = $value;
			if ( 'title' === $key ) {
				// Add our custom attribute columns here.
				$this->add_attribute_columns( $new_columns, $all_attribute_ids );
			}
		}

		return $new_columns;
	}

	/**
	 * Add attribute columns in the desired order.
	 *
	 * @param array $columns           Columns array to modify.
	 * @param array $all_attribute_ids All attribute IDs.
	 */
	private function add_attribute_columns( &$columns, $all_attribute_ids ) {
		// Build attribute lookup.
		$attributes = array();
		foreach ( $all_attribute_ids as $attr_id ) {
			$attr_post = get_post( $attr_id );
			if ( $attr_post ) {
				$attributes[ $attr_post->post_title ] = array(
					'id'         => $attr_id,
					'column_key' => 'product_attr_' . $attr_id,
					'title'      => $attr_post->post_title,
				);
			}
		}

		// Priority attributes in specific order.
		$priority_attributes = array(
			'Min to open',
			'Interest Rate',
			'APY',
			'Minimum Balance to Earn APY',
			'Minimum Loan Amount',
			'Typical APR Range',
		);

		// Add priority attributes first.
		foreach ( $priority_attributes as $attr_title ) {
			if ( isset( $attributes[ $attr_title ] ) ) {
				$attr_data                           = $attributes[ $attr_title ];
				$columns[ $attr_data['column_key'] ] = $attr_data['title'];
				unset( $attributes[ $attr_title ] );
			}
		}

		// Add remaining attributes alphabetically.
		ksort( $attributes );
		foreach ( $attributes as $attr_data ) {
			$columns[ $attr_data['column_key'] ] = $attr_data['title'];
		}
	}

	/**
	 * Add a Data Type column to the product attribute list table.
	 *
	 * @param array $columns Existing columns.
	 * @return array Modified columns.
	 */
	public function add_attribute_list_columns( $columns ) {
		$new_columns = array();
		foreach ( $columns as $key => $value ) {
			$new_columns[ $key ] = $value;
			if ( 'title' === $key ) {
				$new_columns['mbc_data_type'] = __( 'Data Type', 'mbc-rate-management' );
			}
		}

		return $new_columns;
	}

	/**
	 * Render custom columns in the product attribute list table.
	 *
	 * @param string $column  Column name.
	 * @param int    $post_id Attribute post ID.
	 */
	public function render_attribute_list_columns( $column, $post_id ) {
		if ( 'mbc_data_type' !== $column ) {
			return;
		}

		$names = array(
			'text'     => __( 'Text', 'mbc-rate-management' ),
			'percent'  => __( 'Percent', 'mbc-rate-management' ),
			'currency' => __( 'Currency', 'mbc-rate-management' ),
			'button'   => __( 'Button', 'mbc-rate-management' ),
		);

		echo esc_html( $names[ mbc_get_attribute_data_type( $post_id ) ] );
	}

	/**
	 * Replace the default date column with last modified date.
	 *
	 * @param array $columns Existing columns.
	 * @return array Modified columns.
	 */
	public function replace_date_column( $columns ) {
		if ( isset( $columns['date'] ) ) {
			$columns['date'] = __( 'Last Modified', 'mbc-rate-management' );
		}
		return $columns;
	}

	/**
	 * Add product type filter to the admin list table.
	 */
	public function add_product_type_filter() {
		global $typenow;

		if ( 'product' !== $typenow ) {
			return;
		}

		// Get all product types with counts.
		$product_types = get_terms(
			array(
				'taxonomy'   => 'product-type',
				'hide_empty' => false,
			)
		);

		if ( empty( $product_types ) || is_wp_error( $product_types ) ) {
			return;
		}

		// Get the currently selected filter.
		$selected = isset( $_GET['product-type'] ) ? sanitize_text_field( wp_unslash( $_GET['product-type'] ) ) : '';

		echo '<select name="product-type" id="product-type-filter">';
		echo '<option value="">' . esc_html__( 'All Product Types', 'mbc-rate-management' ) . '</option>';

		foreach ( $product_types as $type ) {
			$count = $type->count;
			$label = sprintf(
				'%s (%d)',
				esc_html( $type->name ),
				$count
			);

			printf(
				'<option value="%s" %s>%s</option>',
				esc_attr( $type->slug ),
				selected( $selected, $type->slug, false ),
				esc_html( $label )
			);
		}

		echo '</select>';
	}

	/**
	 * Remove the status display from the date column.
	 *
	 * @param string  $status The status text.
	 * @param WP_Post $post   The post object.
	 * @return string Empty string to remove status.
	 */
	public function remove_date_column_status( $status, $post ) {
		if ( 'product' === $post->post_type ) {
			return '';
		}
		return $status;
	}

	/**
	 * Modify the date column to show last modified time instead of published time.
	 *
	 * @param string  $time  The formatted time.
	 * @param WP_Post $post  The post object.
	 * @return string Modified time.
	 */
	public function modify_date_column_time( $time, $post ) {
		if ( 'product' === $post->post_type ) {
			$date_format = get_option( 'date_format' );
			$time_format = get_option( 'time_format' );
			$full_format = $date_format . ' ' . $time_format;

			$time = get_the_modified_date( $date_format, $post );
		}
		return $time;
	}

	/**
	 * Render the content for custom columns.
	 *
	 * @param string $column  Column name.
	 * @param int    $post_id Post ID.
	 */
	public function render_product_columns( $column, $post_id ) {
		if ( strpos( $column, 'product_attr_' ) === 0 ) {
			$attr_id      = str_replace( 'product_attr_', '', $column );
			$product_data = get_post_meta( $post_id, 'product_attributes_data', true );
			$data_type    = get_field( 'data_type', $attr_id );

			if ( isset( $product_data['rows'][0][ $attr_id ] ) ) {
				$value = $product_data['rows'][0][ $attr_id ];

				if ( 'button' === $data_type && is_array( $value ) ) {
					$btn_text = isset( $value['text'] ) ? $value['text'] : '';
					$btn_url  = isset( $value['url'] ) ? $value['url'] : '';

					if ( ! empty( $btn_text ) && ! empty( $btn_url ) ) {
						echo '<a href="' . esc_url( $btn_url ) . '" target="_blank" class="button button-small">' . esc_html( $btn_text ) . '</a>';
					} else {
						echo '<span class="na">—</span>';
					}
				} else {
					echo esc_html( $value );
				}
			} else {
				echo '<span class="na">—</span>';
			}
		}
	}



	/**
	 * Get all unique attribute IDs from all products.
	 *
	 * @return array Array of attribute IDs.
	 */
	private function get_all_attribute_ids() {
		global $wpdb;

		// Get all products.
		$products = get_posts(
			array(
				'post_type'      => 'product',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		$all_attribute_ids = array();

		foreach ( $products as $product_id ) {
			$product_data = get_post_meta( $product_id, 'product_attributes_data', true );
			if ( isset( $product_data['rows'][0] ) && is_array( $product_data['rows'][0] ) ) {
				foreach ( array_keys( $product_data['rows'][0] ) as $attr_id ) {
					// Skip the Link attribute.
					$attr_post = get_post( $attr_id );
					if ( $attr_post && 'Link' === $attr_post->post_title ) {
						continue;
					}

					if ( ! in_array( $attr_id, $all_attribute_ids, true ) ) {
						$all_attribute_ids[] = $attr_id;
					}
				}
			}
		}

		return $all_attribute_ids;
	}

	/**
	 * Remove the Quick Edit action from product row actions.
	 *
	 * @param array   $actions Array of row action links.
	 * @param WP_Post $post    The post object.
	 * @return array Modified actions array.
	 */
	public function remove_quick_edit_action( $actions, $post ) {
		if ( 'product' === $post->post_type ) {
			unset( $actions['inline hide-if-no-js'] );
		}
		return $actions;
	}

	/**
	 * Move Product Attributes menu to be a submenu under Products.
	 */
	public function move_product_attributes_menu() {
		global $submenu;

		// Remove the Product Attributes menu from its current location.
		if ( isset( $submenu['edit.php?post_type=product-attribute'] ) ) {
			// Store the submenu items.
			$product_attributes_submenu = $submenu['edit.php?post_type=product-attribute'];

			// Remove the top-level menu.
			remove_menu_page( 'edit.php?post_type=product-attribute' );

			// Add Product Attributes as a submenu under Products.
			add_submenu_page(
				'edit.php?post_type=product',
				__( 'Product Attributes', 'mbc-rate-management' ),
				__( 'Product Attributes', 'mbc-rate-management' ),
				'edit_posts',
				'edit.php?post_type=product-attribute'
			);

			// Add the submenu items under Products, excluding "Add New".
			if ( ! empty( $product_attributes_submenu ) ) {
				foreach ( $product_attributes_submenu as $item ) {
					// Skip the main "Product Attributes" page (already added above) and "Add New" page.
					if ( 'edit.php?post_type=product-attribute' !== $item[2] && 'post-new.php?post_type=product-attribute' !== $item[2] ) {
						add_submenu_page(
							'edit.php?post_type=product',
							$item[0],
							$item[0],
							$item[1],
							$item[2]
						);
					}
				}
			}
		}
	}
}

// Initialize the class.
MBC_Product_Admin_Columns::get_instance();
