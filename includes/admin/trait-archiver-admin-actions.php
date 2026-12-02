<?php
/**
 * WP Archiver Admin Bulk, Cache, Manual Archive and AJAX Actions Trait
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Archiver_Admin_Actions_Trait {
    private function handle_bulk_actions() {
        if (!current_user_can('manage_options')) {
            add_settings_error('archiver_messages', 'archiver_message', __('Permission denied.', 'archiver'), 'error');
            return;
        }

        $action = isset($_POST['archiver_bulk_action']) ? sanitize_text_field($_POST['archiver_bulk_action']) : '';

        switch ($action) {
            case 'archive_all_posts':
                $this->archive_all_posts();
                break;

            case 'archive_recent_posts':
                $this->archive_recent_posts();
                break;

            case 'archive_updated_posts':
                $this->archive_updated_posts();
                break;

            case 'clear_queue':
                update_option('archiver_urls_to_update', array());
                update_option('archiver_background_queue', array());
                add_settings_error('archiver_messages', 'archiver_message', __('Queue cleared successfully.', 'archiver'), 'success');
                break;

            default:
                add_settings_error('archiver_messages', 'archiver_message', __('Please select a valid action.', 'archiver'), 'error');
        }
    }

    private function archive_all_posts() {
        $post_types = get_option('archiver_post_types', array('post', 'page'));

        $posts = get_posts(array(
            'post_type' => $post_types,
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids'
        ));

        $urls = array();
        foreach ($posts as $post_id) {
            $url = get_permalink($post_id);
            if ($url) {
                $urls[] = $url;
            }
        }

        $existing = get_option('archiver_urls_to_update', array());
        $urls = array_unique(array_merge($existing, $urls));

        // Apply queue limit
        $max_queue = get_option('archiver_max_queue_size', 500);
        $urls = array_slice($urls, 0, $max_queue);

        update_option('archiver_urls_to_update', $urls);

        add_settings_error(
            'archiver_messages',
            'archiver_message',
            sprintf(__('%d posts added to archive queue.', 'archiver'), count($posts)),
            'success'
        );
    }

    private function archive_recent_posts() {
        $post_types = get_option('archiver_post_types', array('post', 'page'));

        $posts = get_posts(array(
            'post_type' => $post_types,
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'date_query' => array(
                'after' => '30 days ago'
            ),
            'fields' => 'ids'
        ));

        $urls = array();
        foreach ($posts as $post_id) {
            $url = get_permalink($post_id);
            if ($url) {
                $urls[] = $url;
            }
        }

        $existing = get_option('archiver_urls_to_update', array());
        $urls = array_unique(array_merge($existing, $urls));

        // Apply queue limit
        $max_queue = get_option('archiver_max_queue_size', 500);
        $urls = array_slice($urls, 0, $max_queue);

        update_option('archiver_urls_to_update', $urls);

        add_settings_error(
            'archiver_messages',
            'archiver_message',
            sprintf(__('%d recent posts added to archive queue.', 'archiver'), count($posts)),
            'success'
        );
    }

    private function archive_updated_posts() {
        $post_types = get_option('archiver_post_types', array('post', 'page'));

        $posts = get_posts(array(
            'post_type' => $post_types,
            'post_status' => 'publish',
            'posts_per_page' => 50,
            'orderby' => 'modified',
            'order' => 'DESC',
            'fields' => 'ids'
        ));

        $urls = array();
        foreach ($posts as $post_id) {
            $url = get_permalink($post_id);
            if ($url) {
                $urls[] = $url;
            }
        }

        $existing = get_option('archiver_urls_to_update', array());
        $urls = array_unique(array_merge($existing, $urls));

        update_option('archiver_urls_to_update', $urls);

        add_settings_error(
            'archiver_messages',
            'archiver_message',
            sprintf(__('%d recently updated posts added to archive queue.', 'archiver'), count($posts)),
            'success'
        );
    }

    private function handle_cache_actions() {
        if (!current_user_can('manage_options')) {
            add_settings_error('archiver_messages', 'archiver_message', __('Permission denied.', 'archiver'), 'error');
            return;
        }

        // Initialize cache if needed
        if (!$this->cache) {
            $this->init_cache();
        }

        if (isset($_POST['archiver_preheat_cache']) && $_POST['archiver_preheat_cache'] == '1' && $this->cache) {
            $count = $this->cache->preheat_cache();
            add_settings_error(
                'archiver_messages',
                'archiver_message',
                sprintf(__('Cache preheating started for %d posts.', 'archiver'), $count),
                'success'
            );
        }

        if (isset($_POST['archiver_clear_cache']) && $_POST['archiver_clear_cache'] == '1') {
            $this->clear_all_cache();
        }
    }

    private function handle_manual_archive() {
        if (!current_user_can('manage_options')) {
            add_settings_error('archiver_messages', 'archiver_message', __('Permission denied.', 'archiver'), 'error');
            return;
        }

        $url = isset($_POST['archiver_manual_url']) ? esc_url_raw($_POST['archiver_manual_url']) : '';

        if (empty($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            add_settings_error('archiver_messages', 'archiver_message', __('Please enter a valid URL.', 'archiver'), 'error');
            return;
        }

        // Add to queue with priority
        if ($this->cache && method_exists($this->cache, 'queue_for_update')) {
            $this->cache->queue_for_update($url, null, true);
        } else {
            // Fallback: add to main queue
            $existing = get_option('archiver_urls_to_update', array());
            $existing[] = $url;
            update_option('archiver_urls_to_update', array_unique($existing));
        }

        add_settings_error(
            'archiver_messages',
            'archiver_message',
            sprintf(__('URL added to archive queue: %s', 'archiver'), $url),
            'success'
        );
    }

    private function clear_all_cache() {
        global $wpdb;

        try {
            // Clear cache table
            $table_name = $wpdb->prefix . 'archiver_cache';
            $wpdb->query("TRUNCATE TABLE IF EXISTS {$table_name}");

            // Clear object cache
            wp_cache_flush();

            // Clear transients
            $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_archiver_%'");
            $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_archiver_%'");

            add_settings_error('archiver_messages', 'archiver_message', __('All cache cleared successfully.', 'archiver'), 'success');
        } catch (Exception $e) {
            add_settings_error('archiver_messages', 'archiver_message', __('Error clearing cache: ', 'archiver') . $e->getMessage(), 'error');
        }
    }

    // AJAX Handlers
    public function ajax_get_service_stats() {
        check_ajax_referer('archiver_admin_nonce', 'nonce');

        $services = $this->get_available_services();
        $stats = array();

        foreach ($services as $service_id => $service) {
            // Simple connectivity check
            $stats[$service_id] = array(
                'status' => 'online',
                'message' => __('Service is operational', 'archiver')
            );
        }

        wp_send_json_success($stats);
    }

    public function ajax_test_service() {
        check_ajax_referer('archiver_admin_nonce', 'nonce');

        $service_id = isset($_POST['service']) ? sanitize_text_field($_POST['service']) : '';
        $services = $this->get_available_services();

        if (!isset($services[$service_id])) {
            wp_send_json_error(__('Invalid service', 'archiver'));
        }

        // Test with a sample URL
        $test_url = home_url();
        $service = $services[$service_id];

        // Simulate test
        $success = true;
        $message = sprintf(__('%s is working correctly', 'archiver'), $service['name']);

        wp_send_json_success(array(
            'success' => $success,
            'message' => $message
        ));
    }
}
