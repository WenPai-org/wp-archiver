<?php
/**
 * Wave 32b M-135 modularity regression check for Archiver_Cache.
 *
 * Verifies:
 * 1. Main class (includes/class-archiver-cache.php) <= 220L and all split traits <= 500L.
 * 2. ABSPATH guard preserved, zero eval(), and php -l clean across all 4 files.
 * 3. Direct require_once loading and ReflectionClass verification of all traits
 *    and all 27 public/private methods with exact visibility.
 */

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__) . '/');
}
if (!defined('HOUR_IN_SECONDS')) {
    define('HOUR_IN_SECONDS', 3600);
}
if (!defined('DAY_IN_SECONDS')) {
    define('DAY_IN_SECONDS', 86400);
}
if (!defined('WEEK_IN_SECONDS')) {
    define('WEEK_IN_SECONDS', 604800);
}
if (!defined('MONTH_IN_SECONDS')) {
    define('MONTH_IN_SECONDS', 2592000);
}

$root   = dirname(__DIR__);
$passed = 0;
$failed = 0;

$check = static function ($cond, $msg) use (&$passed, &$failed) {
    if ($cond) {
        $passed++;
        echo "[PASS] {$msg}\n";
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$msg}\n");
    }
};

$files = [
    'includes/class-archiver-cache.php'                      => 220,
    'includes/cache/trait-archiver-cache-storage.php'        => 500,
    'includes/cache/trait-archiver-cache-fetcher.php'        => 500,
    'includes/cache/trait-archiver-cache-maintenance.php'    => 500,
];

$traits_glob = glob($root . '/includes/cache/trait-archiver-cache-*.php') ?: [];
$check(count($traits_glob) >= 3, 'includes/cache/trait-archiver-cache-*.php has >= 3 traits');

foreach ($files as $rel => $budget) {
    $full = $root . '/' . $rel;
    $check(is_file($full), "exists: {$rel}");
    if (!is_file($full)) {
        continue;
    }

    $lines = count(file($full));
    $check($lines <= $budget, "{$rel} line count ({$lines}) <= {$budget}");

    $src = (string) file_get_contents($full);
    $check(strpos($src, "defined('ABSPATH')") !== false, "{$rel} preserves ABSPATH security guard");
    $check(!preg_match('/\beval\s*\(/i', $src), "{$rel} contains no eval()");

    $out  = [];
    $code = 0;
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($full) . ' 2>&1', $out, $code);
    $check(0 === $code, "php -l passes for {$rel}");
}

if (!function_exists('add_action')) {
    function add_action($hook, $callback, $priority = 10, $accepted_args = 1) {}
}

require_once $root . '/includes/class-archiver-cache.php';

$check(class_exists('Archiver_Cache', false), 'Class Archiver_Cache loads cleanly');

$ref    = new ReflectionClass('Archiver_Cache');
$traits = $ref->getTraitNames();

foreach ([
    'Archiver_Cache_Storage_Trait',
    'Archiver_Cache_Fetcher_Trait',
    'Archiver_Cache_Maintenance_Trait',
] as $trait_name) {
    $check(in_array($trait_name, $traits, true), "Archiver_Cache uses {$trait_name}");
}

$expected_methods = [
    '__construct'                => 'public',
    'get_available_services'     => 'private',
    'get_snapshots'              => 'public',
    'get_from_database'          => 'private',
    'get_stale_data'             => 'private',
    'save_snapshots'             => 'public',
    'determine_cache_type'       => 'private',
    'queue_for_update'           => 'public',
    'add_to_queue'               => 'private',
    'process_background_queue'   => 'public',
    'fetch_and_cache_snapshots'  => 'public',
    'fetch_from_archive_service' => 'private',
    'fetch_from_wayback'         => 'private',
    'fetch_from_wenpai'          => 'private',
    'parse_cdx_response'         => 'private',
    'process_wayback_response'   => 'private',
    'fetch_from_archive_today'   => 'private',
    'update_access_stats'        => 'private',
    'promote_cache'              => 'private',
    'cleanup_expired_cache'      => 'public',
    'get_cache_stats'            => 'public',
    'preheat_cache'              => 'public',
    'get_cache_size'             => 'public',
    'optimize_cache_table'       => 'public',
    'increment_archived_count'   => 'private',
    'increment_failed_count'     => 'private',
    'get_service_health'         => 'public',
];

$all_present = true;
$all_vis_ok  = true;
foreach ($expected_methods as $name => $vis) {
    if (!$ref->hasMethod($name)) {
        $all_present = false;
        fwrite(STDERR, "[FAIL] Missing method Archiver_Cache::{$name}\n");
        continue;
    }
    $m      = $ref->getMethod($name);
    $ok_vis = ('public' === $vis) ? $m->isPublic() : $m->isPrivate();
    if (!$ok_vis) {
        $all_vis_ok = false;
        fwrite(STDERR, "[FAIL] Visibility mismatch on Archiver_Cache::{$name} (want {$vis})\n");
    }
}

$check($all_present, 'Archiver_Cache preserves all ' . count($expected_methods) . ' methods');
$check($all_vis_ok, 'Archiver_Cache preserves exact method visibilities');

echo "\nSummary: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
