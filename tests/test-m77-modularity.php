<?php
/**
 * Offline modularity, syntax, security, and reflection gate tests for Wave 21 M-77.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__) . '/');
}

$repo_root = dirname(__DIR__);
$passed = 0;
$failed = 0;

function m77_assert(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
}

function m77_line_count(string $path): int {
    $lines = file($path);
    return $lines === false ? -1 : count($lines);
}

$main_files = array(
    'includes/class-archiver-admin.php' => 300,
    'includes/class-archiver.php' => 300,
);

$admin_traits = glob($repo_root . '/includes/admin/trait-archiver-admin-*.php') ?: array();
$core_traits = glob($repo_root . '/includes/core/trait-archiver-*.php') ?: array();
sort($admin_traits);
sort($core_traits);

m77_assert(count($admin_traits) >= 4, 'includes/admin/trait-archiver-admin-*.php has >= 4 traits');
m77_assert(count($core_traits) >= 3, 'includes/core/trait-archiver-*.php has >= 3 traits');

$all_targets = array();

// 1. Line budgets, ABSPATH guard, no eval, and php -l
foreach ($main_files as $rel => $budget) {
    $abs = $repo_root . '/' . $rel;
    $all_targets[] = $abs;
    $count = m77_line_count($abs);
    m77_assert($count > 0 && $count <= $budget, "{$rel} line count ({$count}) <= {$budget}");
}

foreach (array_merge($admin_traits, $core_traits) as $abs) {
    $all_targets[] = $abs;
    $rel = ltrim(str_replace($repo_root, '', $abs), '/');
    $count = m77_line_count($abs);
    m77_assert($count > 0 && $count <= 480, "{$rel} line count ({$count}) <= 480");
}

foreach ($all_targets as $abs) {
    $rel = ltrim(str_replace($repo_root, '', $abs), '/');
    $src = (string) file_get_contents($abs);
    m77_assert(strpos($src, "defined('ABSPATH')") !== false, "{$rel} preserves ABSPATH security guard");
    m77_assert(preg_match('/\beval\s*\(/i', $src) !== 1, "{$rel} contains no eval()");

    $out = array();
    $code = 0;
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($abs) . ' 2>&1', $out, $code);
    m77_assert($code === 0, "php -l passes for {$rel}");
}

// 2. Load both classes offline and verify Reflection method preservation
require_once $repo_root . '/includes/class-archiver.php';
require_once $repo_root . '/includes/class-archiver-admin.php';

m77_assert(class_exists('Archiver', false), 'Class Archiver loads cleanly');
m77_assert(class_exists('Archiver_Admin', false), 'Class Archiver_Admin loads cleanly');

$archiver_methods = array(
    'get_instance' => 'public',
    '__construct' => 'public',
    'get_available_services' => 'private',
    'get_slug' => 'public',
    'run' => 'public',
    'init' => 'public',
    'admin_init' => 'public',
    'set_locale' => 'protected',
    'setup_cron' => 'public',
    'add_custom_cron_intervals' => 'public',
    'can_run' => 'public',
    'add_post_meta_box' => 'public',
    'add_term_meta_box' => 'public',
    'output_term_meta_box' => 'public',
    'add_user_meta_box' => 'public',
    'output_user_meta_box' => 'public',
    'output_archiver_metabox' => 'public',
    'ajax_get_snapshots' => 'public',
    'ajax_immediate_snapshot' => 'public',
    'ajax_check_cache_update' => 'public',
    'format_snapshots_html' => 'private',
    'add_admin_bar_links' => 'public',
    'get_current_permalink' => 'public',
    'get_current_permalink_admin' => 'private',
    'get_current_permalink_public' => 'private',
    'register_scripts_and_styles' => 'public',
    'enqueue_scripts' => 'public',
    'admin_enqueue_scripts' => 'public',
    'register_rest_routes' => 'public',
    'rest_trigger_snapshot' => 'public',
    'rest_get_snapshots' => 'public',
    'trigger_post_snapshot' => 'public',
    'trigger_term_snapshot' => 'public',
    'trigger_user_snapshot' => 'public',
    'trigger_url_snapshot' => 'public',
    'process_priority_queue' => 'public',
    'schedule_nonblocking_archive' => 'private',
    'trigger_single_service_archive' => 'public',
    'trigger_archive_service' => 'private',
    'process_urls_for_update' => 'public',
    'update_run_times' => 'private',
    'fetch_single_url_background' => 'public',
    'reschedule_cron_task' => 'public',
    'update_next_run_display_time' => 'private',
    'clear_duplicate_cron_tasks' => 'private',
    'get_formatted_schedule_time' => 'public',
);

$admin_methods = array(
    '__construct' => 'public',
    'init_cache' => 'public',
    'add_admin_menu' => 'public',
    'check_system_requirements' => 'public',
    'render_admin_page' => 'public',
    'render_admin_page_assets' => 'private',
    'get_available_services' => 'private',
    'render_statistics_table' => 'private',
    'format_timestamp_with_timezone' => 'private',
    'render_cache_statistics_inline' => 'private',
    'display_queue_management' => 'private',
    'handle_settings_actions' => 'public',
    'save_content_types' => 'private',
    'save_automation_settings' => 'private',
    'save_performance_settings' => 'private',
    'save_cache_settings' => 'private',
    'save_settings' => 'private',
    'save_services_settings' => 'private',
    'trigger_manual_update' => 'private',
    'handle_bulk_actions' => 'private',
    'archive_all_posts' => 'private',
    'archive_recent_posts' => 'private',
    'archive_updated_posts' => 'private',
    'handle_cache_actions' => 'private',
    'handle_manual_archive' => 'private',
    'clear_all_cache' => 'private',
    'ajax_get_service_stats' => 'public',
    'ajax_test_service' => 'public',
);

function m77_verify_methods(string $class_name, array $expected): void {
    $ref = new ReflectionClass($class_name);
    $missing = array();
    $wrong_vis = array();
    foreach ($expected as $method_name => $vis) {
        if (!$ref->hasMethod($method_name)) {
            $missing[] = $method_name;
            continue;
        }
        $m = $ref->getMethod($method_name);
        $ok = ($vis === 'public' && $m->isPublic())
            || ($vis === 'protected' && $m->isProtected())
            || ($vis === 'private' && $m->isPrivate());
        if (!$ok) {
            $wrong_vis[] = "{$method_name} (expected {$vis})";
        }
    }
    m77_assert(
        count($missing) === 0,
        "{$class_name} preserves all " . count($expected) . ' methods' . (count($missing) ? ' [missing: ' . implode(', ', $missing) . ']' : '')
    );
    m77_assert(
        count($wrong_vis) === 0,
        "{$class_name} preserves exact method visibilities" . (count($wrong_vis) ? ' [mismatch: ' . implode(', ', $wrong_vis) . ']' : '')
    );
}

m77_verify_methods('Archiver', $archiver_methods);
m77_verify_methods('Archiver_Admin', $admin_methods);

echo "\nSummary: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
