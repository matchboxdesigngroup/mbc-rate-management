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
		add_action( 'init', array( $this, 'add_manage_rates_to_admin' ) );
		add_action( 'init', array( $this, 'create_rates_editor_role' ) );
		add_action( 'init', array( $this, 'update_existing_roles' ) );
		add_action( 'admin_menu', array( $this, 'add_rates_menu_page' ) );
		add_action( 'admin_menu', array( $this, 'add_settings_submenu_page' ) );
	}

	/**
	 * Add the manage_rates capability to the administrator role.
	 */
	public function add_manage_rates_to_admin() {
		$role = get_role( 'administrator' );
		if ( $role && ! $role->has_cap( 'manage_rates' ) ) {
			$role->add_cap( 'manage_rates' );
		}
	}

	/**
	 * Create a custom user role for managing rates.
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
					'read'          => true,
					// This capability will be used to grant access to the rates page.
					'manage_rates'  => true,
					// Optionally, if you want Rates Editors to edit products but with limited permissions.
					'edit_posts'    => false,
					'edit_products' => true,
					// Add additional capabilities as needed.
				)
			);
		}
	}

	/**
	 * Update existing roles to use new capability names.
	 */
	public function update_existing_roles() {
		// Update administrator role.
		$admin_role = get_role( 'administrator' );
		if ( $admin_role ) {
			if ( $admin_role->has_cap( 'manage_offered_rates' ) ) {
				$admin_role->remove_cap( 'manage_offered_rates' );
				$admin_role->add_cap( 'manage_rates' );
			}
		}

		// Update rates_editor role.
		$rates_editor = get_role( 'rates_editor' );
		if ( $rates_editor ) {
			if ( $rates_editor->has_cap( 'manage_offered_rates' ) ) {
				$rates_editor->remove_cap( 'manage_offered_rates' );
				$rates_editor->add_cap( 'manage_rates' );
			}
		}
	}

	/**
	 * Add the rates menu page to the admin menu.
	 */
	public function add_rates_menu_page() {
		add_menu_page(
			'Manage Rates',               // Page title.
			'Rates',                      // Menu title.
			'manage_rates',               // Capability required.
			'rates',                      // Menu slug.
			array( $this, 'render_rates_page' ), // Callback function.
			'dashicons-chart-line',       // Icon (placeholder, will be overridden with CSS).
			25                            // Position (right after Products).
		);
	}

	/**
	 * Add the settings submenu page to the admin menu.
	 */
	public function add_settings_submenu_page() {
		add_submenu_page(
			'edit.php?post_type=product',  // Parent slug for Products.
			'Settings',                    // Page title.
			'Settings',                    // Menu title.
			'manage_options',              // Capability.
			'mbc-product-table-settings',  // Menu slug.
			array( $this, 'render_settings_page' ) // Callback.
		);
	}

	/**
	 * Get all product attributes that are marked as managed rates.
	 *
	 * @return array Map of attribute ID => attribute title.
	 */
	private function get_managed_attribute_ids() {
		$managed_attributes = get_posts(
			array(
				'post_type'      => 'product-attribute',
				'posts_per_page' => -1,
				'meta_query'     => array(
					array(
						'key'     => 'managed_rate',
						'value'   => '1',
						'compare' => '=',
					),
				),
			)
		);

		$managed_attribute_ids = array();
		foreach ( $managed_attributes as $attr ) {
			$managed_attribute_ids[ $attr->ID ] = $attr->post_title;
		}

		return $managed_attribute_ids;
	}

	/**
	 * Render the rates management page.
	 *
	 * This function outputs the HTML for the rates management page,
	 * allowing users to view and update rates for products.
	 */
	public function render_rates_page() {
		// Verify capability.
		if ( ! current_user_can( 'manage_rates' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You do not have sufficient permissions to access this page.' );
		}

		$managed_attribute_ids = $this->get_managed_attribute_ids();

		// Process form submission.
		if ( isset( $_POST['update_rates'] ) && check_admin_referer( 'update_rates', 'rates_nonce' ) ) {
			// Loop through submitted products.
			if ( isset( $_POST['products'] ) && is_array( $_POST['products'] ) ) {
				$products = wp_unslash( $_POST['products'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				foreach ( $products as $product_id => $data ) {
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
					// Merge submitted managed rate fields with existing meta.
					foreach ( $managed_attribute_ids as $attr_id => $attr_title ) {
						if ( isset( $data[ $attr_id ] ) ) {
							$meta['rows'][0][ $attr_id ] = sanitize_text_field( $data[ $attr_id ] );
						}
						// If not set, leave the existing value untouched.
					}
					update_post_meta( $product_id, 'product_attributes_data', $meta );

					// Compare old and new data.
					if ( serialize( $meta ) !== serialize( $old_data ) ) {
						$user           = wp_get_current_user();
						$user_email     = $user && $user->exists() ? $user->user_email : 'Unknown';
						$dt             = new DateTime( 'now', new DateTimeZone( 'America/Chicago' ) );
						$date_formatted = $dt->format( 'F j, Y' );
						$time_formatted = $dt->format( 'g:i a' );
						$product_title  = html_entity_decode( get_the_title( $product_id ), ENT_QUOTES | ENT_HTML5 );
						$message        = "Change Notification\n\n";
						$message       .= "Product: {$product_title}\n";
						$message       .= "Date Modified: {$date_formatted} at {$time_formatted} (Central Time)\n";
						$message       .= "Updated by: {$user_email}\n\n";
						$message       .= "Rates:\n";
						foreach ( $managed_attribute_ids as $attr_id => $attr_title ) {
							$old_val  = isset( $old_data['rows'][0][ $attr_id ] ) ? $old_data['rows'][0][ $attr_id ] : '';
							$new_val  = isset( $meta['rows'][0][ $attr_id ] ) ? $meta['rows'][0][ $attr_id ] : '';
							$changed  = ( $old_val !== $new_val ) ? 'Changed' : 'No change';
							$message .= "- {$attr_title}: Old: {$old_val} → New: {$new_val} [{$changed}]\n";
						}
						$to   = get_option( 'mbc_to_emails', '' );
						$from = get_option( 'mbc_from_email', '' );
						if ( empty( $to ) || empty( $from ) ) {
							echo '<div class="error"><p>Error: "To" and/or "From" email address is not set in Product Table Settings.</p></div>';
						} else {
							$headers       = array( 'From: ' . $from );
							$subject       = 'Product Rate Changed: ' . html_entity_decode( get_the_title( $product_id ), ENT_QUOTES | ENT_HTML5 );
							$product_types = get_the_terms( $product_id, 'product-type' );
							$type_name     = $product_types && ! is_wp_error( $product_types ) ? $product_types[0]->name : 'Unknown Type';
							wp_mail( $to, $subject, $message, $headers );
						}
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

		// Group products by product type, but only include products with managed rate values.
		$grouped_products = array();
		foreach ( $products as $product ) {
			$meta = get_post_meta( $product->ID, 'product_attributes_data', true );
			if ( ! is_array( $meta ) || ! isset( $meta['rows'][0] ) ) {
				continue; // Skip if no row data.
			}
			$row = $meta['rows'][0];

			// Check if this product has at least one managed rate field (regardless of value).
			$has_managed_field = false;
			foreach ( $managed_attribute_ids as $attr_id => $attr_title ) {
				if ( array_key_exists( $attr_id, $row ) ) {
					$has_managed_field = true;
					break;
				}
			}
			if ( ! $has_managed_field ) {
				continue; // Skip products with no managed rate fields.
			}

			$product_types = get_the_terms( $product->ID, 'product-type' );
			if ( $product_types && ! is_wp_error( $product_types ) ) {
				foreach ( $product_types as $type ) {
					if ( ! isset( $grouped_products[ $type->term_id ] ) ) {
						$grouped_products[ $type->term_id ] = array(
							'name'     => $type->name,
							'products' => array(),
						);
					}
					// Prevent duplicate products in the same type.
					if ( ! in_array( $product, $grouped_products[ $type->term_id ]['products'], true ) ) {
						$grouped_products[ $type->term_id ]['products'][] = $product;
					}
				}
			}
		}

		// Remove any product types with no products.
		foreach ( $grouped_products as $type_id => $type_data ) {
			if ( empty( $type_data['products'] ) ) {
				unset( $grouped_products[ $type_id ] );
			}
		}

		// Sort product types by name.
		uasort(
			$grouped_products,
			function ( $a, $b ) {
				return strcmp( $a['name'], $b['name'] );
			}
		);

		// Sort products within each type by numeric values in title.
		foreach ( $grouped_products as $type_id => &$type_data ) {
			usort(
				$type_data['products'],
				function ( $a, $b ) {
					// Extract numbers from titles.
					preg_match( '/^\d+/', $a->post_title, $matches_a );
					preg_match( '/^\d+/', $b->post_title, $matches_b );

					$a_num = isset( $matches_a[0] ) ? intval( $matches_a[0] ) : 0;
					$b_num = isset( $matches_b[0] ) ? intval( $matches_b[0] ) : 0;

					// If both titles start with numbers, compare numerically.
					if ( ! empty( $matches_a[0] ) && ! empty( $matches_b[0] ) ) {
						return $a_num - $b_num;
					}

					// Otherwise, compare alphabetically.
					return strcmp( $a->post_title, $b->post_title );
				}
			);
		}
		// Break the reference so later loops over $type_data don't overwrite the last group.
		unset( $type_data );

		// Products missing values are left out of rate tables on the site; warn about each one.
		$hidden_products = array();
		$hidden_ids      = array();
		foreach ( $grouped_products as $type_id => $type_data ) {
			foreach ( $type_data['products'] as $product ) {
				$missing = mbc_get_missing_columns( mbc_get_product_rows( $product->ID ), $type_id );
				if ( $missing ) {
					$hidden_products[ $type_id ][ $product->ID ] = $missing;
					$hidden_ids[ $product->ID ]                  = true;
				}
			}
		}
		$hidden_count = count( $hidden_ids );
		?>
		<div class="wrap">
			<h1>Manage Rates</h1>
			<style>
				.mbc-hidden-warning { margin: 4px 0 0; color: #b32d2e; font-size: 12px; }
				.mbc-hidden-warning .dashicons { font-size: 16px; width: 16px; height: 16px; vertical-align: text-bottom; }
			</style>
			<?php if ( $hidden_count ) : ?>
				<div class="notice notice-warning inline">
					<p>
						<strong>
							<?php
							/* translators: %d: number of products. */
							echo esc_html( sprintf( _n( '%d product is hidden from rate tables on the site', '%d products are hidden from rate tables on the site', $hidden_count, 'mbc-product-table' ), $hidden_count ) );
							?>
						</strong>
						<?php esc_html_e( 'because values are missing. Each one is marked below.', 'mbc-product-table' ); ?>
					</p>
				</div>
			<?php endif; ?>
			<form method="post">
				<?php wp_nonce_field( 'update_rates', 'rates_nonce' ); ?>

				<?php foreach ( $grouped_products as $type_id => $type_data ) : ?>
					<div class="product-type-section">
						<h2><?php echo esc_html( $type_data['name'] ); ?></h2>
						<table class="wp-list-table widefat fixed striped">
							<thead>
								<tr>
									<th>Product Title</th>
									<?php foreach ( $managed_attribute_ids as $attr_id => $attr_title ) : ?>
										<th><?php echo esc_html( $attr_title ); ?></th>
									<?php endforeach; ?>
									<th>Last Updated</th>
								</tr>
							</thead>
							<tbody>
								<?php
								foreach ( $type_data['products'] as $product ) :
									$meta = get_post_meta( $product->ID, 'product_attributes_data', true );
									if ( ! is_array( $meta ) || ! isset( $meta['rows'][0] ) ) {
										continue; // Skip if no row data.
									}
									// Use the first row.
									$row = $meta['rows'][0];

									// Skip products that don't have any managed rate values.
									$has_managed_field = false;
									foreach ( $managed_attribute_ids as $attr_id => $attr_title ) {
										if ( array_key_exists( $attr_id, $row ) ) {
											$has_managed_field = true;
											break;
										}
									}
									if ( ! $has_managed_field ) {
										continue;
									}

									$last_updated = get_the_modified_date( '', $product->ID );
									?>
									<tr>
										<td>
											<?php echo esc_html( $product->post_title ); ?>
											<?php if ( isset( $hidden_products[ $type_id ][ $product->ID ] ) ) : ?>
												<p class="mbc-hidden-warning">
													<span class="dashicons dashicons-warning" aria-hidden="true"></span>
													<?php echo esc_html( mbc_get_hidden_product_message( $hidden_products[ $type_id ][ $product->ID ] ) ); ?>
												</p>
											<?php endif; ?>
										</td>
										<?php
										foreach ( $managed_attribute_ids as $attr_id => $attr_title ) :
											$value = isset( $row[ $attr_id ] ) ? $row[ $attr_id ] : '';
											?>
											<td>
												<input type="text" name="products[<?php echo esc_attr( $product->ID ); ?>][<?php echo esc_attr( $attr_id ); ?>]" value="<?php echo esc_attr( $value ); ?>" />
											</td>
										<?php endforeach; ?>
										<td><?php echo esc_html( $last_updated ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endforeach; ?>

				<p>
					<input type="submit" name="update_rates" class="button-primary" value="Update Rates" />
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

		if ( empty( $product_types ) || is_wp_error( $product_types ) ) {
			echo '<p>Please select a product type to see available attributes.</p>';
			return;
		}

		// Warn when missing values keep this product out of rate tables on the site.
		$missing = mbc_get_product_missing_columns( $post->ID );
		if ( $missing ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( mbc_get_hidden_product_message( $missing ) ) . '</p></div>';
		}

		// Get the product type's attributes, in column order.
		$attribute_ids = array();
		foreach ( $product_types as $type ) {
			$attribute_ids = array_merge( $attribute_ids, mbc_get_type_attribute_ids( $type->term_id ) );
		}
		$attribute_ids = array_unique( $attribute_ids );

		if ( empty( $attribute_ids ) ) {
			echo '<p>No attributes selected for this product type.</p>';
			return;
		}

		// Get current values.
		$data = get_post_meta( $post->ID, 'product_attributes_data', true );

		if ( ! is_array( $data ) || ! isset( $data['rows'] ) || empty( $data['rows'] ) ) {
			$data = array(
				'rows'            => array( array() ),
				'enable_repeater' => false,
			);
		}

		// Output fields.
		echo '<div class="mbc-product-attributes">';

		// Add repeater toggle.
		echo '<div class="mbc-repeater-toggle">';
		echo '<label><input type="checkbox" name="enable_repeater" value="1" ' . checked( ! empty( $data['enable_repeater'] ), true, false ) . '> Enable Multiple Rows</label>';
		echo '</div>';

		echo '<div class="mbc-attributes-rows">';

		foreach ( $data['rows'] as $row_index => $row_data ) {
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

				$data_type       = get_field( 'data_type', $attr_id );
				$is_managed_rate = get_field( 'managed_rate', $attr_id );

				$value = isset( $row_data[ $attr_id ] ) ? $row_data[ $attr_id ] : '';

				echo '<div class="mbc-attribute-field">';
				echo '<label for="product_attributes[' . esc_attr( $row_index ) . '][' . esc_attr( $attr_id ) . ']">' . esc_html( $attr_post->post_title );
				if ( $is_managed_rate ) {
					echo ' <span class="managed-rate-badge">(Managed Rate)</span>';
				}
				echo '</label>';

				switch ( $data_type ) {
					case 'button':
						$button_text = isset( $value['text'] ) ? $value['text'] : '';
						$button_url  = isset( $value['url'] ) ? $value['url'] : '';
						$new_window  = isset( $value['newWindow'] ) ? $value['newWindow'] : false;

						echo '<div class="button-fields">';
						echo '<input type="text" name="product_attributes_data[rows][' . esc_attr( $row_index ) . '][' . esc_attr( $attr_id ) . '][text]" value="' . esc_attr( $button_text ) . '" placeholder="Button Text">';
						echo '<input type="url" name="product_attributes_data[rows][' . esc_attr( $row_index ) . '][' . esc_attr( $attr_id ) . '][url]" value="' . esc_attr( $button_url ) . '" placeholder="Button URL">';
						echo '<label><input type="checkbox" name="product_attributes_data[rows][' . esc_attr( $row_index ) . '][' . esc_attr( $attr_id ) . '][newWindow]" value="1" ' . checked( $new_window, true, false ) . '> Open in new window</label>';
						echo '</div>';
						break;

					default: // Default to text field.
						echo '<input type="text" name="product_attributes_data[rows][' . esc_attr( $row_index ) . '][' . esc_attr( $attr_id ) . ']" value="' . esc_attr( $value ) . '">';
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

		// Get the product type's attributes, in column order.
		$attribute_ids = array();
		foreach ( $product_types as $type ) {
			$attribute_ids = array_merge( $attribute_ids, mbc_get_type_attribute_ids( $type->term_id ) );
		}
		$attribute_ids = array_unique( $attribute_ids );

		if ( empty( $attribute_ids ) ) {
			return;
		}

		// Fetch the existing meta.
		$existing_meta = get_post_meta( $post_id, 'product_attributes_data', true );
		if ( ! is_array( $existing_meta ) ) {
			$existing_meta = array();
		}
		if ( ! isset( $existing_meta['rows'] ) || ! is_array( $existing_meta['rows'] ) || empty( $existing_meta['rows'] ) ) {
			$existing_meta['rows'] = array( array() );
		}

		// Prepare data structure.
		$data = array(
			'rows'            => array(),
			'enable_repeater' => isset( $_POST['enable_repeater'] ),
		);

		// Get the submitted attributes data.
		if ( isset( $_POST['product_attributes_data'] ) && is_array( $_POST['product_attributes_data'] ) && isset( $_POST['product_attributes_data']['rows'] ) ) {
			$product_attributes = wp_unslash( $_POST['product_attributes_data']['rows'] );

			foreach ( $product_attributes as $row_index => $row_data ) {
				// Start with the existing row data if it exists, otherwise empty array.
				$existing_row = isset( $existing_meta['rows'][ $row_index ] ) ? $existing_meta['rows'][ $row_index ] : array();
				$row          = $existing_row;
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
					// If not set, leave the existing value untouched.
				}
				if ( ! empty( $row ) ) {
					$data['rows'][ $row_index ] = $row;
				}
			}
		}

		// If no rows were added, add an empty row.
		if ( empty( $data['rows'] ) ) {
			$data['rows'][] = array();
		}

		// Store a copy of old data for comparison.
		$old_data = get_post_meta( $post_id, 'product_attributes_data', true );

		// Update the meta field.
		update_post_meta( $post_id, 'product_attributes_data', $data );

		// Compare old and new data.
		if ( serialize( $data ) !== serialize( $old_data ) ) {
			$user           = wp_get_current_user();
			$user_email     = $user && $user->exists() ? $user->user_email : 'Unknown';
			$dt             = new DateTime( 'now', new DateTimeZone( 'America/Chicago' ) );
			$date_formatted = $dt->format( 'F j, Y' );
			$time_formatted = $dt->format( 'g:i a' );
			$product_title  = html_entity_decode( get_the_title( $post_id ), ENT_QUOTES | ENT_HTML5 );
			$message        = "Change Notification\n\n";
			$message       .= "Product: {$product_title}\n";
			$message       .= "Date Modified: {$date_formatted} at {$time_formatted} (Central Time)\n";
			$message       .= "Updated by: {$user_email}\n\n";
			$message       .= "Rates:\n";
			foreach ( $this->get_managed_attribute_ids() as $attr_id => $attr_title ) {
				$old_val  = isset( $old_data['rows'][0][ $attr_id ] ) ? $old_data['rows'][0][ $attr_id ] : '';
				$new_val  = isset( $data['rows'][0][ $attr_id ] ) ? $data['rows'][0][ $attr_id ] : '';
				$changed  = ( $old_val !== $new_val ) ? 'Changed' : 'No change';
				$message .= "- {$attr_title}: Old: {$old_val} → New: {$new_val} [{$changed}]\n";
			}
			$to   = get_option( 'mbc_to_emails', '' );
			$from = $this->get_from_email_address();
			if ( ! empty( $to ) && ! empty( $from ) ) {
				$headers       = array( 'From: ' . $from );
				$subject       = 'Product Rate Changed: ' . html_entity_decode( get_the_title( $post_id ), ENT_QUOTES | ENT_HTML5 );
				$product_types = get_the_terms( $post_id, 'product-type' );
				$type_name     = $product_types && ! is_wp_error( $product_types ) ? $product_types[0]->name : 'Unknown Type';
				wp_mail( $to, $subject, $message, $headers );
			}
		}
	}

	/**
	 * Render the settings page.
	 */
	public function render_settings_page() {
		// Get current tab.
		$current_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'general';

		// Handle form submission.
		if ( isset( $_POST['mbc_product_table_settings_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mbc_product_table_settings_nonce'] ) ), 'mbc_product_table_settings' ) ) {
			$this->save_settings( $current_tab );
		}

		// Get settings for current tab.
		$settings = $this->get_settings_for_tab( $current_tab );

		// Add custom CSS for WooCommerce-style settings.
		$this->add_settings_styles();
		?>
		<div class="wrap mbc-settings">
			<div class="mbc-settings-header">
				<h1>Product Table Settings</h1>
				
				<nav class="mbc-nav-tab-wrapper">
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=product&page=mbc-product-table-settings&tab=general' ) ); ?>" class="mbc-nav-tab <?php echo ( 'general' === $current_tab ) ? 'mbc-nav-tab-active' : ''; ?>">
						<?php esc_html_e( 'General', 'mbc-product-table' ); ?>
					</a>
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=product&page=mbc-product-table-settings&tab=email' ) ); ?>" class="mbc-nav-tab <?php echo ( 'email' === $current_tab ) ? 'mbc-nav-tab-active' : ''; ?>">
						<?php esc_html_e( 'Email Notifications', 'mbc-product-table' ); ?>
					</a>
				</nav>
			</div>

			<form method="post">
				<?php wp_nonce_field( 'mbc_product_table_settings', 'mbc_product_table_settings_nonce' ); ?>
				
				<?php if ( 'general' === $current_tab ) : ?>
					<?php $this->render_general_tab( $settings ); ?>
				<?php elseif ( 'email' === $current_tab ) : ?>
					<?php $this->render_email_tab( $settings ); ?>
				<?php endif; ?>

				<p class="mbc-submit"><input type="submit" class="button-primary" value="Save Changes" /></p>
			</form>
		</div>
		<?php
	}

	/**
	 * Save settings for the current tab.
	 *
	 * @param string $tab The current tab.
	 */
	private function save_settings( $tab ) {
		// Verify nonce for security.
		if ( ! isset( $_POST['mbc_product_table_settings_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mbc_product_table_settings_nonce'] ) ), 'mbc_product_table_settings' ) ) {
			return;
		}

		if ( 'general' === $tab ) {
			// Save general settings here when we add them.
			echo '<div class="updated"><p>General settings saved.</p></div>';
		} elseif ( 'email' === $tab ) {
			$from_email = isset( $_POST['mbc_from_email'] ) ? sanitize_email( wp_unslash( $_POST['mbc_from_email'] ) ) : '';
			$to_emails  = isset( $_POST['mbc_to_emails'] ) ? sanitize_text_field( wp_unslash( $_POST['mbc_to_emails'] ) ) : '';
			update_option( 'mbc_from_email', $from_email );
			update_option( 'mbc_to_emails', $to_emails );
			echo '<div class="updated"><p>Email notification settings saved.</p></div>';
		}
	}

	/**
	 * Get settings for the current tab.
	 *
	 * @param string $tab The current tab.
	 * @return array Settings for the tab.
	 */
	private function get_settings_for_tab( $tab ) {
		if ( 'general' === $tab ) {
			return array(
				// Add general settings here when we add them.
			);
		} elseif ( 'email' === $tab ) {
			// Check if Mailgun is active and get its from address.
			$mailgun_from_email = '';
			$mailgun_active     = false;
			if ( class_exists( 'Mailgun' ) ) {
				$mailgun_instance   = Mailgun::getInstance();
				$mailgun_from_email = $mailgun_instance->get_option( 'from-address', null, '' );
				if ( ! empty( $mailgun_from_email ) ) {
					$mailgun_active = true;
				}
			}

			return array(
				'from_email'         => get_option( 'mbc_from_email', 'noreply@yourdomain.com' ),
				'to_emails'          => get_option( 'mbc_to_emails', 'sstruemph@matchboxdesigngroup.com' ),
				'mailgun_active'     => $mailgun_active,
				'mailgun_from_email' => $mailgun_from_email,
			);
		}

		return array();
	}

	/**
	 * Render the general tab.
	 *
	 * @param array $settings Settings for the tab.
	 */
	private function render_general_tab( $settings ) {
		?>
		<div class="mbc-settings">
			<div class="mbc-notice mbc-notice-info">
				<p><strong>General Settings</strong></p>
				<p>Configure general settings for the Product Table plugin.</p>
			</div>

			<div class="mbc-settings-panel">
				<div class="mbc-settings-panel__header">
					<h2 class="mbc-settings-panel__title">Plugin Information</h2>
				</div>
				<div class="mbc-settings-panel__content">
					<div class="mbc-settings-panel__field">
						<div class="mbc-settings-panel__description">
							<p><strong>Product Table Plugin</strong></p>
							<p>This plugin manages product data and provides tools for displaying product information in tables and other formats.</p>
						</div>
					</div>
					<div class="mbc-settings-panel__field">
						<h3>Features</h3>
						<ul class="mbc-settings-panel__list">
							<li>Custom product post type with attributes</li>
							<li>Product table display blocks</li>
							<li>Rate change notifications</li>
							<li>Product archiving system</li>
							<li>Custom admin columns and filters</li>
						</ul>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the email notifications tab.
	 *
	 * @param array $settings Settings for the tab.
	 */
	private function render_email_tab( $settings ) {
		?>
		<div class="mbc-settings">
			<div class="mbc-notice mbc-notice-info">
				<p><strong>Email Notifications</strong></p>
				<p>Configure email notifications for product rate changes. The system automatically detects your email configuration and uses the most appropriate settings.</p>
			</div>

			<div class="mbc-settings-panel">
				<div class="mbc-settings-panel__header">
					<h2 class="mbc-settings-panel__title">Email Configuration</h2>
				</div>
				<div class="mbc-settings-panel__content">
					<div class="mbc-settings-panel__field">
						<label for="mbc_from_email" class="mbc-settings-panel__label">From Email Address</label>
						<div class="mbc-settings-panel__input">
							<?php if ( $settings['mailgun_active'] ) : ?>
								<div class="mbc-notice mbc-notice-success">
									<p>
										<strong>✅ Mailgun Integration Active</strong><br>
										Using Mailgun's configured "From Address": <code><?php echo esc_html( $settings['mailgun_from_email'] ); ?></code>
									</p>
								</div>
								<p class="mbc-settings-panel__description">
									<strong>How it works:</strong> The system detected your Mailgun plugin and is automatically using your Mailgun "From Address" setting. 
									This ensures emails are sent from your verified domain and have better deliverability.
								</p>
								<p class="mbc-settings-panel__description">
									<strong>To change this:</strong> Update your Mailgun "From Address" in your Mailgun plugin settings, not here.
								</p>
								<input type="hidden" name="mbc_from_email" value="<?php echo esc_attr( $settings['mailgun_from_email'] ); ?>" />
							<?php else : ?>
								<div class="mbc-notice mbc-notice-warning">
									<p>
										<strong>⚠️ Manual Email Configuration</strong><br>
										No Mailgun plugin detected. You'll need to configure the from email address manually.
									</p>
								</div>
								<input type="email" id="mbc_from_email" name="mbc_from_email" value="<?php echo esc_attr( $settings['from_email'] ); ?>" class="mbc-settings-panel__input-field" required />
								<p class="mbc-settings-panel__description">
									<strong>Recommendation:</strong> Use an email address from your domain (e.g., noreply@yourdomain.com) for better deliverability.
								</p>
								<p class="mbc-settings-panel__description">
									<strong>Note:</strong> If you have Mailgun installed, the system will automatically use your Mailgun "From Address" instead of this setting.
								</p>
							<?php endif; ?>
						</div>
					</div>

					<div class="mbc-settings-panel__field">
						<label for="mbc_to_emails" class="mbc-settings-panel__label">Notification Recipients</label>
						<div class="mbc-settings-panel__input">
							<input type="text" id="mbc_to_emails" name="mbc_to_emails" value="<?php echo esc_attr( $settings['to_emails'] ); ?>" class="mbc-settings-panel__input-field" placeholder="email1@example.com, email2@example.com" required />
							<p class="mbc-settings-panel__description">
								<strong>Who receives notifications:</strong> Enter the email address(es) that should be notified when product rates change. 
								Multiple email addresses can be separated by commas.
							</p>
							<p class="mbc-settings-panel__description">
								<strong>Example:</strong> <code>manager@company.com, admin@company.com</code>
							</p>
						</div>
					</div>
				</div>
			</div>

			<div class="mbc-settings-panel">
				<div class="mbc-settings-panel__header">
					<h2 class="mbc-settings-panel__title">How It Works</h2>
				</div>
				<div class="mbc-settings-panel__content">
					<div class="mbc-settings-panel__field">
						<h3>Rate Change Detection</h3>
						<p>When someone edits a product and changes any attribute marked as a "Managed Rate", the system will:</p>
						<ol class="mbc-settings-panel__list">
							<li>Compare the old and new values for each managed rate attribute</li>
							<li>Generate a detailed change report including:
								<ul class="mbc-settings-panel__list">
									<li>Product name and type</li>
									<li>Date and time of change (Central Time)</li>
									<li>User who made the change</li>
									<li>Before and after values for each changed rate</li>
								</ul>
							</li>
							<li>Send an email notification to all configured recipients</li>
						</ol>
					</div>
					
					<div class="mbc-settings-panel__field">
						<h3>Email Delivery</h3>
						<p><strong>From Address Priority:</strong></p>
						<ol class="mbc-settings-panel__list">
							<li><strong>Mailgun (if active):</strong> Uses your Mailgun "From Address" for best deliverability</li>
							<li><strong>Manual Setting:</strong> Uses the email address configured above</li>
						</ol>
						
						<p><strong>Subject Line:</strong> "Product Rate Changed: [Product Name]"</p>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Add custom CSS for WooCommerce-style settings.
	 */
	private function add_settings_styles() {
		?>
		<style>
		/* WooCommerce-style Settings */
		.mbc-settings {
			max-width: 960px;
		}

		/* Header section with white background */
		.mbc-settings-header {
			background: #fff;
			border: none;
			border-bottom: 1px solid #ebebeb;
			border-radius: 0;
			margin: -10px -20px 20px -20px;
			padding: 20px 20px 0 20px;
			box-shadow: none;
		}

		.mbc-settings-panel {
			background: #fff;
			border: 1px solid #ccd0d4;
			border-radius: 4px;
			margin-bottom: 20px;
			box-shadow: 0 1px 1px rgba(0,0,0,.04);
		}

		.mbc-settings-panel__header {
			background: #f8f9fa;
			border-bottom: 1px solid #ccd0d4;
			padding: 15px 20px;
			border-radius: 4px 4px 0 0;
		}

		.mbc-settings-panel__title {
			margin: 0;
			font-size: 16px;
			font-weight: 600;
			color: #23282d;
		}

		.mbc-settings-panel__content {
			padding: 20px;
		}

		.mbc-settings-panel__field {
			margin-bottom: 25px;
		}

		.mbc-settings-panel__field:last-child {
			margin-bottom: 0;
		}

		.mbc-settings-panel__label {
			display: block;
			font-weight: 600;
			margin-bottom: 8px;
			color: #23282d;
			font-size: 14px;
		}

		.mbc-settings-panel__input {
			margin-top: 5px;
		}

		.mbc-settings-panel__input-field {
			width: 100%;
			max-width: 400px;
			padding: 8px 12px;
			border: 1px solid #8c8f94;
			border-radius: 4px;
			font-size: 14px;
			line-height: 1.4;
		}

		.mbc-settings-panel__input-field:focus {
			border-color: #007cba;
			box-shadow: 0 0 0 1px #007cba;
			outline: 2px solid transparent;
		}

		.mbc-settings-panel__description {
			margin-top: 8px;
			color: #646970;
			font-size: 13px;
			line-height: 1.4;
		}

		.mbc-settings-panel__list {
			margin: 10px 0;
			padding-left: 20px;
		}

		.mbc-settings-panel__list li {
			margin-bottom: 5px;
			line-height: 1.4;
		}

		.mbc-settings-panel__list ul {
			margin: 5px 0 5px 20px;
		}

		/* Tab Styling - WooCommerce Style */
		.mbc-nav-tab-wrapper {
			margin-bottom: 20px;
			border-bottom: none;
		}

		.mbc-nav-tab {
			display: inline-block;
			padding: 12px 20px;
			margin-right: 0;
			text-decoration: none;
			border: none;
			background: transparent;
			color: #50575e;
			border-radius: 0;
			font-size: 14px;
			font-weight: 500;
			line-height: 1.4;
			position: relative;
		}

		.mbc-nav-tab:hover {
			background: transparent;
			color: #135e96;
		}

		.mbc-nav-tab-active {
			background: transparent;
			color: #135e96;
			font-weight: 600;
		}

		.mbc-nav-tab-active::after {
			content: '';
			position: absolute;
			bottom: 0;
			left: 20px;
			right: 20px;
			height: 3px;
			background: #135e96;
		}

		/* Notice Styling */
		.mbc-notice {
			background: #fff;
			border-left: 4px solid #00a32a;
			box-shadow: 0 1px 1px rgba(0,0,0,.04);
			margin: 5px 0 15px 0;
			padding: 12px;
			border-radius: 0 4px 4px 0;
		}

		.mbc-notice.mbc-notice-warning {
			border-left-color: #dba617;
		}

		.mbc-notice.mbc-notice-info {
			border-left-color: #72aee6;
		}

		.mbc-notice p {
			margin: 0;
			font-size: 13px;
			line-height: 1.4;
		}

		.mbc-notice strong {
			color: #23282d;
		}

		/* Code styling */
		.mbc-settings-panel__description code {
			background: #f6f7f7;
			border: 1px solid #c3c4c7;
			border-radius: 3px;
			padding: 2px 4px;
			font-size: 12px;
			font-family: Consolas, Monaco, monospace;
		}

		/* Submit button styling */
		.mbc-submit {
			margin-top: 20px;
			padding-top: 20px;
			border-top: 1px solid #c3c4c7;
		}
		</style>
		<?php
	}

	/**
	 * Get the from email address, prioritizing Mailgun if available.
	 *
	 * @return string The from email address.
	 */
	private function get_from_email_address() {
		// Check if Mailgun is active and get its from address.
		if ( class_exists( 'Mailgun' ) ) {
			$mailgun_instance   = Mailgun::getInstance();
			$mailgun_from_email = $mailgun_instance->get_option( 'from-address', null, '' );
			if ( ! empty( $mailgun_from_email ) ) {
				return $mailgun_from_email;
			}
		}

		// Fallback to our custom setting.
		return get_option( 'mbc_from_email', '' );
	}
}

// Initialize the class.
MBC_Product_Meta::get_instance();
