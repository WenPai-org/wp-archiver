<?php
/**
 * WP Archiver Admin Settings Handlers Trait
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Archiver_Admin_Settings_Trait {
    public function handle_settings_actions() {
        // Only process on our admin page
        if (!isset($_GET['page']) || $_GET['page'] !== 'archiver-settings') {
            return;
        }

        // Only process POST requests
        if (empty($_POST)) {
            return;
        }

        // Handle general settings - content types
        if (isset($_POST['archiver_content_types_submit']) && $_POST['archiver_content_types_submit'] == '1') {
            if (!check_admin_referer('archiver_settings_action', 'archiver_settings_nonce')) {
                add_settings_error('archiver_messages', 'archiver_nonce_error', __('Security check failed.', 'archiver'), 'error');
                return;
            }
            $this->save_content_types();
        }

        // Handle general settings - automation
        if (isset($_POST['archiver_automation_submit']) && $_POST['archiver_automation_submit'] == '1') {
            if (!check_admin_referer('archiver_settings_action', 'archiver_settings_nonce')) {
                add_settings_error('archiver_messages', 'archiver_nonce_error', __('Security check failed.', 'archiver'), 'error');
                return;
            }
            $this->save_automation_settings();
        }

        // Handle general settings - performance
        if (isset($_POST['archiver_performance_submit']) && $_POST['archiver_performance_submit'] == '1') {
            if (!check_admin_referer('archiver_settings_action', 'archiver_settings_nonce')) {
                add_settings_error('archiver_messages', 'archiver_nonce_error', __('Security check failed.', 'archiver'), 'error');
                return;
            }
            $this->save_performance_settings();
        }

        // Handle general settings - cache
        if (isset($_POST['archiver_cache_submit']) && $_POST['archiver_cache_submit'] == '1') {
            if (!check_admin_referer('archiver_settings_action', 'archiver_settings_nonce')) {
                add_settings_error('archiver_messages', 'archiver_nonce_error', __('Security check failed.', 'archiver'), 'error');
                return;
            }
            $this->save_cache_settings();
        }

        // Handle services settings
        if (isset($_POST['archiver_services_submit']) && $_POST['archiver_services_submit'] == '1') {
            if (!check_admin_referer('archiver_services_action', 'archiver_services_nonce')) {
                add_settings_error('archiver_messages', 'archiver_nonce_error', __('Security check failed.', 'archiver'), 'error');
                return;
            }
            $this->save_services_settings();
        }

        // Handle manual update
        if (isset($_POST['archiver_trigger_update']) && $_POST['archiver_trigger_update'] == '1') {
            if (!check_admin_referer('archiver_manual_update_action', 'archiver_manual_update_nonce')) {
                add_settings_error('archiver_messages', 'archiver_nonce_error', __('Security check failed.', 'archiver'), 'error');
                return;
            }
            $this->trigger_manual_update();
        }

        // Handle bulk actions
        if (isset($_POST['archiver_submit_bulk_action']) && $_POST['archiver_submit_bulk_action'] == '1') {
            if (!check_admin_referer('archiver_bulk_actions_action', 'archiver_bulk_actions_nonce')) {
                add_settings_error('archiver_messages', 'archiver_nonce_error', __('Security check failed.', 'archiver'), 'error');
                return;
            }
            $this->handle_bulk_actions();
        }

        // Handle cache actions
        if ((isset($_POST['archiver_preheat_cache']) && $_POST['archiver_preheat_cache'] == '1') ||
            (isset($_POST['archiver_clear_cache']) && $_POST['archiver_clear_cache'] == '1')) {
            if (!check_admin_referer('archiver_settings_action', 'archiver_settings_nonce')) {
                add_settings_error('archiver_messages', 'archiver_nonce_error', __('Security check failed.', 'archiver'), 'error');
                return;
            }
            $this->handle_cache_actions();
        }

        // Handle manual archive
        if (isset($_POST['archiver_manual_archive_submit']) && $_POST['archiver_manual_archive_submit'] == '1') {
            if (!check_admin_referer('archiver_manual_archive_action', 'archiver_manual_archive_nonce')) {
                add_settings_error('archiver_messages', 'archiver_nonce_error', __('Security check failed.', 'archiver'), 'error');
                return;
            }
            $this->handle_manual_archive();
        }
    }

    private function save_content_types() {
        if (!current_user_can('manage_options')) {
            add_settings_error('archiver_messages', 'archiver_message', __('Permission denied.', 'archiver'), 'error');
            return;
        }

        // Save post types
        $post_types = isset($_POST['archiver_post_types']) ? array_map('sanitize_text_field', $_POST['archiver_post_types']) : array();
        if (empty($post_types)) {
            add_settings_error('archiver_messages', 'archiver_message', __('Please select at least one post type.', 'archiver'), 'error');
            return;
        }
        update_option('archiver_post_types', $post_types);

        add_settings_error('archiver_messages', 'archiver_message', __('Content types saved successfully.', 'archiver'), 'success');
    }

    private function save_automation_settings() {
        if (!current_user_can('manage_options')) {
            add_settings_error('archiver_messages', 'archiver_message', __('Permission denied.', 'archiver'), 'error');
            return;
        }

        // Save archive options
        update_option('archiver_auto_archive', isset($_POST['archiver_auto_archive']) ? 1 : 0);
        update_option('archiver_archive_on_publish', isset($_POST['archiver_archive_on_publish']) ? 1 : 0);

        // Save update frequency
        $frequency = isset($_POST['archiver_update_frequency']) ? sanitize_text_field($_POST['archiver_update_frequency']) : 'hourly';
        $valid_frequencies = ['minutes_15', 'minutes_30', 'hourly', 'twicedaily', 'daily', 'weekly'];

        if (!in_array($frequency, $valid_frequencies)) {
            $frequency = 'hourly';
        }

        update_option('archiver_update_frequency', $frequency);

        // Reschedule cron task
        if ($this->archiver && method_exists($this->archiver, 'reschedule_cron_task')) {
            $this->archiver->reschedule_cron_task($frequency);
        }

        add_settings_error('archiver_messages', 'archiver_message', __('Automation settings saved successfully.', 'archiver'), 'success');
    }

    private function save_performance_settings() {
        if (!current_user_can('manage_options')) {
            add_settings_error('archiver_messages', 'archiver_message', __('Permission denied.', 'archiver'), 'error');
            return;
        }

        // Save performance settings
        $max_queue_size = isset($_POST['archiver_max_queue_size']) ? intval($_POST['archiver_max_queue_size']) : 500;
        $batch_size = isset($_POST['archiver_batch_size']) ? intval($_POST['archiver_batch_size']) : 10;

        $max_queue_size = max(50, min(2000, $max_queue_size)); // Limit between 50-2000
        $batch_size = max(1, min(50, $batch_size)); // Limit between 1-50

        update_option('archiver_max_queue_size', $max_queue_size);
        update_option('archiver_batch_size', $batch_size);

        add_settings_error('archiver_messages', 'archiver_message', __('Performance settings saved successfully.', 'archiver'), 'success');
    }

    private function save_cache_settings() {
        if (!current_user_can('manage_options')) {
            add_settings_error('archiver_messages', 'archiver_message', __('Permission denied.', 'archiver'), 'error');
            return;
        }

        // Save cache settings
        update_option('archiver_cache_enabled', isset($_POST['archiver_cache_enabled']) ? 1 : 0);

        add_settings_error('archiver_messages', 'archiver_message', __('Cache settings saved successfully.', 'archiver'), 'success');
    }

    private function save_settings() {
        if (!current_user_can('manage_options')) {
            add_settings_error('archiver_messages', 'archiver_message', __('Permission denied.', 'archiver'), 'error');
            return;
        }

        // This method is kept for compatibility, but actual settings are handled in separate methods
        add_settings_error('archiver_messages', 'archiver_message', __('Settings saved successfully.', 'archiver'), 'success');
    }

    private function save_services_settings() {
        if (!current_user_can('manage_options')) {
            add_settings_error('archiver_messages', 'archiver_message', __('Permission denied.', 'archiver'), 'error');
            return;
        }

        $services = isset($_POST['archiver_services']) ? $_POST['archiver_services'] : array();
        $primary_service = isset($_POST['archiver_primary_service']) ? sanitize_text_field($_POST['archiver_primary_service']) : 'wenpai';

        // Ensure at least one service is enabled
        if (empty($services)) {
            add_settings_error('archiver_messages', 'archiver_message', __('Please enable at least one archive service.', 'archiver'), 'error');
            return;
        }

        // Ensure primary service is enabled
        if (!isset($services[$primary_service])) {
            add_settings_error('archiver_messages', 'archiver_message', __('Primary service must be enabled.', 'archiver'), 'error');
            return;
        }

        update_option('archiver_services', $services);
        update_option('archiver_primary_service', $primary_service);

        add_settings_error('archiver_messages', 'archiver_message', __('Archive services saved successfully.', 'archiver'), 'success');
    }

    private function trigger_manual_update() {
        if (!current_user_can('manage_options')) {
            add_settings_error('archiver_messages', 'archiver_message', __('Permission denied.', 'archiver'), 'error');
            return;
        }

        if ($this->archiver && method_exists($this->archiver, 'process_urls_for_update')) {
            $processed = $this->archiver->process_urls_for_update();
            add_settings_error(
                'archiver_messages',
                'archiver_message',
                sprintf(__('Processing started for %d URLs.', 'archiver'), $processed),
                'success'
            );
        } else {
            add_settings_error('archiver_messages', 'archiver_message', __('Manual update function not available.', 'archiver'), 'error');
        }
    }
}
