<?php
/**
 * Compare the plugin's ACF JSON with the copies saved in the database.
 *
 * Run from the site root:
 *
 *     wp eval-file wp-content/plugins/mbc-rate-management/bin/acf-json-check.php
 *
 * For each file in acf-json/ it prints one line:
 * - "same"     the database copy matches the JSON (ignoring `modified`).
 * - "differs"  followed by the settings that differ.
 * - "no copy"  the database has no copy (a fresh install).
 *
 * It only reads. Trashing the database copies is a separate, manual step.
 *
 * @package MBC_Rate_Management
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) ) {
	exit;
}

if ( ! function_exists( 'mbc_acf_json_dir' ) || ! mbc_acf_is_supported() ) {
	WP_CLI::error( 'MBC - Rate Management and ACF Pro 6.2+ must be active.' );
}

/**
 * Flatten an array into dotted paths so differences are easy to read.
 *
 * @param array  $data   Data.
 * @param string $prefix Path prefix.
 * @return array Values keyed by path.
 */
function mbc_acf_check_flatten( $data, $prefix = '' ) {
	$flat = array();
	foreach ( (array) $data as $key => $value ) {
		$path = '' === $prefix ? (string) $key : $prefix . '.' . $key;
		if ( is_array( $value ) && $value ) {
			$flat += mbc_acf_check_flatten( $value, $path );
		} else {
			$flat[ $path ] = is_array( $value ) ? '[]' : (string) $value;
		}
	}
	return $flat;
}

// Read the database, not local JSON. ACF caches what it loaded on init
// (the JSON versions), so empty those caches first.
acf_disable_filter( 'local' );
foreach ( array( 'field-groups', 'fields', 'post-types', 'taxonomies' ) as $mbc_store_name ) {
	$mbc_store = function_exists( 'acf_get_store' ) ? acf_get_store( $mbc_store_name ) : null;
	if ( $mbc_store ) {
		$mbc_store->reset();
	}
}

$ignore = array( 'modified', 'ID', 'local', 'local_file', 'import_source', 'import_date' );
$failed = 0;

foreach ( (array) glob( mbc_acf_json_dir() . '/*.json' ) as $file ) {
	$json = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	$key  = isset( $json['key'] ) ? $json['key'] : basename( $file, '.json' );

	if ( 0 === strpos( $key, 'group_' ) ) {
		$db = acf_get_field_group( $key );
		if ( $db ) {
			$db['fields'] = acf_get_fields( $db );
			$db           = acf_prepare_field_group_for_export( $db );
		}
	} elseif ( 0 === strpos( $key, 'post_type_' ) ) {
		$db = acf_get_internal_post_type( $key, 'acf-post-type' );
		$db = $db ? acf_prepare_internal_post_type_for_export( $db, 'acf-post-type' ) : null;
	} elseif ( 0 === strpos( $key, 'taxonomy_' ) ) {
		$db = acf_get_internal_post_type( $key, 'acf-taxonomy' );
		$db = $db ? acf_prepare_internal_post_type_for_export( $db, 'acf-taxonomy' ) : null;
	} else {
		WP_CLI::warning( "$key: unknown type, skipped" );
		continue;
	}

	if ( ! $db ) {
		WP_CLI::log( "$key: no copy" );
		continue;
	}

	$a = mbc_acf_check_flatten( array_diff_key( $json, array_flip( $ignore ) ) );
	$b = mbc_acf_check_flatten( array_diff_key( $db, array_flip( $ignore ) ) );

	$diff = array();
	foreach ( array_unique( array_merge( array_keys( $a ), array_keys( $b ) ) ) as $path ) {
		$in_json = array_key_exists( $path, $a ) ? $a[ $path ] : '(missing)';
		$in_db   = array_key_exists( $path, $b ) ? $b[ $path ] : '(missing)';
		if ( $in_json !== $in_db ) {
			$diff[] = "    $path: json=$in_json db=$in_db";
		}
	}

	if ( $diff ) {
		++$failed;
		WP_CLI::log( "$key: differs" );
		WP_CLI::log( implode( "\n", $diff ) );
	} else {
		WP_CLI::log( "$key: same" );
	}
}

acf_enable_filter( 'local' );

if ( $failed ) {
	WP_CLI::error( "$failed definition(s) differ from the database." );
}

WP_CLI::success( 'The JSON matches the database.' );
