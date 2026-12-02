<?php
/**
 * WP Archiver Admin Interface
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/admin/trait-archiver-admin-page.php';
require_once __DIR__ . '/admin/trait-archiver-admin-assets.php';
require_once __DIR__ . '/admin/trait-archiver-admin-stats.php';
require_once __DIR__ . '/admin/trait-archiver-admin-settings.php';
require_once __DIR__ . '/admin/trait-archiver-admin-actions.php';

class Archiver_Admin {

    use Archiver_Admin_Page_Trait;
    use Archiver_Admin_Assets_Trait;
    use Archiver_Admin_Stats_Trait;
    use Archiver_Admin_Settings_Trait;
    use Archiver_Admin_Actions_Trait;

    protected $archiver;
    protected $cache;

    public function __construct($archiver) {
        $this->archiver = $archiver;

        // Initialize hooks
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'handle_settings_actions'));
        add_action('admin_notices', array($this, 'check_system_requirements'));

        // AJAX handlers
        add_action('wp_ajax_archiver_get_service_stats', array($this, 'ajax_get_service_stats'));
        add_action('wp_ajax_archiver_test_service', array($this, 'ajax_test_service'));

        // Initialize cache after WordPress is fully loaded
        add_action('wp_loaded', array($this, 'init_cache'));
    }

    public function init_cache() {
        if (!$this->cache && class_exists('Archiver_Cache')) {
            $this->cache = new Archiver_Cache();
        }
    }

    public function add_admin_menu() {
        add_management_page(
            __('Archiver Settings', 'archiver'),
            __('Archiver', 'archiver'),
            'manage_options',
            'archiver-settings',
            array($this, 'render_admin_page')
        );
    }

    public function check_system_requirements() {
        if (!isset($_GET['page']) || $_GET['page'] !== 'archiver-settings') {
            return;
        }

        // Check if cache is enabled
        $cache_enabled = get_option('archiver_cache_enabled', true);
        if (!$cache_enabled) {
            echo '<div class="notice notice-info is-dismissible"><p>';
            echo '<strong>' . __('Performance Tip:', 'archiver') . '</strong> ';
            echo __('Enable caching to improve performance and reduce API calls.', 'archiver');
            echo '</p></div>';
        }

        // Check cache table
        global $wpdb;
        $table_name = $wpdb->prefix . 'archiver_cache';
        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '{$table_name}'") === $table_name;

        if (!$table_exists) {
            echo '<div class="notice notice-error"><p>';
            echo __('Cache table is missing. Please deactivate and reactivate the plugin to fix this issue.', 'archiver');
            echo '</p></div>';
        }
    }
}
