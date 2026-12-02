<?php
/**
 * WP Archiver Cron Scheduling and Background URL Updates Trait
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Archiver_Cron_Trait {
    public function setup_cron() {
        // Add custom Cron intervals - ensure "hourly" works correctly
        add_filter('cron_schedules', array($this, 'add_custom_cron_intervals'));
        
        // Get current frequency setting
        $frequency = get_option('archiver_update_frequency', 'hourly');
        
        // Check existing scheduled tasks
        $timestamp = wp_next_scheduled('archiver_process_urls');
        
        // If no schedule exists or the last schedule time is more than 24 hours ago, reschedule task
        $last_schedule_time = get_option('archiver_last_schedule_time', 0);
        $schedule_age = time() - $last_schedule_time;
        
        if (!$timestamp || $schedule_age > DAY_IN_SECONDS) {
            // Cancel any existing scheduled tasks
            if ($timestamp) {
                wp_unschedule_event($timestamp, 'archiver_process_urls');
            }
            
            // Ensure no duplicate tasks
            $this->clear_duplicate_cron_tasks('archiver_process_urls');
            
            // Create new scheduled task, add 1-60 seconds random delay
            $offset = mt_rand(1, 60);
            wp_schedule_event(time() + $offset, $frequency, 'archiver_process_urls');
            
            // Record scheduling time
            update_option('archiver_last_schedule_time', time());
            
            // Record next run time for immediate display
            $this->update_next_run_display_time();
            
            // Debug log
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('[WP Archiver] Rescheduled process_urls task with frequency: ' . $frequency);
            }
        }
        
        add_action('archiver_process_urls', array($this, 'process_urls_for_update'));
    }

    /**
     * Add custom Cron intervals - ensure "hourly" and other intervals work as expected
     */
    public function add_custom_cron_intervals($schedules) {
        // Add 15-minute interval for high-frequency scenarios
        $schedules['minutes_15'] = array(
            'interval' => 15 * MINUTE_IN_SECONDS,
            'display' => __('Every 15 Minutes', 'archiver')
        );
        
        // Add 30-minute interval for medium-frequency scenarios
        $schedules['minutes_30'] = array(
            'interval' => 30 * MINUTE_IN_SECONDS,
            'display' => __('Every 30 Minutes', 'archiver')
        );
        
        // Ensure hourly interval exists and is clearly defined
        $schedules['exact_hourly'] = array(
            'interval' => HOUR_IN_SECONDS,
            'display' => __('Exactly Every Hour', 'archiver')
        );
        
        return $schedules;
    }

    // Process URL updates
    public function process_urls_for_update() {
        $urls = get_option('archiver_urls_to_update', array());
        if (empty($urls)) {
            $this->update_run_times();
            return 0;
        }

        $batch_size = get_option('archiver_batch_size', 10);
        $batch = array_splice($urls, 0, $batch_size);

        foreach ($batch as $url) {
            if (is_array($url) && isset($url['url'])) {
                $url = $url['url'];
            }
            wp_schedule_single_event(time() + rand(5, 30), 'archiver_fetch_single_url', array($url));
        }

        update_option('archiver_urls_to_update', $urls);
        
        // Update run times
        $this->update_run_times();
        
        return count($batch);
    }

    /**
     * Update run time records - use UTC timestamps for internal storage
     */
    private function update_run_times() {
        // Record last run time using UTC time
        $now_utc = time();
        update_option('archiver_last_run_timestamp', $now_utc);
        
        // Also store a formatted version using site's timezone for direct display
        update_option('archiver_last_run', $this->get_formatted_schedule_time($now_utc));
        
        // Calculate and record next run time
        $next_run = wp_next_scheduled('archiver_process_urls');
        if ($next_run) {
            update_option('archiver_next_run_timestamp', $next_run);
            update_option('archiver_next_run_display', $this->get_formatted_schedule_time($next_run));
        }
        
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[WP Archiver] Run times updated. Last run: ' . date('Y-m-d H:i:s', $now_utc) . ', Next run timestamp: ' . ($next_run ?: 'none'));
        }
    }

    public function fetch_single_url_background($url) {
        $enabled_services = get_option('archiver_services', array('wenpai' => true));

        foreach ($enabled_services as $service_id => $enabled) {
            if ($enabled) {
                // Fetch and cache snapshots
                if ($this->cache && method_exists($this->cache, 'fetch_and_cache_snapshots')) {
                    $this->cache->fetch_and_cache_snapshots($url, $service_id);
                }
            }
        }
    }

    /**
     * Fixed Cron task rescheduling method
     */
    public function reschedule_cron_task($frequency) {
        // Convert to exact interval if hourly is specified
        if ($frequency === 'hourly') {
            $frequency = 'exact_hourly';
        }
        
        // Ensure frequency is valid
        $valid_frequencies = array('minutes_15', 'minutes_30', 'exact_hourly', 'hourly', 'twicedaily', 'daily', 'weekly');
        if (!in_array($frequency, $valid_frequencies)) {
            $frequency = 'hourly'; // Default to hourly
        }
        
        // Cancel all existing tasks
        $timestamp = wp_next_scheduled('archiver_process_urls');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'archiver_process_urls');
        }
        
        // Ensure any duplicate tasks are cleaned up
        $this->clear_duplicate_cron_tasks('archiver_process_urls');
        
        // Create new task, add 1-60 seconds random delay
        $offset = mt_rand(1, 60);
        wp_schedule_event(time() + $offset, $frequency, 'archiver_process_urls');
        
        // Record scheduling time
        update_option('archiver_last_schedule_time', time());
        
        // Update displayed next run time to immediately update UI
        $this->update_next_run_display_time();
        
        // Debug log
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[WP Archiver] Cron task rescheduled with frequency: ' . $frequency);
        }
    }

    /**
     * Update next run display time
     */
    private function update_next_run_display_time() {
        $next_run = wp_next_scheduled('archiver_process_urls');
        if ($next_run) {
            // Save original timestamp and formatted display time
            update_option('archiver_next_run_timestamp', $next_run);
            update_option('archiver_next_run_display', $this->get_formatted_schedule_time($next_run));
        } else {
            delete_option('archiver_next_run_timestamp');
            delete_option('archiver_next_run_display');
        }
    }

    /**
     * Clear duplicate Cron tasks
     */
    private function clear_duplicate_cron_tasks($hook) {
        $crons = _get_cron_array();
        $found = false;
        
        if (empty($crons)) {
            return false;
        }
        
        foreach ($crons as $timestamp => $cron) {
            if (isset($cron[$hook])) {
                foreach ($cron[$hook] as $key => $event) {
                    if ($found) {
                        // Already found one event, delete other duplicates
                        wp_unschedule_event($timestamp, $hook, $event['args']);
                    } else {
                        // First time finding an event
                        $found = true;
                    }
                }
            }
        }
        
        return $found;
    }
    
    /**
     * Get formatted schedule time (fix timezone issues)
     */
    public function get_formatted_schedule_time($timestamp) {
        if (!$timestamp) {
            return __('Not scheduled', 'archiver');
        }
        
        // Get WordPress timezone settings
        $timezone_string = get_option('timezone_string');
        $gmt_offset = get_option('gmt_offset');
        
        try {
            if ($timezone_string) {
                // Use timezone string
                $timezone = new DateTimeZone($timezone_string);
                $datetime = new DateTime('@' . $timestamp);  // Create GMT time using @ symbol
                $datetime->setTimezone($timezone);           // Convert to local timezone
                return $datetime->format(get_option('date_format') . ' ' . get_option('time_format'));
            } else if (!empty($gmt_offset)) {
                // Use GMT offset
                $local_timestamp = $timestamp + ($gmt_offset * HOUR_IN_SECONDS);
                return date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $local_timestamp);
            }
        } catch (Exception $e) {
            // Log debug info on error
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('[WP Archiver] Time formatting error: ' . $e->getMessage());
            }
        }
        
        // Default fallback
        return date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $timestamp);
    }
}
