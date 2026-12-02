<?php
/**
 * WP Archiver Admin Statistics and Queue Display Trait
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Archiver_Admin_Stats_Trait {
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

    private function render_statistics_table() {
        $pending_count = count(get_option('archiver_urls_to_update', array()));
        $queue_count = count(get_option('archiver_background_queue', array()));
        $total_archived = get_option('archiver_total_archived', 0);
        $failed_snapshots = get_option('archiver_failed_snapshots', 0);
        
        // Get pre-calculated display times
        $last_run_display = get_option('archiver_last_run', '');
        $next_run_display = get_option('archiver_next_run_display', '');
        
        // Use pre-calculated display times if available
        if (empty($last_run_display)) {
            $last_run_timestamp = get_option('archiver_last_run_timestamp', 0);
            if ($last_run_timestamp && $this->archiver && method_exists($this->archiver, 'get_formatted_schedule_time')) {
                $last_run_display = $this->archiver->get_formatted_schedule_time($last_run_timestamp);
            } else {
                $last_run_display = __('Never', 'archiver');
            }
        }
        
        if (empty($next_run_display)) {
            $next_run = wp_next_scheduled('archiver_process_urls');
            if ($next_run && $this->archiver && method_exists($this->archiver, 'get_formatted_schedule_time')) {
                $next_run_display = $this->archiver->get_formatted_schedule_time($next_run);
            } else {
                $next_run_display = __('Not scheduled', 'archiver');
            }
        }
        
        ?>
        <table class="wp-list-table widefat fixed">
            <thead>
                <tr>
                    <th><?php _e('Metric', 'archiver'); ?></th>
                    <th><?php _e('Value', 'archiver'); ?></th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <th><?php _e('Total Archived', 'archiver'); ?></th>
                    <td><?php echo number_format($total_archived); ?></td>
                </tr>
                <tr>
                    <th><?php _e('Pending URLs', 'archiver'); ?></th>
                    <td><?php echo number_format($pending_count + $queue_count); ?></td>
                </tr>
                <tr>
                    <th><?php _e('Failed Snapshots', 'archiver'); ?></th>
                    <td><?php echo number_format($failed_snapshots); ?></td>
                </tr>
                <tr>
                    <th><?php _e('Last Run', 'archiver'); ?></th>
                    <td><?php echo esc_html($last_run_display); ?></td>
                </tr>
                <tr>
                    <th><?php _e('Next Run', 'archiver'); ?></th>
                    <td><?php echo esc_html($next_run_display); ?></td>
                </tr>
            </tbody>
        </table>
        <?php
    }

    /**
     * Helper method for timezone issues
     */
    private function format_timestamp_with_timezone($timestamp) {
        if (!$timestamp) {
            return __('Not available', 'archiver');
        }
        
        // Get WordPress timezone settings
        $timezone_string = get_option('timezone_string');
        $gmt_offset = get_option('gmt_offset');
        
        try {
            if ($timezone_string) {
                // Use timezone string
                $timezone = new DateTimeZone($timezone_string);
                $datetime = new DateTime('@' . $timestamp);
                $datetime->setTimezone($timezone);
                return $datetime->format(get_option('date_format') . ' ' . get_option('time_format'));
            } else if ($gmt_offset) {
                // Use GMT offset
                $timestamp += $gmt_offset * HOUR_IN_SECONDS;
                return date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $timestamp);
            }
        } catch (Exception $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('[WP Archiver] Date formatting error: ' . $e->getMessage());
            }
        }
        
        // Default fallback to WordPress localized date function
        return date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $timestamp);
    }

    private function render_cache_statistics_inline() {
        // Initialize cache if not already done
        if (!$this->cache) {
            $this->init_cache();
        }

        if (!$this->cache || !method_exists($this->cache, 'get_cache_stats')) {
            return;
        }

        $stats = $this->cache->get_cache_stats();
        if (!$stats) {
            return;
        }

        // Safely get statistics data
        $total_entries = isset($stats->total_entries) ? intval($stats->total_entries) : 0;
        $total_api_saves = isset($stats->total_api_saves) ? intval($stats->total_api_saves) : 0;
        $cache_size = method_exists($this->cache, 'get_cache_size') ? $this->cache->get_cache_size() : 0;
        ?>
        <div style="margin-top: 20px; padding-top: 20px; border-top: 1px solid #ddd;">
            <h3><?php _e('Cache Performance', 'archiver'); ?></h3>
            <table class="wp-list-table widefat fixed">
                <tbody>
                    <tr>
                        <th><?php _e('Cached URLs', 'archiver'); ?></th>
                        <td><?php echo number_format($total_entries); ?></td>
                    </tr>
                    <tr>
                        <th><?php _e('API Calls Saved', 'archiver'); ?></th>
                        <td><?php echo number_format($total_api_saves); ?></td>
                    </tr>
                    <tr>
                        <th><?php _e('Cache Size', 'archiver'); ?></th>
                        <td><?php echo size_format($cache_size); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <?php
    }

    private function display_queue_management() {
        $urls_to_update = get_option('archiver_urls_to_update', array());
        $queue_urls = get_option('archiver_background_queue', array());
        $all_urls = array_merge($urls_to_update, $queue_urls);

        if (empty($all_urls)) {
            echo '<p>' . __('No pending URLs in the queue.', 'archiver') . '</p>';
            return;
        }

        ?>
        <div class="queue-status">
            <p>
                <strong><?php _e('Total Pending:', 'archiver'); ?></strong>
                <?php echo count($all_urls); ?> <?php _e('URLs', 'archiver'); ?>
            </p>

            <form method="post" action="" style="display: inline;">
                <?php wp_nonce_field('archiver_manual_update_action', 'archiver_manual_update_nonce'); ?>
                <button type="submit" name="archiver_trigger_update" value="1" class="button button-primary">
                    <?php _e('Process Queue Now', 'archiver'); ?>
                </button>
            </form>

            <form method="post" action="" style="display: inline;">
                <?php wp_nonce_field('archiver_bulk_actions_action', 'archiver_bulk_actions_nonce'); ?>
                <input type="hidden" name="archiver_bulk_action" value="clear_queue">
                <button type="submit" name="archiver_submit_bulk_action" value="1" class="button"
                        onclick="return confirm('<?php esc_attr_e('Are you sure?', 'archiver'); ?>');">
                    <?php _e('Clear Queue', 'archiver'); ?>
                </button>
            </form>

            <?php if (count($all_urls) <= 20) : ?>
                <div class="queue-list">
                    <ul>
                        <?php foreach ($all_urls as $url) :
                            $display_url = is_array($url) ? $url['url'] : $url;
                        ?>
                            <li><?php echo esc_html($display_url); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php else : ?>
                <details style="margin-top: 10px;">
                    <summary style="cursor: pointer;"><?php _e('Show queue details', 'archiver'); ?></summary>
                    <div class="queue-list">
                        <ul>
                            <?php foreach (array_slice($all_urls, 0, 50) as $url) :
                                $display_url = is_array($url) ? $url['url'] : $url;
                            ?>
                                <li><?php echo esc_html($display_url); ?></li>
                            <?php endforeach; ?>
                            <?php if (count($all_urls) > 50) : ?>
                                <li>... <?php printf(__('and %d more', 'archiver'), count($all_urls) - 50); ?></li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </details>
            <?php endif; ?>
        </div>
        <?php
    }
}
