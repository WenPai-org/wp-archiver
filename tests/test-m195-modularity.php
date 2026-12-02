<?php
/**
 * Wave 44 M-195 modularity regression check for assets/js/archiver.js.
 *
 * Verifies:
 * 1. All assets/js/archiver-parts/*.js, assets/js/archiver.js, and
 *    includes/core/trait-archiver-ui.php exist and are <= 500 lines.
 * 2. Zero ES module import/export in browser scripts, window.WpArchiverParts
 *    namespace initialized in 01-cache-utils.js, and node --check passes.
 * 3. php -l passes on includes/core/trait-archiver-ui.php.
 * 4. register_scripts_and_styles() registers all parts in order before handle
 *    'archiver', preserves jquery/wp-i18n deps, and keeps wp_localize_script('archiver', ...).
 * 5. Zero non-vendor .js/.php files > 550 lines remain in the repository.
 */

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__) . '/');
}
if (!defined('ARCHIVER_PLUGIN_DIR_URL')) {
    define('ARCHIVER_PLUGIN_DIR_URL', 'https://example.test/wp-content/plugins/wp-archiver/');
}
if (!defined('ARCHIVER_VERSION')) {
    define('ARCHIVER_VERSION', '1.0.0-test');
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

$js_files = [
    'assets/js/archiver-parts/01-cache-utils.js',
    'assets/js/archiver-parts/02-snapshots-api.js',
    'assets/js/archiver-parts/03-ui-controllers.js',
    'assets/js/archiver.js',
];

$parts_on_disk = array_map('basename', glob($root . '/assets/js/archiver-parts/*.js') ?: []);
sort($parts_on_disk);
$expected_parts = ['01-cache-utils.js', '02-snapshots-api.js', '03-ui-controllers.js'];
$check($parts_on_disk === $expected_parts, 'assets/js/archiver-parts/*.js matches expected ordered modules');

foreach ($js_files as $rel) {
    $full = $root . '/' . $rel;
    $check(is_file($full), "exists: {$rel}");
    if (!is_file($full)) {
        continue;
    }
    $lines = count(file($full));
    $check($lines <= 500, "{$rel} line count ({$lines}) <= 500");

    $src = (string) file_get_contents($full);
    $check(!preg_match('/^\s*(import|export)\b/m', $src), "{$rel} has zero ES import/export");
    $check(strpos($src, 'WpArchiverParts') !== false, "{$rel} uses window.WpArchiverParts namespace");

    $out  = [];
    $code = 0;
    exec('node --check ' . escapeshellarg($full) . ' 2>&1', $out, $code);
    $check(0 === $code, "node --check passes for {$rel}");
}

$trait_rel  = 'includes/core/trait-archiver-ui.php';
$trait_full = $root . '/' . $trait_rel;
$check(is_file($trait_full), "exists: {$trait_rel}");
$trait_lines = count(file($trait_full));
$check($trait_lines <= 500, "{$trait_rel} line count ({$trait_lines}) <= 500");

$out  = [];
$code = 0;
exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($trait_full) . ' 2>&1', $out, $code);
$check(0 === $code, "php -l passes for {$trait_rel}");

$registered_scripts = [];
$localized_scripts  = [];

if (!function_exists('wp_register_script')) {
    function wp_register_script($handle, $src = '', $deps = [], $ver = false, $in_footer = false) {
        global $registered_scripts;
        $registered_scripts[$handle] = ['src' => $src, 'deps' => $deps, 'in_footer' => $in_footer];
    }
}
if (!function_exists('wp_register_style')) {
    function wp_register_style($handle, $src = '', $deps = [], $ver = false) {}
}
if (!function_exists('wp_localize_script')) {
    function wp_localize_script($handle, $object_name, $l10n) {
        global $localized_scripts;
        $localized_scripts[$handle] = ['object_name' => $object_name, 'data' => $l10n];
    }
}
if (!function_exists('is_admin')) {
    function is_admin() { return false; }
}
if (!function_exists('wp_create_nonce')) {
    function wp_create_nonce($action = -1) { return 'nonce-' . $action; }
}
if (!function_exists('admin_url')) {
    function admin_url($path = '') { return 'https://example.test/wp-admin/' . $path; }
}
if (!function_exists('rest_url')) {
    function rest_url($path = '') { return 'https://example.test/wp-json/' . $path; }
}
if (!function_exists('get_option')) {
    function get_option($option, $default = false) { return $default; }
}
if (!function_exists('__')) {
    function __($text, $domain = 'default') { return $text; }
}
if (!function_exists('apply_filters')) {
    function apply_filters($hook, $value) { return $value; }
}
if (!function_exists('home_url')) {
    function home_url($path = '') { return 'https://example.test/' . ltrim((string) $path, '/'); }
}

require_once $trait_full;

class M195_Archiver_UI_Harness {
    use Archiver_UI_Trait;
    public $services = ['wenpai' => ['name' => 'Wenpai']];
    public $current_permalink = 'https://example.test/sample/';
}

$harness = new M195_Archiver_UI_Harness();
$harness->register_scripts_and_styles();

$handles_order = array_keys($registered_scripts);
$expected_handles = [
    'archiver-part-cache-utils',
    'archiver-part-snapshots-api',
    'archiver-part-ui-controllers',
    'archiver',
];
$check($handles_order === $expected_handles, 'wp_register_script registers part handles in order before archiver');

$archiver_entry = $registered_scripts['archiver'] ?? null;
$check(
    is_array($archiver_entry)
    && in_array('jquery', $archiver_entry['deps'], true)
    && in_array('wp-i18n', $archiver_entry['deps'], true)
    && in_array('archiver-part-cache-utils', $archiver_entry['deps'], true)
    && in_array('archiver-part-snapshots-api', $archiver_entry['deps'], true)
    && in_array('archiver-part-ui-controllers', $archiver_entry['deps'], true),
    'archiver handle preserves jquery, wp-i18n, and all ordered part dependencies'
);

$loc = $localized_scripts['archiver'] ?? null;
$check(
    is_array($loc) && $loc['object_name'] === 'archiver' && isset($loc['data']['ajax_url'], $loc['data']['i18n']),
    "wp_localize_script('archiver', 'archiver', ...) preserved verbatim"
);

$oversized = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    if (!$file->isFile()) {
        continue;
    }
    $rel = ltrim(str_replace($root, '', $file->getPathname()), '/');
    if (preg_match('#^(lib|vendor|node_modules|\.git|tests)/#', $rel)) {
        continue;
    }
    $ext = strtolower($file->getExtension());
    if (!in_array($ext, ['js', 'php'], true)) {
        continue;
    }
    $cnt = count(file($file->getPathname()));
    if ($cnt > 550) {
        $oversized[] = "{$rel} ({$cnt}L)";
    }
}
$check(empty($oversized), 'zero non-vendor .js/.php files > 550 lines remain' . ($oversized ? ': ' . implode(', ', $oversized) : ''));

echo "\nSummary: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
