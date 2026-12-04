<?php
/**
 * WP-CLI commands: `wp rb-rates <command>`.
 *
 * Rising Bank's one-time move from its theme's `accounts` post type and
 * `kindling/*` rate blocks to this plugin (see docs/rising-bank-release.md):
 *
 * - `wp rb-rates migrate-accounts`: copy the accounts into products.
 * - `wp rb-rates swap-blocks`: replace the theme's rate blocks with this plugin's.
 * - `wp rb-rates snapshot`: print the rates pages as text, to diff before and after.
 *
 * Each command lives in its own file in includes/cli/. Nothing here loads
 * outside WP-CLI.
 *
 * @package MBC_Rate_Management
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

if ( ! class_exists( 'MBC_RB_Rates_Namespace' ) ) {
	/**
	 * Rising Bank rate tools: moving accounts and rate blocks to this plugin.
	 */
	class MBC_RB_Rates_Namespace extends \WP_CLI\Dispatcher\CommandNamespace {
	}
}

WP_CLI::add_command( 'rb-rates', 'MBC_RB_Rates_Namespace' );

require_once __DIR__ . '/cli/class-mbc-rb-migrate-accounts-command.php';
require_once __DIR__ . '/cli/class-mbc-rb-swap-blocks-command.php';
require_once __DIR__ . '/cli/class-mbc-rates-snapshot.php';
