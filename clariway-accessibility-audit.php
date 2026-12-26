<?php
/**
 * Plugin Name:       Clariway Accessibility Audit
 * Plugin URI:        https://github.com/TheShellMaster/locala11y
 * Description:       Assist with WCAG 2.2 and European Accessibility Act (EAA) readiness inside WordPress using 100% local axe-core browser audits, a manual testing checklist, and an Accessibility Statement generator. No external SaaS, no overlays.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            TheShellMaster
 * Author URI:        https://github.com/TheShellMaster
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       clariway-accessibility-audit
 *
 * @package ClariwayAccessibilityAudit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CLARIWAY_VERSION', '1.0.0' );
define( 'CLARIWAY_DB_VERSION', '1.0.0' );
define( 'CLARIWAY_AXE_VERSION', '4.14.1' );
define( 'CLARIWAY_PLUGIN_FILE', __FILE__ );
define( 'CLARIWAY_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CLARIWAY_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once CLARIWAY_PLUGIN_DIR . 'includes/class-clariway-db.php';
require_once CLARIWAY_PLUGIN_DIR . 'includes/class-clariway-statement.php';
require_once CLARIWAY_PLUGIN_DIR . 'includes/class-clariway-rest.php';
require_once CLARIWAY_PLUGIN_DIR . 'includes/class-clariway-admin.php';

/**
 * Plugin activation callback.
 *
 * @return void
 */
function clariway_activate() {
	Clariway_DB::install();
	if ( false === get_option( 'clariway_settings' ) ) {
		add_option(
			'clariway_settings',
			array(
				'wcag_level'        => 'wcag22aa',
				'default_viewport'  => 'desktop',
				'enable_admin_bar'  => 1,
			)
		);
	}
}
register_activation_hook( __FILE__, 'clariway_activate' );

/**
 * Initialize plugin components.
 *
 * @return void
 */
function clariway_init() {
	if ( CLARIWAY_DB_VERSION !== get_option( 'clariway_db_version' ) ) {
		Clariway_DB::install();
	}
	Clariway_Statement::init();
	Clariway_REST::init();
	Clariway_Admin::init();
}
add_action( 'plugins_loaded', 'clariway_init' );

/**
 * Add quick links on the Plugins screen.
 *
 * @param array $links Existing action links.
 * @return array
 */
function clariway_plugin_action_links( $links ) {
	$dashboard_url = admin_url( 'admin.php?page=clariway-accessibility-audit' );
	$statement_url = admin_url( 'admin.php?page=clariway-accessibility-audit-statement' );

	$custom_links = array(
		'<a href="' . esc_url( $dashboard_url ) . '">' . esc_html__( 'Audit Dashboard', 'clariway-accessibility-audit' ) . '</a>',
		'<a href="' . esc_url( $statement_url ) . '">' . esc_html__( 'EAA Statement', 'clariway-accessibility-audit' ) . '</a>',
	);

	return array_merge( $custom_links, $links );
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'clariway_plugin_action_links' );
