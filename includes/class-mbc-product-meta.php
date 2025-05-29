<?php
/**
 * Handles product meta registration and management.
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
		add_action( 'init', array( $this, 'register_product_attributes_data_meta' ) );
		add_action( 'init', array( $this, 'add_manage_offered_rates_to_admin' ) );
		add_action( 'init', array( $this, 'create_rates_editor_role' ) );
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
}
