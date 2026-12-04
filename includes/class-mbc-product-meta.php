<?php
/**
 * Handles product meta boxes for attributes.
 *
 * @package MBC_Rate_Management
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
		add_action( 'admin_notices', array( $this, 'render_save_errors' ) );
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
	 * Render the rates management page.
	 *
	 * The page is a React app (src/admin/rates) that reads and publishes rates
	 * through the `mbc/v1/rates` REST route. See includes/rates-admin.php.
	 */
	public function render_rates_page() {
		// Verify capability.
		if ( ! current_user_can( 'manage_rates' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'mbc-rate-management' ) );
		}
		?>
		<div class="wrap mbc-rates-wrap">
			<h1><?php esc_html_e( 'Rates', 'mbc-rate-management' ); ?></h1>
			<div id="mbc-rates-app">
				<p><?php esc_html_e( 'Loading rates…', 'mbc-rate-management' ); ?></p>
				<noscript><div class="notice notice-error inline"><p><?php esc_html_e( 'The Rates page needs JavaScript.', 'mbc-rate-management' ); ?></p></div></noscript>
			</div>
		</div>
		<?php
	}

	/**
	 * Add meta boxes to the product edit screen.
	 */
	public function add_meta_boxes() {
		add_meta_box(
			'mbc_product_attributes',
			__( 'Rate details', 'mbc-rate-management' ),
			array( $this, 'render_meta_box' ),
			'product',
			'normal',
			'high'
		);

		add_meta_box(
			'mbc_rate_preview',
			__( 'Preview on site', 'mbc-rate-management' ),
			array( $this, 'render_app_slot' ),
			'product',
			'normal',
			'high'
		);

		add_meta_box(
			'mbc_shown_on',
			__( 'Shown on', 'mbc-rate-management' ),
			array( $this, 'render_app_slot' ),
			'product',
			'side',
			'default'
		);
	}

	/**
	 * Render the meta box.
	 *
	 * The fields are a React app (src/admin/product-edit) that posts the same
	 * `product_attributes_data[rows][i][attrId]` fields save_meta_box_data()
	 * reads. Fields only exist once the app has loaded, and the save skips
	 * products whose fields weren't posted, so nothing is lost without
	 * JavaScript.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_meta_box( $post ) {
		// Add nonce for security.
		wp_nonce_field( 'mbc_product_attributes', 'mbc_product_attributes_nonce' );
		?>
		<div id="mbc-rate-details-app" data-post-id="<?php echo esc_attr( $post->ID ); ?>">
			<p><?php esc_html_e( 'Loading rate details…', 'mbc-rate-management' ); ?></p>
			<noscript><p><?php esc_html_e( 'Rate details need JavaScript.', 'mbc-rate-management' ); ?></p></noscript>
		</div>
		<?php
	}

	/**
	 * Render an empty meta box the product edit app fills in.
	 *
	 * @param WP_Post $post The post object.
	 * @param array   $box  Meta box arguments.
	 */
	public function render_app_slot( $post, $box ) {
		echo '<div class="mbc-app-slot" data-slot="' . esc_attr( $box['id'] ) . '"></div>';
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

		// Only save when the Rate details fields were posted (they need JavaScript).
		if ( ! isset( $_POST['product_attributes_data']['rows'] ) || ! is_array( $_POST['product_attributes_data']['rows'] ) ) {
			return;
		}

		// The type picked in the form. ACF saves the product's terms after this
		// runs, so the saved terms can still be the previous type.
		$type_ids    = array();
		$posted_type = isset( $_POST['mbc_product_type'] ) ? absint( $_POST['mbc_product_type'] ) : 0;
		if ( $posted_type && term_exists( $posted_type, 'product-type' ) ) {
			$type_ids[] = $posted_type;
		} else {
			$product_types = get_the_terms( $post_id, 'product-type' );
			if ( empty( $product_types ) || is_wp_error( $product_types ) ) {
				return;
			}
			$type_ids = wp_list_pluck( $product_types, 'term_id' );
		}

		// Get the product type's columns, in column order.
		$columns = array();
		foreach ( $type_ids as $type_id ) {
			foreach ( mbc_get_type_columns( $type_id ) as $column ) {
				$columns[ $column['id'] ] = $column;
			}
		}

		if ( empty( $columns ) ) {
			return;
		}

		// The saved rows, indexed the same way as the rows the form loaded.
		$stored_rows = mbc_get_product_rows( $post_id );

		// Which saved tier each posted tier came from (-1 for a new tier), and
		// each managed rate as the form loaded it.
		$origins = isset( $_POST['mbc_row_origin'] ) && is_array( $_POST['mbc_row_origin'] ) ? array_map( 'intval', wp_unslash( $_POST['mbc_row_origin'] ) ) : array();
		$loaded  = isset( $_POST['mbc_loaded'] ) && is_array( $_POST['mbc_loaded'] ) ? wp_unslash( $_POST['mbc_loaded'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared, never stored.

		// Prepare data structure.
		$data = array(
			'rows'            => array(),
			'enable_repeater' => false,
		);

		// Managed rates go through the same checks as the Rates page. A rate
		// that can't be saved keeps its stored value and is reported after the
		// save.
		$errors = array();

		$product_attributes = wp_unslash( $_POST['product_attributes_data']['rows'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized per field below.
		foreach ( array_values( $product_attributes ) as $row_index => $row_data ) {
			$origin     = isset( $origins[ $row_index ] ) ? $origins[ $row_index ] : $row_index;
			$stored_row = $origin >= 0 && isset( $stored_rows[ $origin ] ) ? $stored_rows[ $origin ] : array();
			$row        = $stored_row;
			$tier_name  = $row_index > 0 ? ' ' . sprintf( /* translators: %d: tier number. */ __( '(tier %d)', 'mbc-rate-management' ), $row_index + 1 ) : '';

			foreach ( $columns as $attr_id => $column ) {
				if ( ! isset( $row_data[ $attr_id ] ) ) {
					// If not set, leave the existing value untouched.
					continue;
				}

				if ( 'button' === $column['data_type'] ) {
					$row[ $attr_id ] = array(
						'text'      => isset( $row_data[ $attr_id ]['text'] ) ? sanitize_text_field( $row_data[ $attr_id ]['text'] ) : '',
						'url'       => isset( $row_data[ $attr_id ]['url'] ) ? esc_url_raw( $row_data[ $attr_id ]['url'] ) : '',
						'newWindow' => isset( $row_data[ $attr_id ]['newWindow'] ),
					);
					continue;
				}

				$value = is_scalar( $row_data[ $attr_id ] ) ? (string) $row_data[ $attr_id ] : '';
				if ( ! $column['managed'] ) {
					$row[ $attr_id ] = sanitize_text_field( $value );
					continue;
				}

				$current = mbc_get_row_text( $stored_row, $attr_id );
				$keep    = function () use ( &$row, $attr_id, $current ) {
					if ( '' !== $current ) {
						$row[ $attr_id ] = $current;
					} else {
						unset( $row[ $attr_id ] );
					}
				};

				$was = isset( $loaded[ $row_index ][ $attr_id ] ) && is_scalar( $loaded[ $row_index ][ $attr_id ] ) ? (string) $loaded[ $row_index ][ $attr_id ] : null;
				if ( null !== $was ) {
					// Not changed in this form: keep what's stored now, which the
					// Rates page may have changed since the form loaded.
					if ( $this->same_rate( $value, $was, $column['format'] ) ) {
						$keep();
						continue;
					}

					// Changed here and elsewhere: keep the newer stored rate.
					if ( $was !== $current ) {
						$errors[] = sprintf(
							/* translators: 1: attribute name, 2: stored value, 3: entered value. */
							__( '%1$s was changed to %2$s by someone else while you were editing, so your %3$s wasn’t saved.', 'mbc-rate-management' ),
							$column['title'] . $tier_name,
							'' !== $current ? $current : __( 'empty', 'mbc-rate-management' ),
							'' !== trim( $value ) ? sanitize_text_field( $value ) : __( 'empty value', 'mbc-rate-management' )
						);
						$keep();
						continue;
					}
				}

				$formatted = mbc_format_rate_value( $value, $column['format'] );
				if ( is_wp_error( $formatted ) ) {
					$errors[] = sprintf(
						/* translators: 1: attribute name, 2: entered value, 3: kept value. */
						__( '%1$s: “%2$s” isn’t a valid rate, so %3$s was kept.', 'mbc-rate-management' ),
						$column['title'] . $tier_name,
						sanitize_text_field( $value ),
						'' !== $current ? $current : __( 'the empty value', 'mbc-rate-management' )
					);
					$keep();
					continue;
				}
				// Unchanged numbers keep their stored form ("3%" stays "3%").
				$row[ $attr_id ] = $this->same_rate( $current, $formatted, $column['format'] ) ? $current : $formatted;
			}
			$data['rows'][] = $row;
		}

		// If no rows were added, add an empty row.
		if ( empty( $data['rows'] ) ) {
			$data['rows'][] = array();
		}

		// Rows beyond the first are balance tiers.
		$data['enable_repeater'] = count( $data['rows'] ) > 1;

		// Update the meta field.
		update_post_meta( $post_id, 'product_attributes_data', $data );

		if ( $errors ) {
			set_transient( 'mbc_rate_save_errors_' . get_current_user_id(), $errors, MINUTE_IN_SECONDS * 5 );
		}

		// Only rate changes are recorded and emailed.
		$managed = array_filter(
			$columns,
			function ( $column ) {
				return $column['managed'] && 'button' !== $column['data_type'];
			}
		);
		$old_rows = $stored_rows;
		$lines    = array();
		$changed  = false;
		$count    = max( count( $old_rows ), count( $data['rows'] ) );
		for ( $i = 0; $i < $count; $i++ ) {
			foreach ( $managed as $attr_id => $column ) {
				$old_val = isset( $old_rows[ $i ] ) ? mbc_get_row_text( $old_rows[ $i ], $attr_id ) : '';
				$new_val = isset( $data['rows'][ $i ] ) ? mbc_get_row_text( $data['rows'][ $i ], $attr_id ) : '';
				if ( $old_val !== $new_val ) {
					$changed = true;
				}
				$name    = $column['title'] . ( $i > 0 ? ' (tier ' . ( $i + 1 ) . ')' : '' );
				$lines[] = "- {$name}: Old: {$old_val} → New: {$new_val} [" . ( $old_val !== $new_val ? 'Changed' : 'No change' ) . ']';
			}
		}

		if ( ! $changed ) {
			return;
		}

		// Record who changed the rates, for the Rates page.
		mbc_record_rate_change( $post_id );

		$user           = wp_get_current_user();
		$user_email     = $user && $user->exists() ? $user->user_email : 'Unknown';
		$dt             = new DateTime( 'now', mbc_get_timezone() );
		$date_formatted = $dt->format( 'F j, Y' );
		$time_formatted = $dt->format( 'g:i a' );
		$product_title  = mbc_product_title_text( get_the_title( $post_id ) );
		$message        = "Change Notification\n\n";
		$message       .= "Product: {$product_title}\n";
		$message       .= "Date Modified: {$date_formatted} at {$time_formatted} ({$dt->format( 'T' )})\n";
		$message       .= "Updated by: {$user_email}\n\n";
		$message       .= "Rates:\n";
		$message       .= implode( "\n", $lines ) . "\n";
		$to             = get_option( 'mbc_to_emails', '' );
		$from           = $this->get_from_email_address();
		if ( ! empty( $to ) && ! empty( $from ) ) {
			$headers = array( 'From: ' . $from );
			$subject = 'Product Rate Changed: ' . $product_title;
			wp_mail( $to, $subject, $message, $headers );
		}
	}

	/**
	 * Whether two rate values are the same once formatted ("4.2" and "4.20%").
	 *
	 * @param string $a      Value.
	 * @param string $b      Value.
	 * @param string $format Column format.
	 * @return bool
	 */
	private function same_rate( $a, $b, $format ) {
		if ( trim( $a ) === trim( $b ) ) {
			return true;
		}

		$a = mbc_format_rate_value( $a, $format );
		$b = mbc_format_rate_value( $b, $format );

		return ! is_wp_error( $a ) && ! is_wp_error( $b ) && $a === $b;
	}

	/**
	 * Show the rates that a product save couldn't store.
	 */
	public function render_save_errors() {
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->post_type || 'post' !== $screen->base ) {
			return;
		}

		$key    = 'mbc_rate_save_errors_' . get_current_user_id();
		$errors = get_transient( $key );
		if ( ! $errors ) {
			return;
		}
		delete_transient( $key );
		?>
		<div class="notice notice-error">
			<p><strong><?php esc_html_e( 'Some rates were not saved.', 'mbc-rate-management' ); ?></strong></p>
			<ul>
				<?php foreach ( (array) $errors as $error ) : ?>
					<li><?php echo esc_html( $error ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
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
						<?php esc_html_e( 'General', 'mbc-rate-management' ); ?>
					</a>
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=product&page=mbc-product-table-settings&tab=email' ) ); ?>" class="mbc-nav-tab <?php echo ( 'email' === $current_tab ) ? 'mbc-nav-tab-active' : ''; ?>">
						<?php esc_html_e( 'Email Notifications', 'mbc-rate-management' ); ?>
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
			$timezone = isset( $_POST['mbc_timezone'] ) ? sanitize_text_field( wp_unslash( $_POST['mbc_timezone'] ) ) : '';
			update_option( 'mbc_timezone', mbc_sanitize_timezone( $timezone ) );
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
				'timezone'           => mbc_get_timezone()->getName(),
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

					<div class="mbc-settings-panel__field">
						<label for="mbc_timezone" class="mbc-settings-panel__label">Time Zone</label>
						<div class="mbc-settings-panel__input">
							<select id="mbc_timezone" name="mbc_timezone" class="mbc-settings-panel__input-field">
								<?php echo wp_timezone_choice( $settings['timezone'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core markup, values escaped by core. ?>
							</select>
							<p class="mbc-settings-panel__description">
								Used for the date and time in notification emails and on the Rates page.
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
									<li>Date and time of change (in the time zone set above)</li>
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
	public function get_from_email_address() {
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
