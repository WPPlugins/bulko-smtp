<?php
/**
 * Plugin Name:       Bulko SMTP
 * Plugin URI:        https://bulko.io/en/smtp-relay/wordpress/
 * Description:       Send WordPress email through the Bulko SMTP relay. Includes a test email tool, a send log and a sending domain check.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            BuildTM LLC
 * Author URI:        https://bulko.io/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bulko-smtp
 * Domain Path:       /languages
 *
 * @package BulkoSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BULKO_SMTP_VERSION', '1.0.0' );
define( 'BULKO_SMTP_FILE', __FILE__ );
define( 'BULKO_SMTP_DIR', plugin_dir_path( __FILE__ ) );

require_once BULKO_SMTP_DIR . 'includes/class-bulko-smtp-settings.php';
require_once BULKO_SMTP_DIR . 'includes/class-bulko-smtp-log.php';
require_once BULKO_SMTP_DIR . 'includes/class-bulko-smtp-mailer.php';
require_once BULKO_SMTP_DIR . 'includes/class-bulko-smtp-diagnostics.php';
require_once BULKO_SMTP_DIR . 'includes/class-bulko-smtp-api.php';

/**
 * Plugin activation: create the log table.
 *
 * @return void
 */
function bulko_smtp_activate() {
	Bulko_SMTP_Log::install();
}
register_activation_hook( __FILE__, 'bulko_smtp_activate' );

/**
 * Boot the plugin.
 *
 * @return void
 */
function bulko_smtp_boot() {
	Bulko_SMTP_Log::maybe_upgrade();
	Bulko_SMTP_Mailer::init();
	Bulko_SMTP_Log::init();

	if ( is_admin() ) {
		require_once BULKO_SMTP_DIR . 'includes/class-bulko-smtp-admin.php';
		Bulko_SMTP_Admin::init();
	}
}
add_action( 'plugins_loaded', 'bulko_smtp_boot' );
