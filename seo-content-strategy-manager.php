<?php
/**
 * Plugin Name: SEO Content Strategy Manager
 * Plugin URI: https://nasegy.com
 * Description: Master your SEO Content Strategy with AI. Visualize Site Architecture, Analyze Marketing Funnels (TUFO/MOFO/POFO), Detect Cannibalization, and Build Topical Clusters.
 * Version: 1.0.2
 * Author: nasegy
 * Author URI: https://profiles.wordpress.org/nasegy
 * Updates: Initial Release with AI Analysis, Visual Link Graph, and Funnel Management.
 * License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) exit;

// Define Constants
define('SEOCOSTM_VERSION', '1.0.2');
define('SEOCOSTM_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SEOCOSTM_PLUGIN_URL', plugin_dir_url(__FILE__));

// Includes
require_once SEOCOSTM_PLUGIN_DIR . 'includes/class-seocostm-activator.php';
require_once SEOCOSTM_PLUGIN_DIR . 'includes/class-seocostm-analyzer.php';
require_once SEOCOSTM_PLUGIN_DIR . 'includes/class-seocostm-ajax.php';
require_once SEOCOSTM_PLUGIN_DIR . 'includes/class-seocostm-admin.php';

// Activation Hook
register_activation_hook(__FILE__, ['SEOCOSTM_Activator', 'activate']);

// Initialize Plugin
function seocostm_init_plugin() {
    // Ajax Handlers
    $ajax = new SEOCOSTM_Ajax();
    $ajax->init();
    
    // Admin UI
    if (is_admin()) {
        $admin = new SEOCOSTM_Admin();
        $admin->init();
    }
}
add_action('plugins_loaded', 'seocostm_init_plugin');
