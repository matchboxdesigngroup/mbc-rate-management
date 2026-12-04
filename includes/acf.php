<?php
/**
 * ACF local JSON: the plugin ships its post types, taxonomy and field groups.
 *
 * The definitions live in `acf-json/` and are loaded alongside each theme's
 * own ACF JSON folder. Saving one of the plugin's definitions in the ACF
 * admin writes it back to `acf-json/` instead of the theme's folder, so
 * changes made locally can be committed here.
 *
 * Requires ACF Pro 6.2 or later (local JSON for post types and taxonomies,
 * and the `acf/json/save_paths` filter).
 *
 * @package MBC_Rate_Management
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Minimum ACF version.
 */
const MBC_ACF_MIN_VERSION = '6.2';

/**
 * Get the plugin's ACF JSON folder.
 *
 * @return string Absolute path, no trailing slash.
 */
function mbc_acf_json_dir() {
	return untrailingslashit( MBC_RATE_MANAGEMENT_PLUGIN_DIR . 'acf-json' );
}

/**
 * Whether a supported version of ACF Pro is active.
 *
 * @return bool
 */
function mbc_acf_is_supported() {
	return class_exists( 'ACF' )
		&& defined( 'ACF_PRO' ) && ACF_PRO
		&& defined( 'ACF_VERSION' ) && version_compare( ACF_VERSION, MBC_ACF_MIN_VERSION, '>=' );
}

/**
 * Get the keys of the definitions the plugin ships, from the file names.
 *
 * @return string[] Keys such as `group_67e1ad6b7d417`.
 */
function mbc_acf_json_keys() {
	static $keys = null;

	if ( null === $keys ) {
		$keys = array();
		$files = glob( mbc_acf_json_dir() . '/*.json' );
		foreach ( $files ? $files : array() as $file ) {
			$keys[] = basename( $file, '.json' );
		}
	}

	return $keys;
}

/**
 * Add the plugin's folder to the ACF JSON load paths.
 *
 * Appended, so it merges with the paths themes add.
 *
 * @param string[] $paths Load paths.
 * @return string[] Load paths.
 */
function mbc_acf_json_load_paths( $paths ) {
	$paths[] = mbc_acf_json_dir();

	return array_values( array_unique( $paths ) );
}

/**
 * Save the plugin's own definitions to its folder.
 *
 * Themes send every save to their own folder with `acf/settings/save_json`.
 * This keeps the plugin's definitions in the plugin.
 *
 * @param string[] $paths Save paths.
 * @param array    $post  Field group, post type or taxonomy being saved.
 * @return string[] Save paths.
 */
function mbc_acf_json_save_paths( $paths, $post ) {
	if ( is_array( $post ) && ! empty( $post['key'] ) && in_array( $post['key'], mbc_acf_json_keys(), true ) ) {
		return array( mbc_acf_json_dir() );
	}

	return $paths;
}

/**
 * Hook ACF JSON loading and saving, or show a notice if ACF Pro is missing.
 *
 * Runs on `after_setup_theme`, so ACF loaded by a plugin or bundled in a
 * theme is found, and before `init`, when ACF reads local JSON. Without a
 * supported ACF Pro nothing is registered: no post types, taxonomy or fields.
 */
function mbc_acf_setup() {
	if ( ! mbc_acf_is_supported() ) {
		add_action( 'admin_notices', 'mbc_acf_missing_notice' );
		return;
	}

	add_filter( 'acf/settings/load_json', 'mbc_acf_json_load_paths' );
	add_filter( 'acf/json/save_paths', 'mbc_acf_json_save_paths', 20, 2 );
}
add_action( 'after_setup_theme', 'mbc_acf_setup', 20 );

/**
 * Admin notice when ACF Pro is inactive or too old.
 */
function mbc_acf_missing_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	$message = sprintf(
		/* translators: %s: minimum ACF Pro version. */
		__( 'MBC - Rate Management needs Advanced Custom Fields Pro %s or later. Products, product attributes and product types are not registered until it is active.', 'mbc-rate-management' ),
		MBC_ACF_MIN_VERSION
	);

	printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $message ) );
}
