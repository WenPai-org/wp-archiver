<?php
/**
 * Archiver Cache snapshot lookup, persistence, and background queue helpers.
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Archiver_Cache_Storage_Trait {

    /**
     * Get snapshot data (supports multiple services)
     */
    public function get_snapshots($url, $service = null, $force_refresh = false) {
        if (!get_option('archiver_cache_enabled', true)) {
            return $this->fetch_from_archive_service($url, $service);
        }

        // If no service specified, use primary service
        if (!$service) {
            $service = get_option('archiver_primary_service', 'wenpai');
        }

        $url_hash = md5($url . '_' . $service);

        // 1. Check memory cache
        if (!$force_refresh) {
            $memory_key = $this->cache_prefix . 'snap_' . $url_hash;
            $cached_data = wp_cache_get($memory_key, 'archiver');

            if ($cached_data !== false) {
                $this->update_access_stats($url_hash, $service);
                return $cached_data;
            }
        }

        // 2. Check database cache
        if (!$force_refresh) {
            $db_cache = $this->get_from_database($url_hash, $service);
            if ($db_cache !== false) {
                $memory_key = $this->cache_prefix . 'snap_' . $url_hash;
                wp_cache_set($memory_key, $db_cache, 'archiver', HOUR_IN_SECONDS);
                return $db_cache;
            }
        }

        // 3. Add to background queue (with service info)
        $this->queue_for_update($url, $service, false);

        // 4. Return stale data or empty array
        return $this->get_stale_data($url_hash, $service) ?: [];
    }

    /**
     * Get cache from database
     */
    private function get_from_database($url_hash, $service = 'wenpai') {
        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->table_name}
            WHERE url_hash = %s AND service = %s AND expires_at > NOW() AND status = 'active'",
            $url_hash, $service
        ));

        if (!$row) {
            return false;
        }

        $this->update_access_stats($url_hash, $service);
        $data = maybe_unserialize($row->snapshot_data);

        // Promote cache level based on access frequency
        if ($row->api_calls_saved > 10 && $row->cache_type !== 'hot') {
            $this->promote_cache($url_hash, $service, 'hot');
        }

        return $data;
    }

    /**
     * Get stale data
     */
    private function get_stale_data($url_hash, $service = 'wenpai') {
        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT snapshot_data FROM {$this->table_name}
            WHERE url_hash = %s AND service = %s
            ORDER BY created_at DESC
            LIMIT 1",
            $url_hash, $service
        ));

        return $row ? maybe_unserialize($row->snapshot_data) : false;
    }

    /**
     * Save snapshot data
     */
    public function save_snapshots($url, $snapshots, $service = 'wenpai') {
        global $wpdb;

        $url_hash = md5($url . '_' . $service);
        $cache_type = $this->determine_cache_type($url);
        $cache_duration = get_option('archiver_cache_duration', $this->cache_durations[$cache_type]);
        $expires_at = date('Y-m-d H:i:s', time() + $cache_duration);

        $data = [
            'url' => $url,
            'url_hash' => $url_hash,
            'service' => $service,
            'snapshot_data' => maybe_serialize($snapshots),
            'snapshot_count' => is_array($snapshots) ? count($snapshots) : 0,
            'cache_type' => $cache_type,
            'expires_at' => $expires_at,
            'last_accessed' => current_time('mysql'),
            'created_at' => current_time('mysql'),
            'status' => 'active'
        ];

        $result = $wpdb->replace($this->table_name, $data);

        if ($result !== false) {
            // Update memory cache
            $memory_key = $this->cache_prefix . 'snap_' . $url_hash;
            wp_cache_set($memory_key, $snapshots, 'archiver', HOUR_IN_SECONDS);

            // Update statistics
            $this->increment_archived_count();
        }

        return $result !== false;
    }

    /**
     * Determine cache type
     */
    private function determine_cache_type($url) {
        // Homepage: hot data
        if ($url === home_url() || $url === home_url('/')) {
            return 'hot';
        }

        $post_id = url_to_postid($url);
        if ($post_id) {
            $post = get_post($post_id);
            if ($post) {
                $days_old = (time() - strtotime($post->post_date)) / DAY_IN_SECONDS;

                if ($days_old < 7) return 'hot';
                elseif ($days_old < 30) return 'warm';
                elseif ($days_old < 365) return 'cold';
            }
        }

        return 'frozen';
    }

    /**
     * Add to update queue (supports multiple services)
     */
    public function queue_for_update($url, $service = null, $priority = false) {
        $queue = get_option('archiver_background_queue', []);

        // If no service specified, use all enabled services
        if (!$service) {
            $enabled_services = get_option('archiver_services', array('wenpai' => true));
            foreach ($enabled_services as $service_id => $enabled) {
                if ($enabled) {
                    $this->add_to_queue($queue, $url, $service_id, $priority);
                }
            }
        } else {
            $this->add_to_queue($queue, $url, $service, $priority);
        }

        // Limit queue size
        $max_queue_size = get_option('archiver_max_queue_size', 500);
        $queue = array_slice($queue, 0, $max_queue_size);

        update_option('archiver_background_queue', $queue);

        // Trigger background processing
        if (!wp_next_scheduled('archiver_process_background_queue')) {
            wp_schedule_single_event(time() + 10, 'archiver_process_background_queue');
        }
    }

    /**
     * Add single item to queue
     */
    private function add_to_queue(&$queue, $url, $service, $priority) {
        $item = array('url' => $url, 'service' => $service, 'retries' => 0);

        // Check if already exists
        foreach ($queue as $existing) {
            if (is_array($existing) && $existing['url'] === $url && $existing['service'] === $service) {
                return;
            }
        }

        if ($priority) {
            array_unshift($queue, $item);
        } else {
            $queue[] = $item;
        }
    }

    /**
     * Process background queue
     */
    public function process_background_queue() {
        $queue = get_option('archiver_background_queue', []);

        if (empty($queue)) {
            return;
        }

        // Process batch URLs each time
        $batch = array_splice($queue, 0, $this->batch_size);
        $failed_items = array();

        foreach ($batch as $item) {
            if (!is_array($item)) {
                // Compatible with old format
                $item = array('url' => $item, 'service' => 'wenpai', 'retries' => 0);
            }

            $success = $this->fetch_and_cache_snapshots($item['url'], $item['service']);

            if (!$success) {
                $item['retries'] = (isset($item['retries']) ? $item['retries'] : 0) + 1;
                if ($item['retries'] < $this->max_retries) {
                    $failed_items[] = $item;
                } else {
                    $this->increment_failed_count();
                }
            }
        }

        // Re-add failed items to end of queue
        $queue = array_merge($queue, $failed_items);

        // Update queue
        update_option('archiver_background_queue', $queue);

        // Continue scheduling if more items pending
        if (!empty($queue)) {
            wp_schedule_single_event(time() + 30, 'archiver_process_background_queue');
        }
    }
}
