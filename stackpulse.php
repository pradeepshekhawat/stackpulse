<?php
/**
 * Plugin Name:       StackPulse – Health Score, Closure Alerts & Safer Alternatives
 * Plugin URI:        https://github.com/pradeepshekhawat/stackpulse
 * Description:       Scores the health of every installed plugin, warns you when a plugin is closed or abandoned on WordPress.org, and suggests maintained alternatives.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            robustdecoders
 * Author URI:        https://profiles.wordpress.org/robustdecoders/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       stackpulse
 * Domain Path:       /languages
 * Network:           true
 *
 * @package StackPulse
 */

defined( 'ABSPATH' ) || exit;

define( 'STACKPULSE_VERSION', '1.0.0' );
define( 'STACKPULSE_FILE', __FILE__ );
define( 'STACKPULSE_DIR', plugin_dir_path( __FILE__ ) );
define( 'STACKPULSE_URL', plugin_dir_url( __FILE__ ) );

require_once STACKPULSE_DIR . 'includes/class-settings.php';
require_once STACKPULSE_DIR . 'includes/class-api.php';
require_once STACKPULSE_DIR . 'includes/class-scorer.php';
require_once STACKPULSE_DIR . 'includes/class-scanner.php';
require_once STACKPULSE_DIR . 'includes/class-notifier.php';
require_once STACKPULSE_DIR . 'includes/class-admin.php';
require_once STACKPULSE_DIR . 'includes/class-site-health.php';

register_activation_hook( __FILE__, array( 'StackPulse\\Scanner', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'StackPulse\\Scanner', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		StackPulse\Scanner::init();
		StackPulse\Admin::init();
		StackPulse\Site_Health::init();

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require_once STACKPULSE_DIR . 'includes/class-cli.php';
			\WP_CLI::add_command( 'stackpulse', 'StackPulse\\CLI' );
		}
	}
);
