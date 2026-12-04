<?php
/**
 * Handles custom Archive post status for products.
 *
 * @package MBC_Rate_Management
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product Archive Status Handler Class.
 */
class MBC_Product_Archive_Status {
	/**
	 * Plugin instance.
	 *
	 * @var MBC_Product_Archive_Status
	 */
	private static $instance = null;

	/**
	 * Get plugin instance.
	 *
	 * @return MBC_Product_Archive_Status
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
		add_action( 'init', array( $this, 'register_archive_status' ) );
		add_action( 'admin_footer-post.php', array( $this, 'add_archive_status_to_dropdown' ) );
		add_action( 'admin_footer-post-new.php', array( $this, 'add_archive_status_to_dropdown' ) );
		add_filter( 'display_post_states', array( $this, 'add_archive_state' ) );
		add_action( 'wp_ajax_archive_product', array( $this, 'ajax_archive_product' ) );
		add_action( 'wp_ajax_unarchive_product', array( $this, 'ajax_unarchive_product' ) );
		add_action( 'admin_footer', array( $this, 'add_archive_scripts' ) );
		add_filter( 'posts_where', array( $this, 'exclude_archived_from_frontend' ) );
		add_filter( 'post_row_actions', array( $this, 'add_archive_row_actions' ), 10, 2 );
	}

	/**
	 * Register the archive post status.
	 */
	public function register_archive_status() {
		register_post_status(
			'archive',
			array(
				'label'                     => _x( 'Archived', 'post status', 'mbc-rate-management' ),
				'public'                    => false,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => false,
				'show_in_admin_status_list' => true,
				'label_count'               => _n_noop( 'Archived <span class="count">(%s)</span>', 'Archived <span class="count">(%s)</span>', 'mbc-rate-management' ),
			)
		);
	}

	/**
	 * Add archive status to the publish dropdown.
	 */
	public function add_archive_status_to_dropdown() {
		global $post;
		if ( 'product' !== $post->post_type ) {
			return;
		}
		?>
		<script>
		jQuery(document).ready(function($) {
			var $statusSelect = $('#post_status');
			if ($statusSelect.length) {
				$statusSelect.append('<option value="archive"><?php esc_html_e( 'Archived', 'mbc-rate-management' ); ?></option>');
			}
		});
		</script>
		<?php
	}

	/**
	 * Add archive state to the post states display.
	 *
	 * @param array $states Array of post states.
	 * @return array Modified states array.
	 */
	public function add_archive_state( $states ) {
		global $post;
		if ( 'product' === $post->post_type && 'archive' === $post->post_status ) {
			$states['archive'] = __( 'Archived', 'mbc-rate-management' );
		}
		return $states;
	}

	/**
	 * AJAX handler for archiving a product.
	 */
	public function ajax_archive_product() {
		check_ajax_referer( 'archive_product_nonce', 'nonce' );

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( __( 'You do not have permission to archive products.', 'mbc-rate-management' ) );
		}

		$post_id = intval( $_POST['post_id'] );
		$post    = get_post( $post_id );

		if ( ! $post || 'product' !== $post->post_type ) {
			wp_die( __( 'Invalid product.', 'mbc-rate-management' ) );
		}

		$result = wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'archive',
			)
		);

		if ( $result ) {
			wp_send_json_success( __( 'Product archived successfully.', 'mbc-rate-management' ) );
		} else {
			wp_send_json_error( __( 'Failed to archive product.', 'mbc-rate-management' ) );
		}
	}

	/**
	 * AJAX handler for unarchiving a product.
	 */
	public function ajax_unarchive_product() {
		check_ajax_referer( 'archive_product_nonce', 'nonce' );

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( __( 'You do not have permission to unarchive products.', 'mbc-rate-management' ) );
		}

		$post_id = intval( $_POST['post_id'] );
		$post    = get_post( $post_id );

		if ( ! $post || 'product' !== $post->post_type ) {
			wp_die( __( 'Invalid product.', 'mbc-rate-management' ) );
		}

		$result = wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'publish',
			)
		);

		if ( $result ) {
			wp_send_json_success( __( 'Product unarchived successfully.', 'mbc-rate-management' ) );
		} else {
			wp_send_json_error( __( 'Failed to unarchive product.', 'mbc-rate-management' ) );
		}
	}

	/**
	 * Add JavaScript for archive functionality.
	 */
	public function add_archive_scripts() {
		global $pagenow, $post_type;

		if ( 'edit.php' !== $pagenow || 'product' !== $post_type ) {
			return;
		}
		?>
		<script>
		jQuery(document).ready(function($) {
			$('.archive-product').on('click', function(e) {
				e.preventDefault();
				var $button = $(this);
				var postId = $button.data('post-id');
				
				if (confirm('<?php esc_html_e( 'Are you sure you want to archive this product?', 'mbc-rate-management' ); ?>')) {
					$.ajax({
						url: ajaxurl,
						type: 'POST',
						data: {
							action: 'archive_product',
							post_id: postId,
							nonce: '<?php echo wp_create_nonce( 'archive_product_nonce' ); ?>'
						},
						success: function(response) {
							if (response.success) {
								location.reload();
							} else {
								alert('<?php esc_html_e( 'Failed to archive product.', 'mbc-rate-management' ); ?>');
							}
						}
					});
				}
			});

			$('.unarchive-product').on('click', function(e) {
				e.preventDefault();
				var $button = $(this);
				var postId = $button.data('post-id');
				
				if (confirm('<?php esc_html_e( 'Are you sure you want to unarchive this product?', 'mbc-rate-management' ); ?>')) {
					$.ajax({
						url: ajaxurl,
						type: 'POST',
						data: {
							action: 'unarchive_product',
							post_id: postId,
							nonce: '<?php echo wp_create_nonce( 'archive_product_nonce' ); ?>'
						},
						success: function(response) {
							if (response.success) {
								location.reload();
							} else {
								alert('<?php esc_html_e( 'Failed to unarchive product.', 'mbc-rate-management' ); ?>');
							}
						}
					});
				}
			});
		});
		</script>
		<?php
	}

	/**
	 * Exclude archived products from frontend queries.
	 *
	 * @param string $where The WHERE clause.
	 * @return string Modified WHERE clause.
	 */
	public function exclude_archived_from_frontend( $where ) {
		if ( ! is_admin() ) {
			global $wpdb;
			$where .= $wpdb->prepare( " AND {$wpdb->posts}.post_status != %s", 'archive' );
		}
		return $where;
	}

	/**
	 * Add archive actions to row actions.
	 *
	 * @param array   $actions Array of row action links.
	 * @param WP_Post $post    The post object.
	 * @return array Modified actions array.
	 */
	public function add_archive_row_actions( $actions, $post ) {
		if ( 'product' === $post->post_type ) {
			// Store the trash action temporarily.
			$trash_action = isset( $actions['trash'] ) ? $actions['trash'] : '';
			unset( $actions['trash'] );

			if ( 'archive' === $post->post_status ) {
				$actions['unarchive'] = sprintf(
					'<a href="#" class="unarchive-product" data-post-id="%d">%s</a>',
					$post->ID,
					esc_html__( 'Unarchive', 'mbc-rate-management' )
				);
			} else {
				$actions['archive'] = sprintf(
					'<a href="#" class="archive-product" data-post-id="%d">%s</a>',
					$post->ID,
					esc_html__( 'Archive', 'mbc-rate-management' )
				);
			}

			// Add trash action back after archive actions.
			if ( $trash_action ) {
				$actions['trash'] = $trash_action;
			}
		}
		return $actions;
	}
}

// Initialize the class.
MBC_Product_Archive_Status::get_instance();
