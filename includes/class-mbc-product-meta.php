<?php
/**
 * Handles product meta boxes for attributes.
 *
 * @package MBC_Product_Table
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product Meta Handler Class.
 */
class MBC_Product_Meta {
	/**
	 * Plugin instance.
	 *
	 * @var MBC_Product_Meta
	 */
	private static $instance = null;

	/**
	 * Get plugin instance.
	 *
	 * @return MBC_Product_Meta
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
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post_product', array( $this, 'save_meta_box_data' ) );
		add_action( 'init', array( $this, 'register_product_attributes_data_meta' ) );
		add_action( 'init', array( $this, 'add_manage_offered_rates_to_admin' ) );
		add_action( 'init', array( $this, 'create_rates_editor_role' ) );
		add_action( 'admin_menu', array( $this, 'add_offered_rates_menu_page' ) );
	}

	/**
	 * Register custom post meta for product attributes data.
	 *
	 * This allows us to store and retrieve product attributes data in a structured way.
	 */
	public function register_product_attributes_data_meta() {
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

	/**
	 * Add the manage_offered_rates capability to the administrator role.
	 */
	public function add_manage_offered_rates_to_admin() {
		$role = get_role( 'administrator' );
		if ( $role && ! $role->has_cap( 'manage_offered_rates' ) ) {
			$role->add_cap( 'manage_offered_rates' );
		}
	}

	/**
	 * Create a custom user role for managing offered rates.
	 *
	 * This function creates a new user role called "Rates Editor" with specific capabilities.
	 */
	public function create_rates_editor_role() {
		// Add the role only if it doesn't already exist.
		if ( ! get_role( 'rates_editor' ) ) {
			add_role(
				'rates_editor',
				'Rates Editor',
				array(
					'read'                 => true,
					// This capability will be used to grant access to the offered rates page.
					'manage_offered_rates' => true,
					// Optionally, if you want Rates Editors to edit products but with limited permissions.
					'edit_posts'           => false,
					'edit_products'        => true,
					// Add additional capabilities as needed.
				)
			);
		}
	}

	/**
	 * Add the offered rates menu page to the admin menu.
	 */
	public function add_offered_rates_menu_page() {
		add_menu_page(
			'Manage Offered Rates',       // Page title.
			'Offered Rates',              // Menu title.
			'manage_offered_rates',       // Capability required.
			'offered-rates',              // Menu slug.
			array( $this, 'render_offered_rates_page' ),  // Callback function.
			'dashicons-chart-line',       // Icon.
			25                            // Position.
		);
	}

	/**
	 * Render the offered rates management page.
	 *
	 * This function outputs the HTML for the offered rates management page,
	 * allowing users to view and update rates for products.
	 */
	public function render_offered_rates_page() {
		// Verify capability.
		if ( ! current_user_can( 'manage_offered_rates' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You do not have sufficient permissions to access this page.' );
		}

		error_log( print_r( $_POST, true ) );

		// Process form submission.
		if ( isset( $_POST['update_offered_rates'] ) && check_admin_referer( 'update_offered_rates', 'offered_rates_nonce' ) ) {
			// Loop through submitted products.
			if ( isset( $_POST['products'] ) && is_array( $_POST['products'] ) ) {
				$products = wp_unslash( $_POST['products'] );
				foreach ( $products as $product_id => $data ) {
					$rate = isset( $data['rate'] ) ? sanitize_text_field( $data['rate'] ) : '';
					$apr  = isset( $data['apr'] ) ? sanitize_text_field( $data['apr'] ) : '';

					// Get existing meta.
					$meta = get_post_meta( $product_id, 'product_attributes_data', true );
					if ( ! is_array( $meta ) ) {
						$meta = array();
					}
					// Ensure that there is at least one row.
					if ( ! isset( $meta['rows'] ) || ! is_array( $meta['rows'] ) || empty( $meta['rows'] ) ) {
						$meta['rows'] = array( array() );
					}
					// Store a copy of old data for comparison.
					$old_data = $meta;
					// Update the first row with the rate and APR values.
					$meta['rows'][0]['5218'] = $rate;
					$meta['rows'][0]['5239'] = $apr;
					update_post_meta( $product_id, 'product_attributes_data', $meta );

					// Compare old and new data.
					if ( serialize( $meta ) !== serialize( $old_data ) ) {
						$to       = 'sstruemph@matchboxdesigngroup.com';
						$subject  = sprintf( 'Product Attributes Changed: %s', get_the_title( $product_id ) );
						$message  = sprintf( "Product: %s (ID: %d) has been updated.\n\nChanges:\n", get_the_title( $product_id ), $product_id );
						$message .= print_r(
							array(
								'old' => $old_data,
								'new' => $meta,
							),
							true
						);
						wp_mail( $to, $subject, $message );
					}
				}
			}
			echo '<div class="updated"><p>Rates updated successfully.</p></div>';
		}

		// Query products that have a meta value containing the keys for rate (5218) or apr (5239).
		$args     = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'meta_query'     => array(
				'relation' => 'OR',
				array(
					'key'     => 'product_attributes_data',
					'compare' => 'EXISTS',
				),
			),
			'posts_per_page' => -1,
		);
		$products = get_posts( $args );
		?>
		<div class="wrap">
			<h1>Manage Offered Rates</h1>
			<form method="post">
				<?php wp_nonce_field( 'update_offered_rates', 'offered_rates_nonce' ); ?>
				<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th>Product Title</th>
							<th>Rate</th>
							<th>APR</th>
							<th>Last Updated</th>
						</tr>
					</thead>
					<tbody>
						<?php
						if ( $products ) {
							foreach ( $products as $product ) {
								$test_meta = get_post_meta( $product->ID, 'product_attributes_data', true );
								error_log( print_r( $test_meta, true ) );

								$meta = get_post_meta( $product->ID, 'product_attributes_data', true );
								if ( ! is_array( $meta ) || ! isset( $meta['rows'][0] ) ) {
									continue; // Skip if no row data.
								}
								// Use the first row.
								$row = $meta['rows'][0];

								// Optionally, skip products that don't have either a rate or APR.
								if ( empty( $row['5218'] ) && empty( $row['5239'] ) ) {
									continue;
								}

								$rate         = isset( $row['5218'] ) ? $row['5218'] : '';
								$apr          = isset( $row['5239'] ) ? $row['5239'] : '';
								$last_updated = get_the_modified_date( '', $product->ID );
								?>
								<tr>
									<td><?php echo esc_html( $product->post_title ); ?></td>
									<td>
										<input type="text" name="products[<?php echo esc_attr( $product->ID ); ?>][rate]" value="<?php echo esc_attr( $rate ); ?>" />
									</td>
									<td>
										<input type="text" name="products[<?php echo esc_attr( $product->ID ); ?>][apr]" value="<?php echo esc_attr( $apr ); ?>" />
									</td>
									<td><?php echo esc_html( $last_updated ); ?></td>
								</tr>
								<?php
							}
						} else {
							echo '<tr><td colspan="5">No products found with rate/APR data.</td></tr>';
						}
						?>
					</tbody>
				</table>
				<p>
					<input type="submit" name="update_offered_rates" class="button-primary" value="Update Rates" />
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * Add meta boxes to the product edit screen.
	 */
	public function add_meta_boxes() {
		add_meta_box(
			'mbc_product_attributes',
			'Product Attributes',
			array( $this, 'render_meta_box' ),
			'product',
			'normal',
			'high'
		);
	}

	/**
	 * Render the meta box.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_meta_box( $post ) {
		// Add nonce for security.
		wp_nonce_field( 'mbc_product_attributes', 'mbc_product_attributes_nonce' );

		// Get product types.
		$product_types = get_the_terms( $post->ID, 'product-type' );
		error_log( 'Product Types for post ' . $post->ID . ': ' . print_r( $product_types, true ) );

		if ( empty( $product_types ) || is_wp_error( $product_types ) ) {
			echo '<p>Please select a product type to see available attributes.</p>';
			return;
		}

		// Get selected attributes.
		$attribute_ids = array();
		foreach ( $product_types as $type ) {
			error_log( 'Processing product type: ' . $type->term_id );
			$selected = get_field( 'choose_attributes', 'product-type_' . $type->term_id );
			error_log( 'Selected attributes for type ' . $type->term_id . ': ' . print_r( $selected, true ) );

			if ( is_array( $selected ) ) {
				foreach ( $selected as $attr ) {
					// Since return_format is 'object', we should always get an object.
					if ( is_object( $attr ) && isset( $attr->ID ) ) {
						$attribute_ids[] = $attr->ID;
					}
				}
			} elseif ( is_object( $selected ) && isset( $selected->ID ) ) {
				// Handle single selection.
				$attribute_ids[] = $selected->ID;
			}
		}
		$attribute_ids = array_unique( $attribute_ids );
		error_log( 'Final attribute IDs: ' . print_r( $attribute_ids, true ) );

		if ( empty( $attribute_ids ) ) {
			echo '<p>No attributes selected for this product type.</p>';
			return;
		}

		// Get current values.
		$data = get_post_meta( $post->ID, 'product_attributes_data', true );
		error_log( 'Product ' . $post->ID . ' data before: ' . print_r( $data, true ) );

		if ( ! is_array( $data ) || ! isset( $data['rows'] ) || empty( $data['rows'] ) ) {
			$data = array(
				'rows'            => array( array() ),
				'enable_repeater' => false,
			);
			error_log( 'Initializing new data structure: ' . print_r( $data, true ) );
		}

		// Output fields.
		echo '<div class="mbc-product-attributes">';

		// Add repeater toggle.
		echo '<div class="mbc-repeater-toggle">';
		echo '<label><input type="checkbox" name="enable_repeater" value="1" ' . checked( ! empty( $data['enable_repeater'] ), true, false ) . '> Enable Multiple Rows</label>';
		echo '</div>';

		echo '<div class="mbc-attributes-rows">';

		foreach ( $data['rows'] as $row_index => $row_data ) {
			error_log( 'Processing row ' . $row_index . ': ' . print_r( $row_data, true ) );
			echo '<div class="mbc-attribute-row">';
			if ( $row_index > 0 ) {
				echo '<div class="mbc-row-header">';
				echo '<h4>Row ' . esc_html( $row_index + 1 ) . '</h4>';
				echo '<button type="button" class="button remove-row">Remove Row</button>';
				echo '</div>';
			}

			foreach ( $attribute_ids as $attr_id ) {
				$attr_post = get_post( $attr_id );
				if ( ! $attr_post ) {
					continue;
				}

				$data_type = get_field( 'data_type', $attr_id );
				error_log( 'Attribute ' . $attr_post->post_title . ' (ID: ' . $attr_id . ') data type: ' . print_r( $data_type, true ) );

				$value = isset( $row_data[ $attr_id ] ) ? $row_data[ $attr_id ] : '';
				error_log( 'Current value for ' . $attr_post->post_title . ': ' . print_r( $value, true ) );

				echo '<div class="mbc-attribute-field">';
				echo '<label for="product_attributes[' . esc_attr( $row_index ) . '][' . esc_attr( $attr_id ) . ']">' . esc_html( $attr_post->post_title ) . '</label>';

				switch ( $data_type ) {
					case 'button':
						$button_text = isset( $value['text'] ) ? $value['text'] : '';
						$button_url  = isset( $value['url'] ) ? $value['url'] : '';
						$new_window  = isset( $value['newWindow'] ) ? $value['newWindow'] : false;

						echo '<div class="button-fields">';
						echo '<input type="text" name="product_attributes[' . esc_attr( $row_index ) . '][' . esc_attr( $attr_id ) . '][text]" value="' . esc_attr( $button_text ) . '" placeholder="Button Text" required>';
						echo '<input type="url" name="product_attributes[' . esc_attr( $row_index ) . '][' . esc_attr( $attr_id ) . '][url]" value="' . esc_attr( $button_url ) . '" placeholder="Button URL" required>';
						echo '<label><input type="checkbox" name="product_attributes[' . esc_attr( $row_index ) . '][' . esc_attr( $attr_id ) . '][newWindow]" value="1" ' . checked( $new_window, true, false ) . '> Open in new window</label>';
						echo '</div>';
						break;

					default: // Default to text field.
						echo '<input type="text" name="product_attributes[' . esc_attr( $row_index ) . '][' . esc_attr( $attr_id ) . ']" value="' . esc_attr( $value ) . '">';
				}

				echo '</div>';
			}
			echo '</div>';
		}
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Save meta box data.
	 *
	 * @param int $post_id The post ID.
	 */
	public function save_meta_box_data( $post_id ) {
		// Check if our nonce is set.
		if ( ! isset( $_POST['mbc_product_attributes_nonce'] ) ) {
			return;
		}

		// Verify that the nonce is valid.
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mbc_product_attributes_nonce'] ) ), 'mbc_product_attributes' ) ) {
			return;
		}

		// If this is an autosave, our form has not been submitted, so we don't want to do anything.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Check the user's permissions.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Get product types.
		$product_types = get_the_terms( $post_id, 'product-type' );
		if ( empty( $product_types ) || is_wp_error( $product_types ) ) {
			return;
		}

		// Get selected attributes.
		$attribute_ids = array();
		foreach ( $product_types as $type ) {
			$selected = get_field( 'choose_attributes', 'product-type_' . $type->term_id );
			if ( is_array( $selected ) ) {
				foreach ( $selected as $attr ) {
					// Since return_format is 'object', we should always get an object.
					if ( is_object( $attr ) && isset( $attr->ID ) ) {
						$attribute_ids[] = $attr->ID;
					}
				}
			} elseif ( is_object( $selected ) && isset( $selected->ID ) ) {
				// Handle single selection.
				$attribute_ids[] = $selected->ID;
			}
		}
		$attribute_ids = array_unique( $attribute_ids );

		if ( empty( $attribute_ids ) ) {
			return;
		}

		// Prepare data structure.
		$data = array(
			'rows'            => array(),
			'enable_repeater' => isset( $_POST['enable_repeater'] ),
		);
		error_log( 'Saving data for product ' . $post_id . ': ' . print_r( $data, true ) );

		// Get the submitted attributes data.
		if ( isset( $_POST['product_attributes'] ) && is_array( $_POST['product_attributes'] ) ) {
			$product_attributes = array_map( 'sanitize_text_field', wp_unslash( $_POST['product_attributes'] ) );
			foreach ( $product_attributes as $row_index => $row_data ) {
				$row = array();
				foreach ( $attribute_ids as $attr_id ) {
					if ( isset( $row_data[ $attr_id ] ) ) {
						$data_type = get_field( 'data_type', $attr_id );
						if ( 'button' === $data_type ) {
							$row[ $attr_id ] = array(
								'text'      => isset( $row_data[ $attr_id ]['text'] ) ? sanitize_text_field( $row_data[ $attr_id ]['text'] ) : '',
								'url'       => isset( $row_data[ $attr_id ]['url'] ) ? esc_url_raw( $row_data[ $attr_id ]['url'] ) : '',
								'newWindow' => isset( $row_data[ $attr_id ]['newWindow'] ),
							);
						} else {
							$row[ $attr_id ] = sanitize_text_field( $row_data[ $attr_id ] );
						}
					}
				}
				$data['rows'][] = $row;
			}
		}

		// If no rows were added, add an empty row.
		if ( empty( $data['rows'] ) ) {
			$data['rows'][] = array();
		}

		error_log( 'Final data to save: ' . print_r( $data, true ) );

		// Update the meta field.
		update_post_meta( $post_id, 'product_attributes_data', $data );
	}
}

// Initialize the class.
MBC_Product_Meta::get_instance();
