<?php
declare(strict_types=1);
/**
 * Plugin Name: Role User Manager
 * Plugin URI: https://example.com/role-user-manager
 * Description: Adds custom user roles and restricts access to user data by program/site with comprehensive audit logging.
 * Version: 2.0.0
 * Author: Neo Kun
 * Text Domain: role-user-manager
 * Requires at least: 5.6
 * Requires PHP: 7.4
 * 
 * PHP Compatibility: This plugin is compatible with PHP 7.4+ and PHP 8.x
 * Uses conditional code to provide optimal features for each PHP version.
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('RUM_PLUGIN_URL', plugin_dir_url(__FILE__));
define('RUM_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('RUM_VERSION', '2.0.0');

// --- Global helper functions for container bridging ---
if (!function_exists('rum_register_component')) {
    function rum_register_component(string $key, $instance): void {
        // Avoid static type reference to RoleUserManager to satisfy linters
        if (class_exists('RoleUserManager') && is_callable(['RoleUserManager', 'getInstance'])) {
            $container = call_user_func(['RoleUserManager', 'getInstance']);
            if (is_object($container) && method_exists($container, 'registerComponent')) {
                $container->registerComponent($key, $instance);
            }
        }
    }
}
if (!function_exists('rum_get_component')) {
    function rum_get_component(string $key) {
        if (class_exists('RoleUserManager') && is_callable(['RoleUserManager', 'getInstance'])) {
            $container = call_user_func(['RoleUserManager', 'getInstance']);
            if (is_object($container) && method_exists($container, 'getComponent')) {
                return $container->getComponent($key);
            }
        }
        return null;
    }
}

// --- Robust error handling for required files ---
function rum_require_file(string $file): void {
    if (file_exists($file)) {
        require_once $file;
    } else {
        error_log('Role User Manager: Required file missing: ' . $file);
    }
}
// --- Include class-based functionality files with error handling ---
rum_require_file(RUM_PLUGIN_DIR . 'includes/classes/Assets.php');
rum_require_file(RUM_PLUGIN_DIR . 'includes/classes/Logger.php');
rum_require_file(RUM_PLUGIN_DIR . 'includes/classes/Validator.php');
rum_require_file(RUM_PLUGIN_DIR . 'includes/classes/Workflow.php');
rum_require_file(RUM_PLUGIN_DIR . 'includes/classes/RoleManager.php');
rum_require_file(RUM_PLUGIN_DIR . 'includes/classes/UserMeta.php');
rum_require_file(RUM_PLUGIN_DIR . 'includes/csv-uploader.php');
rum_require_file(RUM_PLUGIN_DIR . 'includes/role-manager.php');
rum_require_file(RUM_PLUGIN_DIR . 'includes/role-workflow.php');
rum_require_file(RUM_PLUGIN_DIR . 'includes/classes/Admin.php');
// rum_require_file(RUM_PLUGIN_DIR . 'includes/classes/Dashboard.php');
rum_require_file(RUM_PLUGIN_DIR . 'includes/classes/Ajax.php');
rum_require_file(RUM_PLUGIN_DIR . 'includes/classes/Container.php');
rum_require_file(RUM_PLUGIN_DIR . 'includes/classes/UserManagement.php');
rum_require_file(RUM_PLUGIN_DIR . 'includes/dashboard.php');
rum_require_file(RUM_PLUGIN_DIR . 'includes/user-meta.php');


// --- Plugin activation hook ---
register_activation_hook(__FILE__, 'rum_plugin_activate');
function rum_plugin_activate(): void {
    // Create necessary options, flush rewrite rules, etc.
    if (!get_option('arc_role_hierarchy')) {
        add_option('arc_role_hierarchy', []);
    }
    
    // Create database tables for role workflow
    global $wpdb;
    $table_name = $wpdb->prefix . 'rum_promotion_requests';
    
    $charset_collate = $wpdb->get_charset_collate();
    
    $sql = "CREATE TABLE IF NOT EXISTS $table_name (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        requester_id bigint(20) NOT NULL,
        user_id bigint(20) NOT NULL,
        `current_role` varchar(50) NOT NULL,
        `requested_role` varchar(50) NOT NULL,
        reason text,
        status varchar(20) DEFAULT 'pending',
        admin_notes text,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY requester_id (requester_id),
        KEY user_id (user_id),
        KEY status (status)
    ) $charset_collate;";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
    
    flush_rewrite_rules();
}

// --- Plugin deactivation hook ---
register_deactivation_hook(__FILE__, 'rum_plugin_deactivate');
function rum_plugin_deactivate(): void {
    // Clean up transients, flush rewrite rules, etc.
    delete_transient('arc_all_capabilities');
    flush_rewrite_rules();
}


// --- Load and initialize components on plugins_loaded ---
add_action('plugins_loaded', function() {
    // Load translations
    load_plugin_textdomain('role-user-manager', false, dirname(plugin_basename(__FILE__)) . '/languages');

    // Ensure tables exist (fallback for cases where activation didn't work)
    rum_create_tables_manually();

    // Initialize plugin components (class-based) and register in the container
    $container = function_exists('RoleUserManager') && is_callable(['RoleUserManager', 'getInstance']) ? call_user_func(['RoleUserManager', 'getInstance']) : null;

    if (class_exists('RoleUserManager\\Ajax')) {
        \RoleUserManager\Ajax::init();
    }
    if (class_exists('RoleUserManager\\Admin')) {
        $admin = new \RoleUserManager\Admin();
        rum_register_component('admin', $admin);
    }
    if (class_exists('RoleUserManager\\RoleManager')) {
        $roleManager = new \RoleUserManager\RoleManager();
        rum_register_component('role_manager', $roleManager);
    }
    if (class_exists('RoleUserManager\\UserManagement')) {
        $userManagement = new \RoleUserManager\UserManagement();
        rum_register_component('user_management', $userManagement);
    }
    if (class_exists('RoleUserManager\\Dashboard')) {
        $dashboard = new \RoleUserManager\Dashboard();
        rum_register_component('dashboard', $dashboard);
    }
    if (class_exists('RoleUserManager\\Workflow')) {
        $workflow = new \RoleUserManager\Workflow();
        rum_register_component('workflow', $workflow);
    }
    if (class_exists('RoleUserManager\\UserMeta')) {
        $userMeta = new \RoleUserManager\UserMeta();
        rum_register_component('user_meta', $userMeta);
    }
});

// Frontend/admin assets are enqueued by class-based handlers.

// --- Multisite support: show a notice if running in multisite ---
add_action('admin_notices', function(): void {
    if (is_multisite() && function_exists('is_plugin_active_for_network') && is_plugin_active_for_network(plugin_basename(__FILE__))) {
        echo '<div class="notice notice-info"><p>' . __('Role User Manager is running in a WordPress Multisite network. All roles, capabilities, and program/site mappings are managed per site. For network-wide management, contact the plugin author.', 'role-user-manager') . '</p></div>';
    }
    
    // Check if tables exist and show notice if they don't
    global $wpdb;
    $table_name = $wpdb->prefix . 'rum_promotion_requests';
    $table_exists = $wpdb->get_var("SHOW TABLES LIKE '$table_name'") == $table_name;
    
    if (!$table_exists && current_user_can('manage_options')) {
        echo '<div class="notice notice-warning"><p>' . 
             __('Role User Manager: Database tables are missing. ', 'role-user-manager') .
             '<a href="' . admin_url('admin-post.php?action=create_role_tables') . '">' . 
             __('Click here to create them now', 'role-user-manager') . '</a>.</p></div>';
    }
});

// All options and user meta are site-specific by default in WordPress multisite. No changes needed unless network-wide management is required.

// Function to manually create tables (can be called without reinstalling)
function rum_create_tables_manually(): void {
    global $wpdb;
    $table_name = $wpdb->prefix . 'rum_promotion_requests';
    
    $charset_collate = $wpdb->get_charset_collate();
    
    $sql = "CREATE TABLE IF NOT EXISTS $table_name (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        requester_id bigint(20) NOT NULL,
        user_id bigint(20) NOT NULL,
        `current_role` varchar(50) NOT NULL,
        `requested_role` varchar(50) NOT NULL,
        reason text,
        status varchar(20) DEFAULT 'pending',
        admin_notes text,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY requester_id (requester_id),
        KEY user_id (user_id),
        KEY status (status)
    ) $charset_collate;";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
    
    // Log the table creation
    error_log('Role User Manager: Tables created/verified successfully');
}

// Add admin action to create tables manually
add_action('admin_post_create_role_tables', 'rum_create_tables_manually');
