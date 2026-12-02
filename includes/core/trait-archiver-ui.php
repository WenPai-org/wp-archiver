<?php
/**
 * WP Archiver Metabox, Admin Bar, Permalink and Asset Enqueue Trait
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Archiver_UI_Trait {
    // Meta Box related methods
    public function add_post_meta_box() {
        $post_types = get_option('archiver_post_types', array('post', 'page'));
        add_meta_box(
            'archiver_post',
            __('Archives', 'archiver'),
            array($this, 'output_archiver_metabox'),
            $post_types,
            'side',
            'default'
        );
    }

    public function add_term_meta_box() {
        $taxonomies = apply_filters('archiver_taxonomies', get_taxonomies());
        foreach ($taxonomies as $taxonomy) {
            add_action("{$taxonomy}_edit_form", array($this, 'output_term_meta_box'));
        }
    }

    public function output_term_meta_box() {
        if (!isset($_GET['tag_ID'])) {
            return;
        }

        $term = get_term($_GET['tag_ID']);
        if (is_wp_error($term)) {
            return;
        }

        $url = get_term_link($term);
        if (!is_wp_error($url)) {
            $this->current_permalink = $url;
            echo '<div class="postbox archiver-metabox">';
            echo '<h2>' . __('Archives', 'archiver') . '</h2>';
            echo '<div class="inside">';
            $this->output_archiver_metabox();
            echo '</div></div>';
        }
    }

    public function add_user_meta_box() {
        add_action('show_user_profile', array($this, 'output_user_meta_box'));
        add_action('edit_user_profile', array($this, 'output_user_meta_box'));
    }

    public function output_user_meta_box($user) {
        $url = get_author_posts_url($user->ID);
        $this->current_permalink = $url;
        ?>
        <h2><?php _e('Archives', 'archiver'); ?></h2>
        <table class="form-table">
            <tr>
                <th><?php _e('Archive Snapshots', 'archiver'); ?></th>
                <td class="archiver-metabox">
                    <?php $this->output_archiver_metabox(); ?>
                </td>
            </tr>
        </table>
        <?php
    }

    public function output_archiver_metabox() {
        $url = $this->get_current_permalink();
        $enabled_services = get_option('archiver_services', array('wenpai' => true));
        $primary_service = get_option('archiver_primary_service', 'wenpai');

        wp_nonce_field('archiver_immediate_snapshot', '_ajax_nonce');
        ?>
        <input type="hidden" id="archiver-url" value="<?php echo esc_attr($url); ?>">
        <input type="hidden" id="archiver_nonce" value="<?php echo wp_create_nonce('archiver_immediate_snapshot'); ?>">
        <input type="hidden" id="archiver_primary_service" value="<?php echo esc_attr($primary_service); ?>">

        <div class="archiver-service-tabs">
            <?php foreach ($enabled_services as $service_id => $enabled) :
                if (!$enabled) continue;
                $service = isset($this->services[$service_id]) ? $this->services[$service_id] : array('name' => ucfirst($service_id));
                ?>
                <button class="archiver-service-tab <?php echo $service_id === $primary_service ? 'active' : ''; ?>"
                        data-service="<?php echo esc_attr($service_id); ?>">
                    <?php echo esc_html($service['name']); ?>
                </button>
            <?php endforeach; ?>
        </div>

        <div id="archiver-snapshots" data-url="<?php echo esc_attr($url); ?>" data-service="<?php echo esc_attr($primary_service); ?>">
            <div class="archiver-loading">
                <span class="spinner is-active"></span>
                <?php _e('Loading snapshots...', 'archiver'); ?>
            </div>
        </div>

        <div class="archiver-actions">
            <button id="archiver-immediate-snapshot" class="button button-secondary">
                <?php _e('Archive Now', 'archiver'); ?>
            </button>
            <span id="archiver-status" style="margin-left: 10px; display: none;"></span>
        </div>
        <?php
    }

    // Admin Bar
    public function add_admin_bar_links($wp_admin_bar) {
        if (!current_user_can('edit_posts')) {
            return;
        }

        $url = $this->get_current_permalink();
        if (!$url) {
            return;
        }

        $wp_admin_bar->add_node([
            'id' => 'archiver',
            'title' => '<span class="ab-icon dashicons dashicons-backup"></span><span class="ab-label">' .
                      __('Archiver', 'archiver') . '</span>',
            'href' => admin_url('tools.php?page=archiver-settings'),
            'meta' => ['class' => 'archiver-admin-bar-item']
        ]);

        $wp_admin_bar->add_node([
            'parent' => 'archiver',
            'id' => 'archiver-snapshots',
            'title' => __('Loading...', 'archiver'),
            'href' => '#',
            'meta' => ['class' => 'archiver-snapshots-count']
        ]);

        $wp_admin_bar->add_node([
            'parent' => 'archiver',
            'id' => 'archiver-trigger',
            'title' => __('Trigger Snapshot', 'archiver'),
            'href' => '#',
            'meta' => ['class' => 'archiver-trigger']
        ]);

        // Add service submenu
        $enabled_services = get_option('archiver_services', array('wenpai' => true));
        foreach ($enabled_services as $service_id => $enabled) {
            if ($enabled && isset($this->services[$service_id])) {
                $service = $this->services[$service_id];
                $wp_admin_bar->add_node([
                    'parent' => 'archiver',
                    'id' => 'archiver-service-' . $service_id,
                    'title' => sprintf(__('View on %s', 'archiver'), $service['name']),
                    'href' => $service['view_url'] . '*/' . $url,
                    'meta' => ['target' => '_blank']
                ]);
            }
        }
    }

    // Get current page URL
    public function get_current_permalink() {
        if (empty($this->current_permalink)) {
            if (is_admin()) {
                $this->current_permalink = $this->get_current_permalink_admin();
            } else {
                $this->current_permalink = $this->get_current_permalink_public();
            }
        }
        return apply_filters('archiver_permalink', $this->current_permalink);
    }

    private function get_current_permalink_admin() {
        $permalink = '';
        $current_screen = get_current_screen();

        if (!$current_screen) {
            return '';
        }

        switch ($current_screen->base) {
            case 'post':
                global $post;
                $post_id = $post ? $post->ID : (isset($_GET['post']) ? intval($_GET['post']) : 0);
                if ($post_id) {
                    $permalink = get_permalink($post_id);
                }
                break;

            case 'term':
                if (isset($_GET['tag_ID'])) {
                    $term = get_term($_GET['tag_ID']);
                    if ($term && !is_wp_error($term)) {
                        $permalink = get_term_link($term);
                    }
                }
                break;

            case 'profile':
            case 'user-edit':
                $user_id = !empty($_GET['user_id']) ? intval($_GET['user_id']) : get_current_user_id();
                $permalink = get_author_posts_url($user_id);
                break;
        }

        return is_string($permalink) ? $permalink : '';
    }

    private function get_current_permalink_public() {
        global $wp;
        $permalink = home_url($wp->request);

        if (!empty($_SERVER['QUERY_STRING'])) {
            $permalink .= '?' . $_SERVER['QUERY_STRING'];
        }

        return $permalink;
    }

    // Scripts and styles
    public function register_scripts_and_styles() {
        $part_scripts = array(
            'archiver-part-cache-utils'    => 'assets/js/archiver-parts/01-cache-utils.js',
            'archiver-part-snapshots-api'  => 'assets/js/archiver-parts/02-snapshots-api.js',
            'archiver-part-ui-controllers' => 'assets/js/archiver-parts/03-ui-controllers.js',
        );

        $prev_handle = 'jquery';
        $archiver_deps = array('jquery', 'wp-i18n');
        foreach ($part_scripts as $handle => $rel_path) {
            wp_register_script(
                $handle,
                ARCHIVER_PLUGIN_DIR_URL . $rel_path,
                array($prev_handle),
                ARCHIVER_VERSION,
                true
            );
            $archiver_deps[] = $handle;
            $prev_handle = $handle;
        }

        wp_register_script(
            'archiver',
            ARCHIVER_PLUGIN_DIR_URL . 'assets/js/archiver.js',
            $archiver_deps,
            ARCHIVER_VERSION,
            true
        );

        wp_register_style(
            'archiver',
            ARCHIVER_PLUGIN_DIR_URL . 'assets/css/archiver.css',
            array('dashicons'),
            ARCHIVER_VERSION
        );

        // Add admin nonce
        $admin_nonce = is_admin() ? wp_create_nonce('archiver_admin_nonce') : '';

        wp_localize_script('archiver', 'archiver', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'rest_url' => rest_url('archiver/v1/'),
            'nonce' => wp_create_nonce('wp_rest'),
            'ajax_nonce' => wp_create_nonce('archiver_immediate_snapshot'),
            'admin_nonce' => $admin_nonce,
            'url' => $this->get_current_permalink(),
            'services' => $this->services,
            'enabled_services' => get_option('archiver_services', array('wenpai' => true)),
            'primary_service' => get_option('archiver_primary_service', 'wenpai'),
            'i18n' => array(
                'loading' => __('Loading snapshots...', 'archiver'),
                'triggering' => __('Triggering snapshot...', 'archiver'),
                'success' => __('Snapshot triggered successfully!', 'archiver'),
                'error' => __('Failed to trigger snapshot.', 'archiver'),
                'no_snapshots' => __('No archives yet.', 'archiver'),
                'view_all' => __('View all snapshots', 'archiver'),
                'checking' => __('Checking...', 'archiver'),
                'online' => __('Online', 'archiver'),
                'offline' => __('Offline', 'archiver'),
                'test_success' => __('Connection successful', 'archiver'),
                'test_failed' => __('Connection failed', 'archiver')
            )
        ));
    }

    public function enqueue_scripts() {
        if (!is_admin() && is_user_logged_in() && current_user_can('edit_posts')) {
            wp_enqueue_script('archiver');
            wp_enqueue_style('archiver');
        }
    }

    public function admin_enqueue_scripts($hook) {
        $allowed_hooks = array(
            'post.php',
            'post-new.php',
            'term.php',
            'profile.php',
            'user-edit.php',
            'tools_page_archiver-settings',
            'index.php' // Dashboard
        );

        if (in_array($hook, $allowed_hooks)) {
            wp_enqueue_script('archiver');
            wp_enqueue_style('archiver');
        }
    }
}
