<?php
/**
 * WP Archiver AJAX and REST API Handlers Trait
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Archiver_Ajax_Rest_Trait {
    // AJAX handler methods
    public function ajax_get_snapshots() {
        check_ajax_referer('archiver_immediate_snapshot', '_ajax_nonce');

        $url = isset($_POST['url']) ? esc_url_raw($_POST['url']) : '';
        $service = isset($_POST['service']) ? sanitize_text_field($_POST['service']) : null;

        if (empty($url)) {
            wp_send_json_error(['message' => __('Invalid URL', 'archiver')]);
        }

        // Debug logging
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[WP Archiver] Getting snapshots for URL: ' . $url . ' Service: ' . $service);
        }

        $snapshots = array();
        if ($this->cache && method_exists($this->cache, 'get_snapshots')) {
            $snapshots = $this->cache->get_snapshots($url, $service);
        }

        if (!empty($snapshots)) {
            $html = $this->format_snapshots_html($snapshots, $service);
            wp_send_json_success(['html' => $html, 'count' => count($snapshots)]);
        } else {
            $urls_to_update = get_option('archiver_urls_to_update', array());
            $message = in_array($url, $urls_to_update)
                ? __('No archives yet. A snapshot request has been scheduled.', 'archiver')
                : __('There are no archives of this URL.', 'archiver');

            wp_send_json_success(['html' => '<p class="archiver-no-snapshots">' . esc_html($message) . '</p>', 'count' => 0]);
        }
    }

    public function ajax_immediate_snapshot() {
        if (!check_ajax_referer('archiver_immediate_snapshot', '_ajax_nonce', false)) {
            wp_send_json_error(['message' => __('Security check failed.', 'archiver')], 403);
        }

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(['message' => __('Permission denied.', 'archiver')], 403);
        }

        $url = isset($_POST['url']) ? esc_url_raw($_POST['url']) : '';
        $service = isset($_POST['service']) ? sanitize_text_field($_POST['service']) : null;

        if (empty($url)) {
            wp_send_json_error(['message' => __('Invalid URL.', 'archiver')], 400);
        }

        // Debug logging
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[WP Archiver] Triggering snapshot for URL: ' . $url . ' Service: ' . $service);
        }

        // Add URL to high-priority queue
        if ($this->cache && method_exists($this->cache, 'queue_for_update')) {
            if ($service) {
                $this->cache->queue_for_update($url, $service, true);
            } else {
                // Add to queue for all enabled services
                $enabled_services = get_option('archiver_services', array('wenpai' => true));
                foreach ($enabled_services as $service_id => $enabled) {
                    if ($enabled) {
                        $this->cache->queue_for_update($url, $service_id, true);
                    }
                }
            }
        }

        // Schedule an immediate event to process high-priority queue
        if (!wp_next_scheduled('archiver_process_priority_queue')) {
            wp_schedule_single_event(time() + 5, 'archiver_process_priority_queue');
        }

        wp_send_json_success([
            'message' => __('Snapshot request submitted and will be processed shortly.', 'archiver'),
            'refresh' => true
        ]);
    }

    public function ajax_check_cache_update() {
        check_ajax_referer('archiver_immediate_snapshot', '_ajax_nonce');

        $url = isset($_POST['url']) ? esc_url_raw($_POST['url']) : '';
        $service = isset($_POST['service']) ? sanitize_text_field($_POST['service']) : null;

        if (empty($url)) {
            wp_send_json_error();
        }

        $snapshots = array();
        if ($this->cache && method_exists($this->cache, 'get_snapshots')) {
            $snapshots = $this->cache->get_snapshots($url, $service, true); // Force refresh
        }

        wp_send_json_success([
            'has_update' => !empty($snapshots),
            'count' => count($snapshots),
            'html' => $this->format_snapshots_html($snapshots, $service)
        ]);
    }

    private function format_snapshots_html($snapshots, $service = 'wenpai') {
        if (empty($snapshots)) {
            return '';
        }

        $html = '<ul class="archiver-snapshot-list">';
        $date_format = get_option('date_format');
        $time_format = get_option('time_format');
        $service_config = isset($this->services[$service]) ? $this->services[$service] : $this->services['wenpai'];

        foreach (array_slice($snapshots, 0, $this->snapshot_max_count) as $snapshot) {
            $timestamp = isset($snapshot['timestamp']) ? $snapshot['timestamp'] : '';
            $original = isset($snapshot['original']) ? $snapshot['original'] : '';

            if ($timestamp && $original) {
                // Handle different timestamp formats
                if (strlen($timestamp) === 14) {
                    // Format: YYYYMMDDHHMMSS
                    $date_time = substr($timestamp, 0, 4) . '-' .
                                substr($timestamp, 4, 2) . '-' .
                                substr($timestamp, 6, 2) . ' ' .
                                substr($timestamp, 8, 2) . ':' .
                                substr($timestamp, 10, 2) . ':' .
                                substr($timestamp, 12, 2);
                } else {
                    $date_time = $timestamp;
                }

                $snapshot_url = $service_config['view_url'] . $timestamp . '/' . $original;
                $formatted_date = date_i18n($date_format . ' @ ' . $time_format, strtotime($date_time));

                $html .= sprintf(
                    '<li><a href="%s" target="_blank" rel="noopener noreferrer">%s</a></li>',
                    esc_url($snapshot_url),
                    esc_html($formatted_date)
                );
            }
        }

        $html .= '</ul>';

        // Add view all link
        $view_all_url = $service_config['view_url'] . '*/' . (isset($snapshots[0]['original']) ? $snapshots[0]['original'] : '');
        $html .= '<p class="archiver-view-all">';
        $html .= sprintf(
            '<a href="%s" target="_blank" rel="noopener noreferrer">%s <span class="dashicons dashicons-external"></span></a>',
            esc_url($view_all_url),
            __('View all snapshots', 'archiver')
        );
        $html .= '</p>';

        return $html;
    }

    // REST API
    public function register_rest_routes() {
        register_rest_route('archiver/v1', '/trigger-snapshot', [
            'methods' => 'POST',
            'callback' => array($this, 'rest_trigger_snapshot'),
            'permission_callback' => function() {
                return current_user_can('edit_posts');
            },
            'args' => array(
                'url' => array(
                    'required' => true,
                    'sanitize_callback' => 'esc_url_raw'
                ),
                'service' => array(
                    'required' => false,
                    'sanitize_callback' => 'sanitize_text_field'
                )
            )
        ]);

        register_rest_route('archiver/v1', '/get-snapshots', [
            'methods' => 'GET',
            'callback' => array($this, 'rest_get_snapshots'),
            'permission_callback' => function() {
                return current_user_can('edit_posts');
            },
            'args' => array(
                'url' => array(
                    'required' => true,
                    'sanitize_callback' => 'esc_url_raw'
                ),
                'service' => array(
                    'required' => false,
                    'sanitize_callback' => 'sanitize_text_field'
                )
            )
        ]);
    }

    public function rest_trigger_snapshot($request) {
        $url = $request->get_param('url');
        $service = $request->get_param('service');

        if ($this->cache && method_exists($this->cache, 'queue_for_update')) {
            if ($service) {
                $this->cache->queue_for_update($url, $service, true);
            } else {
                // Queue for all enabled services
                $enabled_services = get_option('archiver_services', array('wenpai' => true));
                foreach ($enabled_services as $service_id => $enabled) {
                    if ($enabled) {
                        $this->cache->queue_for_update($url, $service_id, true);
                    }
                }
            }
        }

        // Schedule processing of high-priority queue
        if (!wp_next_scheduled('archiver_process_priority_queue')) {
            wp_schedule_single_event(time() + 5, 'archiver_process_priority_queue');
        }

        return new WP_REST_Response(array(
            'success' => true,
            'message' => __('Snapshot request recorded.', 'archiver')
        ), 200);
    }

    public function rest_get_snapshots($request) {
        $url = $request->get_param('url');
        $service = $request->get_param('service');

        $snapshots = array();
        if ($this->cache && method_exists($this->cache, 'get_snapshots')) {
            $snapshots = $this->cache->get_snapshots($url, $service);
        }

        return new WP_REST_Response(array(
            'success' => true,
            'snapshots' => $snapshots,
            'count' => count($snapshots)
        ), 200);
    }
}
