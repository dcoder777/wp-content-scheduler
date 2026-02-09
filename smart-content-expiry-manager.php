<?php
/**
 * Plugin Name: Smart Content Expiry Manager
 * Description: Schedule start/end visibility and replacement logic for individual Gutenberg blocks, grouped sections, shortcodes, and global post type rules.
 * Version: 1.0.0
 * Author: Codex
 * Text Domain: smart-content-expiry-manager
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SCEM_VERSION', '1.0.0' );
define( 'SCEM_PLUGIN_FILE', __FILE__ );
define( 'SCEM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SCEM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once SCEM_PLUGIN_DIR . 'includes/class-scem-rule-engine.php';
require_once SCEM_PLUGIN_DIR . 'includes/class-scem-rest-controller.php';
require_once SCEM_PLUGIN_DIR . 'includes/class-scem-admin.php';
require_once SCEM_PLUGIN_DIR . 'includes/class-scem-plugin.php';

register_activation_hook( __FILE__, array( 'SCEM_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SCEM_Plugin', 'deactivate' ) );

SCEM_Plugin::instance();
