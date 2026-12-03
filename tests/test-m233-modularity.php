<?php
/**
 * Wave 52 M-233 modularity regression check for Archiver_Dashboard and repo-wide <=500L clearance.
 *
 * Verifies:
 * 1. Main class (includes/class-archiver-dashboard.php) <= 220L and extracted trait
 *    (includes/dashboard/trait-archiver-dashboard-widget.php) <= 500L.
 * 2. ABSPATH guard preserved, zero eval(), and php -l clean on all non-vendor PHP files.
 * 3. Zero non-vendor non-test .php or .js files > 500 lines remain repo-wide.
 * 4. Standalone require_once loads Archiver_Dashboard cleanly; ReflectionClass confirms
 *    Archiver_Dashboard_Widget_Trait, protected $archiver, and all 7 methods with exact
 *    visibility and parameter counts, plus constructor hook registration.
 */

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__) . '/');
}
if (!defined('HOUR_IN_SECONDS')) {
    define('HOUR_IN_SECONDS', 3600);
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
    'includes/class-archiver-dashboard.php'                 => 220,
    'includes/dashboard/trait-archiver-dashboard-widget.php' => 500,
];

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

// Repo-wide sweep: 0 non-vendor non-test .php/.js files > 500L, and php -l clean on all non-vendor .php.
$oversized = [];
$lint_errs = [];
$scanned   = 0;
$it        = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    if (!$file->isFile()) {
        continue;
    }
    $rel = ltrim(str_replace($root, '', $file->getPathname()), '/');
    if (preg_match('#^(lib|vendor|node_modules|\.git|tests)/#', $rel)) {
        continue;
    }
    $ext = strtolower($file->getExtension());
    if (!in_array($ext, ['php', 'js'], true)) {
        continue;
    }
    $scanned++;
    $cnt = count(file($file->getPathname()));
    if ($cnt > 500) {
        $oversized[] = "{$rel} ({$cnt}L)";
    }
    if ('php' === $ext) {
        $out  = [];
        $code = 0;
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file->getPathname()) . ' 2>&1', $out, $code);
        if (0 !== $code) {
            $lint_errs[] = "{$rel}: " . implode(' | ', $out);
        }
    }
}
$check($scanned >= 15, "scanned {$scanned} non-vendor non-test .php/.js files");
$check(empty($oversized), 'zero non-vendor non-test .php/.js files > 500 lines remain' . ($oversized ? ': ' . implode(', ', $oversized) : ''));
$check(empty($lint_errs), 'php -l passes across all non-vendor non-test .php files' . ($lint_errs ? ': ' . implode('; ', $lint_errs) : ''));

// Standalone class load + Reflection parity.
$registered_actions = [];
if (!function_exists('add_action')) {
    function add_action($hook, $callback, $priority = 10, $accepted_args = 1) {
        global $registered_actions;
        $registered_actions[] = $hook;
    }
}

require_once $root . '/includes/class-archiver-dashboard.php';
require_once $root . '/includes/class-archiver-dashboard.php'; // idempotent double load

$check(class_exists('Archiver_Dashboard', false), 'Class Archiver_Dashboard loads cleanly standalone');

$ref    = new ReflectionClass('Archiver_Dashboard');
$traits = $ref->getTraitNames();
$check(in_array('Archiver_Dashboard_Widget_Trait', $traits, true), 'Archiver_Dashboard uses Archiver_Dashboard_Widget_Trait');
$check($ref->hasProperty('archiver') && $ref->getProperty('archiver')->isProtected(), 'protected $archiver property preserved');

$expected_methods = [
    '__construct'                    => ['public', 1],
    'add_dashboard_widget'           => ['public', 0],
    'render_dashboard_widget'        => ['public', 0],
    'format_timestamp_with_timezone' => ['private', 1],
    'get_dashboard_stats'            => ['private', 0],
    'ajax_dashboard_trigger'         => ['public', 0],
    'ajax_dashboard_stats'           => ['public', 0],
];

foreach ($expected_methods as $mname => [$vis, $param_cnt]) {
    $check($ref->hasMethod($mname), "method Archiver_Dashboard::{$mname} exists");
    if (!$ref->hasMethod($mname)) {
        continue;
    }
    $rm = $ref->getMethod($mname);
    if ('public' === $vis) {
        $check($rm->isPublic(), "Archiver_Dashboard::{$mname} is public");
    } else {
        $check($rm->isPrivate(), "Archiver_Dashboard::{$mname} is private");
    }
    $check($rm->getNumberOfParameters() === $param_cnt, "Archiver_Dashboard::{$mname} parameter count ({$rm->getNumberOfParameters()}) === {$param_cnt}");
}

$instance = new Archiver_Dashboard(null);
$check(
    $registered_actions === [
        'wp_dashboard_setup',
        'wp_ajax_archiver_dashboard_trigger',
        'wp_ajax_archiver_dashboard_stats',
    ],
    'constructor registers expected WordPress dashboard & AJAX hooks'
);

echo "\nSummary: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
