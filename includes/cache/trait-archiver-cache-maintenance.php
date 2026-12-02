<?php
/**
 * Archiver Cache stats, promotion, cleanup, preheating, optimization, and health checks.
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Archiver_Cache_Maintenance_Trait {

    /**
     * Update access statistics
     */
    private function update_access_stats($url_hash, $service = 'wenpai') {
        global $wpdb;

        $wpdb->query($wpdb->prepare(
            "UPDATE {$this->table_name}
            SET last_accessed = NOW(),
                api_calls_saved = api_calls_saved + 1
            WHERE url_hash = %s AND service = %s",
            $url_hash, $service
        ));
    }

    /**
     * Promote cache level
     */
    private function promote_cache($url_hash, $service, $new_type) {
        global $wpdb;

        $cache_duration = get_option('archiver_cache_duration', $this->cache_durations[$new_type]);
        $new_expires = date('Y-m-d H:i:s', time() + $cache_duration);

        $wpdb->update(
            $this->table_name,
            [
                'cache_type' => $new_type,
                'expires_at' => $new_expires
            ],
            ['url_hash' => $url_hash, 'service' => $service]
        );
    }

    /**
     * Clean expired cache
     */
    public function cleanup_expired_cache() {
        global $wpdb;

        // Keep data from last 30 days, even if expired
        $cutoff_date = date('Y-m-d H:i:s', time() - (30 * DAY_IN_SECONDS));

        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM {$this->table_name}
            WHERE expires_at < %s AND created_at < %s",
            current_time('mysql'), $cutoff_date
        ));

        // Clean orphaned memory cache
        wp_cache_flush_group('archiver');

        return $deleted;
    }

    /**
     * Get cache statistics
     */
    public function get_cache_stats() {
        global $wpdb;

        $stats = $wpdb->get_row(
            "SELECT
                COUNT(*) as total_entries,
                SUM(CASE WHEN api_calls_saved IS NOT NULL THEN api_calls_saved ELSE 0 END) as total_api_saves,
                SUM(CASE WHEN cache_type = 'hot' THEN 1 ELSE 0 END) as hot_entries,
                SUM(CASE WHEN cache_type = 'warm' THEN 1 ELSE 0 END) as warm_entries,
                SUM(CASE WHEN cache_type = 'cold' THEN 1 ELSE 0 END) as cold_entries,
                SUM(CASE WHEN cache_type = 'frozen' THEN 1 ELSE 0 END) as frozen_entries,
                COUNT(DISTINCT service) as services_used
            FROM {$this->table_name}
            WHERE status = 'active'"
        );

        // Add service-level statistics
        if ($stats) {
            $stats->service_stats = $wpdb->get_results(
                "SELECT service, COUNT(*) as count, SUM(CASE WHEN api_calls_saved IS NOT NULL THEN api_calls_saved ELSE 0 END) as saves
                FROM {$this->table_name}
                WHERE status = 'active'
                GROUP BY service"
            );
        }

        return $stats;
    }

    /**
     * Preheat cache
     */
    public function preheat_cache($post_types = null) {
        if (!$post_types) {
            $post_types = get_option('archiver_post_types', ['post', 'page']);
        }

        $posts = get_posts([
            'post_type' => $post_types,
            'post_status' => 'publish',
            'posts_per_page' => 50,
            'date_query' => [
                'after' => '30 days ago'
            ],
            'orderby' => 'modified',
            'order' => 'DESC',
            'fields' => 'ids'
        ]);

        $enabled_services = get_option('archiver_services', array('wenpai' => true));
        $count = 0;

        foreach ($posts as $post_id) {
            $url = get_permalink($post_id);
            if ($url) {
                foreach ($enabled_services as $service_id => $enabled) {
                    if ($enabled) {
                        $this->queue_for_update($url, $service_id);
                        $count++;
                    }
                }
            }
        }

        return $count;
    }

    /**
     * Get cache size
     */
    public function get_cache_size() {
        global $wpdb;

        $result = $wpdb->get_var(
            "SELECT ROUND(((data_length + index_length)), 2) as size
            FROM information_schema.TABLES
            WHERE table_schema = '" . DB_NAME . "'
            AND table_name = '" . $this->table_name . "'"
        );

        return $result ? $result : 0;
    }

    /**
     * Optimize cache table
     */
    public function optimize_cache_table() {
        global $wpdb;

        // Optimize table
        $wpdb->query("OPTIMIZE TABLE {$this->table_name}");

        // Update statistics
        $wpdb->query("ANALYZE TABLE {$this->table_name}");
    }

    /**
     * Increment archived count
     */
    private function increment_archived_count() {
        $count = get_option('archiver_total_archived', 0);
        update_option('archiver_total_archived', $count + 1);
    }

    /**
     * Increment failed count
     */
    private function increment_failed_count() {
        $count = get_option('archiver_failed_snapshots', 0);
        update_option('archiver_failed_snapshots', $count + 1);
    }

    /**
     * Get service health status
     */
    public function get_service_health($service = null) {
        global $wpdb;

        $where = $service ? $wpdb->prepare(" AND service = %s", $service) : "";

        $result = $wpdb->get_row(
            "SELECT
                COUNT(*) as total_attempts,
                SUM(CASE WHEN snapshot_count > 0 THEN 1 ELSE 0 END) as successful,
                AVG(CASE WHEN api_calls_saved IS NOT NULL THEN api_calls_saved ELSE 0 END) as avg_saves
            FROM {$this->table_name}
            WHERE created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)" . $where
        );

        if ($result && $result->total_attempts > 0) {
            $result->success_rate = round(($result->successful / $result->total_attempts) * 100, 2);
        }

        return $result;
    }
}
