<?php
/**
 * Main Archiver Class
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/core/trait-archiver-ui.php';
require_once __DIR__ . '/core/trait-archiver-ajax-rest.php';
require_once __DIR__ . '/core/trait-archiver-queue.php';
require_once __DIR__ . '/core/trait-archiver-cron.php';

class Archiver {
    use Archiver_UI_Trait;
    use Archiver_Ajax_Rest_Trait;
    use Archiver_Queue_Trait;
    use Archiver_Cron_Trait;

    protected $slug = 'archiver';
    protected $name;
    protected $snapshot_max_count;
    protected $current_permalink = '';
    protected static $instance = null;
    protected $cache;
    protected $services = array();

    public static function get_instance($args = array()) {
        if (null == self::$instance) {
            self::$instance = new self($args);
        }
        return self::$instance;
    }

    public function __construct($args = array()) {
        $this->name = __('Archiver', 'archiver');
        $this->snapshot_max_count = apply_filters('archiver_snapshot_max_count', 10);

        // Initialize services with fallback
        $this->services = $this->get_available_services();

        // Register hooks
        add_action('init', array($this, 'setup_cron'));
        add_action('rest_api_init', array($this, 'register_rest_routes'));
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

    public function get_slug() {
        return $this->slug;
    }

    public function run() {
        add_action('wp_loaded', array($this, 'init'));
        add_action('admin_init', array($this, 'admin_init'));
    }

    public function init() {
        $this->set_locale();

        // Initialize cache system after WordPress is fully loaded
        if (class_exists('Archiver_Cache')) {
            $this->cache = new Archiver_Cache();
        }

        // Register scripts and styles
        add_action('wp_enqueue_scripts', array($this, 'register_scripts_and_styles'), 5);
        add_action('admin_enqueue_scripts', array($this, 'register_scripts_and_styles'), 5);
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('admin_enqueue_scripts', array($this, 'admin_enqueue_scripts'));

        // AJAX handlers
        add_action('wp_ajax_archiver_immediate_snapshot', array($this, 'ajax_immediate_snapshot'));
        add_action('wp_ajax_archiver_check_cache_update', array($this, 'ajax_check_cache_update'));
        add_action('wp_ajax_archiver_get_snapshots', array($this, 'ajax_get_snapshots'));

        if ($this->can_run()) {
            // Content hooks
            if (get_option('archiver_auto_archive', true)) {
                add_action('save_post', array($this, 'trigger_post_snapshot'));
                add_action('created_term', array($this, 'trigger_term_snapshot'), 10, 3);
                add_action('edited_term', array($this, 'trigger_term_snapshot'), 10, 3);
                add_action('profile_update', array($this, 'trigger_user_snapshot'), 10, 3);
            }
            add_action('admin_bar_menu', array($this, 'add_admin_bar_links'), 999);
        }

        // Background processing hooks
        if ($this->cache) {
            add_action('archiver_process_background_queue', array($this->cache, 'process_background_queue'));
        }
        add_action('archiver_fetch_single_url', array($this, 'fetch_single_url_background'));
        
        // Register new hook for priority queue
        add_action('archiver_process_priority_queue', array($this, 'process_priority_queue'));
        add_action('archiver_trigger_single_service', array($this, 'trigger_single_service_archive'), 10, 2);
    }

    public function admin_init() {
        $this->add_post_meta_box();
        $this->add_term_meta_box();
        $this->add_user_meta_box();
    }

    protected function set_locale() {
        load_plugin_textdomain(
            $this->slug,
            false,
            dirname(dirname(plugin_basename(__FILE__))) . '/languages/'
        );
    }

    public function can_run() {
        return apply_filters('archiver_can_run', __return_true());
    }
}
