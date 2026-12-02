<?php
/**
 * WP Archiver Snapshot Triggers and Priority Queue Processing Trait
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Archiver_Queue_Trait {
    // Trigger snapshots - modified to async mode
    public function trigger_post_snapshot($post_id) {
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return;
        }

        $post = get_post($post_id);
        if (!$post || $post->post_status !== 'publish') {
            return;
        }

        $allowed_post_types = get_option('archiver_post_types', array('post', 'page'));
        if (!in_array($post->post_type, $allowed_post_types)) {
            return;
        }

        $url = get_permalink($post_id);
        $this->trigger_url_snapshot($url);
    }

    public function trigger_term_snapshot($term_id, $tt_id, $taxonomy) {
        $url = get_term_link($term_id, $taxonomy);
        if (!is_wp_error($url)) {
            $this->trigger_url_snapshot($url);
        }
    }

    public function trigger_user_snapshot($user_id) {
        $url = get_author_posts_url($user_id);
        $this->trigger_url_snapshot($url);
    }

    /**
     * Optimized URL snapshot trigger method - changed to use async queue
     */
    public function trigger_url_snapshot($url) {
        if (empty($url)) {
            return;
        }

        // Create a high-priority queue item
        $priority = get_option('archiver_archive_on_publish', true) ? 'high' : 'normal';
        
        // Add to queue regardless of immediate archiving setting
        if ($this->cache && method_exists($this->cache, 'queue_for_update')) {
            // Add to cache queue
            $enabled_services = get_option('archiver_services', array('wenpai' => true));
            foreach ($enabled_services as $service_id => $enabled) {
                if ($enabled) {
                    $this->cache->queue_for_update($url, $service_id, ($priority === 'high'));
                }
            }
        } else {
            // Fall back to simple queue if cache class unavailable
            $existing = get_option('archiver_urls_to_update', array());
            if (!is_array($existing)) {
                $existing = array();
            }
            
            $existing[] = array(
                'url' => $url,
                'priority' => $priority,
                'added' => time()
            );
            update_option('archiver_urls_to_update', array_unique($existing));
        }
        
        // If immediate archiving is enabled, schedule a near-term single event to process the high-priority queue
        if ($priority === 'high' && !wp_next_scheduled('archiver_process_priority_queue')) {
            wp_schedule_single_event(time() + 5, 'archiver_process_priority_queue');
        }
    }

    /**
     * Process high-priority queue
     */
    public function process_priority_queue() {
        // First get the background queue
        $background_queue = get_option('archiver_background_queue', array());
        if (!is_array($background_queue)) {
            $background_queue = array();
        }
        
        // Find high-priority items added within the last 10 minutes
        $priority_items = array();
        $regular_items = array();
        $current_time = time();
        $cutoff_time = $current_time - (10 * MINUTE_IN_SECONDS);
        
        foreach ($background_queue as $item) {
            // Check if it's an array and has an 'added' field
            if (is_array($item) && isset($item['added']) && $item['added'] > $cutoff_time) {
                $priority_items[] = $item;
            } else {
                $regular_items[] = $item;
            }
        }
        
        // Process only up to 5 high-priority items
        $batch_size = min(5, count($priority_items));
        if ($batch_size === 0) {
            return; // No high-priority items to process
        }
        
        // Remove items to be processed from the queue
        $batch = array_slice($priority_items, 0, $batch_size);
        $remaining_priority_items = array_slice($priority_items, $batch_size);
        
        // Update queue
        update_option('archiver_background_queue', array_merge($regular_items, $remaining_priority_items));
        
        // Process high-priority items
        foreach ($batch as $item) {
            if (is_array($item)) {
                $url = isset($item['url']) ? $item['url'] : (is_string($item) ? $item : '');
                $service = isset($item['service']) ? $item['service'] : null;
                
                if (!empty($url)) {
                    // Process archive request asynchronously
                    $this->schedule_nonblocking_archive($url, $service);
                }
            } else if (is_string($item)) {
                // Handle old format queue items
                $this->schedule_nonblocking_archive($item);
            }
        }
        
        // If more high-priority items remain, schedule another processing run
        if (count($remaining_priority_items) > 0) {
            wp_schedule_single_event(time() + 30, 'archiver_process_priority_queue');
        }
    }

    /**
     * Schedule non-blocking archive request
     */
    private function schedule_nonblocking_archive($url, $service = null) {
        $enabled_services = get_option('archiver_services', array('wenpai' => true));
        
        foreach ($enabled_services as $service_id => $enabled) {
            if ($enabled && (!$service || $service === $service_id)) {
                // Register separate events for each service to avoid processing multiple services in the same request
                if (!wp_next_scheduled('archiver_trigger_single_service', array($url, $service_id))) {
                    wp_schedule_single_event(time() + rand(5, 15), 'archiver_trigger_single_service', array($url, $service_id));
                }
            }
        }
    }

    /**
     * Trigger single service archive - executed in a separate WP-Cron request
     */
    public function trigger_single_service_archive($url, $service) {
        if (!isset($this->services[$service])) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('[WP Archiver] Service not found: ' . $service);
            }
            return false;
        }

        $service_config = $this->services[$service];
        $save_url = $service_config['save_url'] . urlencode($url);

        $response = wp_safe_remote_get($save_url, array(
            'timeout' => 15,
            'redirection' => 2,
            'sslverify' => true,
            'headers' => array(
                'User-Agent' => 'WP-Archiver/' . ARCHIVER_VERSION . ' (WordPress/' . get_bloginfo('version') . ')'
            )
        ));

        $success = !is_wp_error($response) && in_array(wp_remote_retrieve_response_code($response), array(200, 201, 202));

        // Debug logging
        if (defined('WP_DEBUG') && WP_DEBUG) {
            if ($success) {
                error_log('[WP Archiver] Successfully triggered ' . $service . ' for: ' . $url);
            } else {
                $error_msg = is_wp_error($response) ? $response->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code($response);
                error_log('[WP Archiver] Failed to trigger ' . $service . ' for: ' . $url . ' - ' . $error_msg);
            }
        }

        // Update cache
        if ($success && $this->cache && method_exists($this->cache, 'fetch_and_cache_snapshots')) {
            // Wait a moment before refreshing the cache to give the archive service time to process
            wp_schedule_single_event(time() + 60, 'archiver_fetch_single_url', array($url));
        }

        return $success;
    }

    /**
     * Old synchronous archive call method - kept for compatibility but no longer used directly
     */
    private function trigger_archive_service($url, $service = 'wenpai') {
        if (!isset($this->services[$service])) {
            return false;
        }

        // Convert this operation to a non-blocking call
        if (!wp_next_scheduled('archiver_trigger_single_service', array($url, $service))) {
            wp_schedule_single_event(time() + 1, 'archiver_trigger_single_service', array($url, $service));
        }
        
        return true;
    }
}
