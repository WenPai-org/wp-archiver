<?php
/**
 * WP Archiver Cache Management System - Fixed Version
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/cache/trait-archiver-cache-storage.php';
require_once __DIR__ . '/cache/trait-archiver-cache-fetcher.php';
require_once __DIR__ . '/cache/trait-archiver-cache-maintenance.php';

class Archiver_Cache {

    use Archiver_Cache_Storage_Trait;
    use Archiver_Cache_Fetcher_Trait;
    use Archiver_Cache_Maintenance_Trait;

    private $table_name;
    private $cache_durations = [
        'hot' => HOUR_IN_SECONDS,
        'warm' => DAY_IN_SECONDS,
        'cold' => WEEK_IN_SECONDS,
        'frozen' => MONTH_IN_SECONDS
    ];

    // Service-specific cache prefix
    private $cache_prefix = 'archiver_';

    // Batch processing optimization
    private $batch_size = 10;
    private $max_retries = 3;

    public function __construct() {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'archiver_cache';
        $this->batch_size = get_option('archiver_batch_size', 10);
    }

    /**
     * Get available services with fallback
     */
    private function get_available_services() {
        if (defined('ARCHIVER_SERVICES') && is_array(ARCHIVER_SERVICES)) {
            return ARCHIVER_SERVICES;
        }

        // Fallback services if constant is not defined
        return array(
            'wenpai' => array(
                'name' => 'WenPai Archive',
                'save_url' => 'https://web.wenpai.net/save/',
                'fetch_url' => 'https://web.wenpai.net/cdx/',
                'view_url' => 'https://web.wenpai.net/web/',
                'enabled' => true
            ),
            'wayback' => array(
                'name' => 'Internet Archive',
                'save_url' => 'https://web.archive.org/save/',
                'fetch_url' => 'https://web.archive.org/cdx/search/cdx',
                'view_url' => 'https://web.archive.org/web/',
                'enabled' => true
            ),
            'archive_today' => array(
                'name' => 'Archive.today',
                'save_url' => 'https://archive.today/?run=1&url=',
                'fetch_url' => 'https://archive.today/',
                'view_url' => 'https://archive.today/',
                'enabled' => false
            )
        );
    }
}

// Register cleanup task
add_action('archiver_cleanup_cache', function() {
    if (class_exists('Archiver_Cache')) {
        $cache = new Archiver_Cache();
        $cleaned = $cache->cleanup_expired_cache();

        if ($cleaned > 0 && defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[WP Archiver] Cleaned ' . $cleaned . ' expired cache entries');
        }

        // Optimize table once a week
        if (date('w') == 0) { // Sunday
            $cache->optimize_cache_table();
        }
    }
});
