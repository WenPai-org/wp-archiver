<?php
/**
 * WP Archiver Admin Page HTML Rendering Trait
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Archiver_Admin_Page_Trait {
    public function render_admin_page() {
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'archiver'));
        }

        // Get services - handle case where constant might not be defined
        $archiver_services = $this->get_available_services();

        $post_types = get_post_types(array('public' => true), 'objects');
        $selected_post_types = get_option('archiver_post_types', array('post', 'page'));
        $cache_enabled = get_option('archiver_cache_enabled', true);
        $selected_services = get_option('archiver_services', array('wenpai' => true));
        $primary_service = get_option('archiver_primary_service', 'wenpai');
        $auto_archive = get_option('archiver_auto_archive', true);
        $archive_on_publish = get_option('archiver_archive_on_publish', true);
        $max_queue_size = get_option('archiver_max_queue_size', 500);
        $batch_size = get_option('archiver_batch_size', 10);
        $update_frequency = get_option('archiver_update_frequency', 'hourly');
        ?>
        <div class="wrap archiver-admin-wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?>
                <span class="archiver-version"><?php printf(esc_html__('Version: %s', 'archiver'), esc_html(ARCHIVER_VERSION)); ?></span>
                <a href="https://sharecms.com/document/wp-archiver" target="_blank" class="button button-secondary" style="margin-left: 10px;"><?php esc_html_e('Document', 'archiver'); ?></a>
                <a href="https://sharecms.com/forums/" target="_blank" class="button button-secondary"><?php esc_html_e('Support', 'archiver'); ?></a>
            </h1>

            <?php settings_errors('archiver_messages'); ?>

            <!-- Archive Services Card -->
            <div class="card">
                <h2><?php _e('Archive Services', 'archiver'); ?></h2>
                <span id="service-status" class="notice" style="display:none; margin-top: 10px;"></span>
                <p><?php _e('Configure which archive services to use for your content.', 'archiver'); ?></p>

                <form method="post" action="">
                    <?php wp_nonce_field('archiver_services_action', 'archiver_services_nonce'); ?>

                    <div class="archiver-services-wrapper">
                        <table class="wp-list-table widefat fixed">
                            <thead>
                                <tr>
                                    <th><?php _e('Service', 'archiver'); ?></th>
                                    <th><?php _e('Status', 'archiver'); ?></th>
                                    <th><?php _e('Enabled', 'archiver'); ?></th>
                                    <th><?php _e('Primary', 'archiver'); ?></th>
                                    <th><?php _e('Actions', 'archiver'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($archiver_services as $service_id => $service) : ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo esc_html($service['name']); ?></strong>
                                        </td>
                                        <td>
                                            <span class="service-status" id="status-<?php echo esc_attr($service_id); ?>">
                                                <span class="status-dot"></span>
                                                <span class="status-text"><?php _e('Checking...', 'archiver'); ?></span>
                                            </span>
                                        </td>
                                        <td>
                                            <label class="switch">
                                                <input type="checkbox"
                                                       name="archiver_services[<?php echo esc_attr($service_id); ?>]"
                                                       value="1"
                                                       <?php checked(isset($selected_services[$service_id]) && $selected_services[$service_id]); ?> />
                                                <span class="slider"></span>
                                            </label>
                                        </td>
                                        <td>
                                            <label>
                                                <input type="radio"
                                                       name="archiver_primary_service"
                                                       value="<?php echo esc_attr($service_id); ?>"
                                                       <?php checked($primary_service, $service_id); ?> />
                                            </label>
                                        </td>
                                        <td>
                                            <button type="button" class="button button-small test-service"
                                                    data-service="<?php echo esc_attr($service_id); ?>">
                                                <?php _e('Test Connection', 'archiver'); ?>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <p class="submit">
                        <button type="submit" name="archiver_services_submit" value="1" class="button button-primary">
                            <?php _e('Save Services', 'archiver'); ?>
                        </button>
                    </p>
                </form>
            </div>

            <!-- General Settings Card -->
            <div class="card">
                <h2><?php _e('General Settings', 'archiver'); ?></h2>
                <span id="settings-status" class="notice" style="display:none; margin-top: 10px;"></span>
                <p><?php _e('Configure automatic archiving and content types.', 'archiver'); ?></p>

                <div class="archiver-settings-tabs">
                    <button type="button" class="settings-tab active" data-tab="queue-management">
                        <?php _e('Queue Management', 'archiver'); ?>
                    </button>
                    <button type="button" class="settings-tab" data-tab="content-types">
                        <?php _e('Content Types', 'archiver'); ?>
                    </button>
                    <button type="button" class="settings-tab" data-tab="automation">
                        <?php _e('Automation', 'archiver'); ?>
                    </button>
                    <button type="button" class="settings-tab" data-tab="cache-setting">
                        <?php _e('Cache Settings', 'archiver'); ?>
                    </button>
                    <button type="button" class="settings-tab" data-tab="performance">
                        <?php _e('Performance', 'archiver'); ?>
                    </button>
                </div>

                <!-- Queue Management Tab -->
                <div class="settings-section" data-section="queue-management">
                    <h3><?php _e('Queue Management', 'archiver'); ?></h3>
                    <p><?php _e('View and manage the archive queue.', 'archiver'); ?></p>
                    <?php $this->display_queue_management(); ?>

                    <!-- Tools -->
                    <h3><?php _e('Archive Tools', 'archiver'); ?></h3>
                    <span id="tools-status" class="notice" style="display:none; margin-top: 10px;"></span>
                    <p><?php _e('Bulk archive operations and manual archiving.', 'archiver'); ?></p>

                    <div class="archiver-tools-grid">
                        <div class="tool-section">
                            <h4><?php _e('Bulk Archive', 'archiver'); ?></h4>
                            <form method="post" action="">
                                <?php wp_nonce_field('archiver_bulk_actions_action', 'archiver_bulk_actions_nonce'); ?>
                                <select name="archiver_bulk_action" class="regular-text">
                                    <option value=""><?php _e('Select action...', 'archiver'); ?></option>
                                    <option value="archive_all_posts"><?php _e('Archive all published posts', 'archiver'); ?></option>
                                    <option value="archive_recent_posts"><?php _e('Archive posts from last 30 days', 'archiver'); ?></option>
                                    <option value="archive_updated_posts"><?php _e('Archive recently updated posts', 'archiver'); ?></option>
                                </select>
                                <button type="submit" name="archiver_submit_bulk_action" value="1" class="button">
                                    <?php _e('Execute', 'archiver'); ?>
                                </button>
                            </form>
                        </div>

                        <div class="tool-section">
                            <h4><?php _e('Manual Archive', 'archiver'); ?></h4>
                            <form method="post" action="">
                                <?php wp_nonce_field('archiver_manual_archive_action', 'archiver_manual_archive_nonce'); ?>
                                <input type="url"
                                       name="archiver_manual_url"
                                       class="regular-text"
                                       placeholder="<?php esc_attr_e('Enter URL to archive...', 'archiver'); ?>"
                                       required />
                                <button type="submit" name="archiver_manual_archive_submit" value="1" class="button">
                                    <?php _e('Archive', 'archiver'); ?>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Content Types Tab -->
                <div class="settings-section" data-section="content-types" style="display: none;">
                    <h3><?php _e('Post Types to Archive', 'archiver'); ?></h3>
                    <p class="description"><?php _e('Select which content types should be automatically archived.', 'archiver'); ?></p>

                    <form method="post" action="">
                        <?php wp_nonce_field('archiver_settings_action', 'archiver_settings_nonce'); ?>
                        <div style="margin-top: 15px;">
                            <?php foreach ($post_types as $post_type) : ?>
                                <label style="display: block; margin-bottom: 10px;">
                                    <input type="checkbox"
                                           name="archiver_post_types[]"
                                           value="<?php echo esc_attr($post_type->name); ?>"
                                           <?php checked(in_array($post_type->name, $selected_post_types)); ?> />
                                    <?php echo esc_html($post_type->label); ?>
                                    <span style="color: #666;">
                                        (<?php echo esc_html($post_type->name); ?>)
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>

                        <p class="submit">
                            <button type="submit" name="archiver_content_types_submit" value="1" class="button button-primary">
                                <?php _e('Save Content Types', 'archiver'); ?>
                            </button>
                        </p>
                    </form>
                </div>

                <!-- Automation Tab -->
                <div class="settings-section" data-section="automation" style="display: none;">
                    <h3><?php _e('Automation Settings', 'archiver'); ?></h3>

                    <form method="post" action="">
                        <?php wp_nonce_field('archiver_settings_action', 'archiver_settings_nonce'); ?>
                        <table class="form-table">
                            <tr>
                                <th scope="row"><?php _e('Automatic Archiving', 'archiver'); ?></th>
                                <td>
                                    <label class="switch">
                                        <input type="checkbox"
                                               name="archiver_auto_archive"
                                               value="1"
                                               <?php checked($auto_archive); ?> />
                                        <span class="slider"></span>
                                    </label>
                                    <span class="description" style="margin-left: 10px;">
                                        <?php _e('Enable automatic archiving of content', 'archiver'); ?>
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php _e('Archive on Publish', 'archiver'); ?></th>
                                <td>
                                    <label class="switch">
                                        <input type="checkbox"
                                               name="archiver_archive_on_publish"
                                               value="1"
                                               <?php checked($archive_on_publish); ?> />
                                        <span class="slider"></span>
                                    </label>
                                    <span class="description" style="margin-left: 10px;">
                                        <?php _e('Archive immediately when content is published', 'archiver'); ?>
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php _e('Update Frequency', 'archiver'); ?></th>
                                <td>
                                    <select name="archiver_update_frequency">
                                        <option value="minutes_15" <?php selected($update_frequency, 'minutes_15'); ?>>
                                            <?php _e('Every 15 Minutes', 'archiver'); ?>
                                        </option>
                                        <option value="minutes_30" <?php selected($update_frequency, 'minutes_30'); ?>>
                                            <?php _e('Every 30 Minutes', 'archiver'); ?>
                                        </option>
                                        <option value="hourly" <?php selected($update_frequency, 'hourly'); ?>>
                                            <?php _e('Hourly', 'archiver'); ?>
                                        </option>
                                        <option value="twicedaily" <?php selected($update_frequency, 'twicedaily'); ?>>
                                            <?php _e('Twice Daily', 'archiver'); ?>
                                        </option>
                                        <option value="daily" <?php selected($update_frequency, 'daily'); ?>>
                                            <?php _e('Daily', 'archiver'); ?>
                                        </option>
                                        <option value="weekly" <?php selected($update_frequency, 'weekly'); ?>>
                                            <?php _e('Weekly', 'archiver'); ?>
                                        </option>
                                    </select>
                                    <p class="description">
                                        <?php _e('How often should the plugin process pending archives?', 'archiver'); ?>
                                    </p>
                                </td>
                            </tr>
                        </table>

                        <p class="submit">
                            <button type="submit" name="archiver_automation_submit" value="1" class="button button-primary">
                                <?php _e('Save Automation Settings', 'archiver'); ?>
                            </button>
                        </p>
                    </form>
                </div>

                <!-- Performance Tab -->
                <div class="settings-section" data-section="performance" style="display: none;">
                    <h3><?php _e('Performance Settings', 'archiver'); ?></h3>
                    <p><?php _e('Configure queue size and batch processing settings.', 'archiver'); ?></p>

                    <form method="post" action="">
                        <?php wp_nonce_field('archiver_settings_action', 'archiver_settings_nonce'); ?>
                        <table class="form-table">
                            <tr>
                                <th scope="row"><?php _e('Maximum Queue Size', 'archiver'); ?></th>
                                <td>
                                    <input type="number"
                                           name="archiver_max_queue_size"
                                           value="<?php echo esc_attr($max_queue_size); ?>"
                                           min="50"
                                           max="2000"
                                           step="50"
                                           class="small-text" />
                                    <p class="description">
                                        <?php _e('Maximum number of URLs that can be queued for archiving. Higher values use more memory.', 'archiver'); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php _e('Batch Processing Size', 'archiver'); ?></th>
                                <td>
                                    <input type="number"
                                           name="archiver_batch_size"
                                           value="<?php echo esc_attr($batch_size); ?>"
                                           min="1"
                                           max="50"
                                           step="1"
                                           class="small-text" />
                                    <p class="description">
                                        <?php _e('Number of URLs to process at once during scheduled tasks. Higher values process faster but use more resources.', 'archiver'); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php _e('Current Queue Status', 'archiver'); ?></th>
                                <td>
                                    <?php
                                    $pending_count = count(get_option('archiver_urls_to_update', array()));
                                    $queue_count = count(get_option('archiver_background_queue', array()));
                                    $total_pending = $pending_count + $queue_count;
                                    ?>
                                    <strong><?php echo number_format($total_pending); ?></strong> <?php _e('URLs pending', 'archiver'); ?>
                                    <br>
                                    <small>
                                        <?php printf(__('%d in main queue, %d in background queue', 'archiver'), $pending_count, $queue_count); ?>
                                    </small>
                                    <?php if ($total_pending > $max_queue_size * 0.8): ?>
                                        <p style="color: #d63638;">
                                            <strong><?php _e('Warning:', 'archiver'); ?></strong>
                                            <?php _e('Queue is nearly full. Consider increasing the maximum queue size or processing more URLs per batch.', 'archiver'); ?>
                                        </p>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        </table>

                        <p class="submit">
                            <button type="submit" name="archiver_performance_submit" value="1" class="button button-primary">
                                <?php _e('Save Performance Settings', 'archiver'); ?>
                            </button>
                        </p>
                    </form>
                </div>

                <!-- Cache Settings Tab -->
                <div class="settings-section" data-section="cache-setting" style="display: none;">
                    <h3><?php _e('Cache Settings', 'archiver'); ?></h3>
                    <span id="cache-status" class="notice" style="display:none; margin-top: 10px;"></span>
                    <p><?php _e('Configure caching to improve performance.', 'archiver'); ?></p>

                    <form method="post" action="">
                        <?php wp_nonce_field('archiver_settings_action', 'archiver_settings_nonce'); ?>
                        <table class="form-table">
                            <tr>
                                <th scope="row"><?php _e('Enable Cache', 'archiver'); ?></th>
                                <td>
                                    <label class="switch">
                                        <input type="checkbox"
                                               name="archiver_cache_enabled"
                                               value="1"
                                               <?php checked($cache_enabled); ?> />
                                        <span class="slider"></span>
                                    </label>
                                    <span class="description" style="margin-left: 10px;">
                                        <?php _e('Caching reduces API calls and improves page load times', 'archiver'); ?>
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php _e('Cache Actions', 'archiver'); ?></th>
                                <td>
                                    <button type="submit" name="archiver_preheat_cache" value="1" class="button">
                                        <?php _e('Preheat Cache', 'archiver'); ?>
                                    </button>
                                    <button type="submit" name="archiver_clear_cache" value="1" class="button"
                                            onclick="return confirm('<?php esc_attr_e('Are you sure you want to clear all cache?', 'archiver'); ?>');">
                                        <?php _e('Clear Cache', 'archiver'); ?>
                                    </button>
                                    <p class="description">
                                        <?php _e('Preheat cache for recent posts or clear all cached data.', 'archiver'); ?>
                                    </p>
                                </td>
                            </tr>
                        </table>

                        <p class="submit">
                            <button type="submit" name="archiver_cache_submit" value="1" class="button button-primary">
                                <?php _e('Save Cache Settings', 'archiver'); ?>
                            </button>
                        </p>
                    </form>
                </div>
            </div>

            <!-- Dashboard Statistics Card -->
            <div class="card">
                <h2><?php _e('Archive Statistics', 'archiver'); ?></h2>
                <p><?php _e('Overview of your archive activity and performance.', 'archiver'); ?></p>
                <?php $this->render_statistics_table(); ?>
                <?php $this->render_cache_statistics_inline(); ?>
            </div>

        </div>

        <?php
        $this->render_admin_page_assets();
    }
}
