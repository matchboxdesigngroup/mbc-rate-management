<?php
/**
 * Small helpers shared across the plugin.
 *
 * @package MBC_Rate_Management
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Default time zone for notification emails and the Rates page.
 */
const MBC_DEFAULT_TIMEZONE = 'America/Chicago';

/**
 * Get the time zone used for notification emails and the Rates page.
 *
 * Set under Products → Settings → Email Notifications.
 *
 * @return DateTimeZone
 */
function mbc_get_timezone() {
	$name = mbc_sanitize_timezone( (string) get_option( 'mbc_timezone', MBC_DEFAULT_TIMEZONE ) );

	return new DateTimeZone( $name );
}

/**
 * Sanitize a time zone identifier.
 *
 * @param string $name Time zone identifier, e.g. America/Chicago.
 * @return string The identifier if valid, otherwise the default.
 */
function mbc_sanitize_timezone( $name ) {
	return in_array( $name, timezone_identifiers_list(), true ) ? $name : MBC_DEFAULT_TIMEZONE;
}

/**
 * Get the HTML allowed in product names.
 *
 * Only line breaks: Rising Bank titles use `<br>` to control wrapping.
 *
 * @return array Allowed tags for wp_kses().
 */
function mbc_product_title_allowed_html() {
	return array( 'br' => array() );
}

/**
 * Escape a product name for output, keeping line breaks.
 *
 * @param string $title Product title (from get_the_title()).
 * @return string Safe HTML.
 */
function mbc_product_title_html( $title ) {
	// Escape everything, then bring back line breaks. wp_kses() would drop a
	// stray "<" (e.g. "Balances < 10k") instead of escaping it.
	return preg_replace( '/&lt;br\s*\/?&gt;/i', '<br>', esc_html( (string) $title ) );
}

/**
 * Get a product name as plain text, with line breaks turned into spaces.
 *
 * For attributes such as aria-label, and for emails.
 *
 * @param string $title Product title.
 * @return string Plain text (not escaped).
 */
function mbc_product_title_text( $title ) {
	$text = preg_replace( '/<br\s*\/?>/i', ' ', (string) $title );
	$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5 );

	return trim( preg_replace( '/\s+/', ' ', $text ) );
}
