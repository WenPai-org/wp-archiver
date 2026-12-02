<?php
/**
 * Pure PHP CLI offline unit tests verifying TLS sslverify and safe HTTP transport in wp-archiver.
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/../');
define('ARCHIVER_VERSION', '1.0.0-test');
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);
define('WEEK_IN_SECONDS', 604800);
define('MONTH_IN_SECONDS', 2592000);
define('YEAR_IN_SECONDS', 31536000);

$GLOBALS['__safe_http_calls'] = array();
$GLOBALS['__unsafe_http_calls'] = array();
$GLOBALS['__scheduled_events'] = array();

function get_bloginfo(string $show = ''): string {
    return $show === 'version' ? '7.2' : 'WP-Archiver-Test';
}

function add_query_arg(array $args, string $url): string {
    return $url . (strpos($url, '?') === false ? '?' : '&') . http_build_query($args);
}

function is_wp_error($thing): bool {
    return false;
}

function wp_safe_remote_get(string $url, array $args = array()): array {
    $GLOBALS['__safe_http_calls'][] = array('url' => $url, 'args' => $args);
    return array(
        'response' => array('code' => 200),
        'body'     => '[]',
    );
}

function wp_remote_get(string $url, array $args = array()): array {
    $GLOBALS['__unsafe_http_calls'][] = array('url' => $url, 'args' => $args);
    return array(
        'response' => array('code' => 200),
        'body'     => '[]',
    );
}

function wp_remote_retrieve_response_code(array $response): int {
    return (int) ($response['response']['code'] ?? 0);
}

function wp_remote_retrieve_body(array $response): string {
    return (string) ($response['body'] ?? '');
}

function wp_schedule_single_event(int $ts, string $hook, array $args = array()): bool {
    $GLOBALS['__scheduled_events'][] = array('ts' => $ts, 'hook' => $hook, 'args' => $args);
    return true;
}

function add_action(...$args): void {}
function add_filter(...$args): void {}

function get_option(string $key, $default = false) {
    return $default;
}

function apply_filters(string $tag, $value) {
    return $value;
}

$passed = 0;
$failed = 0;

function assert_true(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
}

// 1. Static source verification across all first-party PHP files
$first_party = array(
    __DIR__ . '/../wp-archiver.php',
    __DIR__ . '/../includes/class-archiver.php',
    __DIR__ . '/../includes/class-archiver-cache.php',
    __DIR__ . '/../includes/class-archiver-admin.php',
    __DIR__ . '/../includes/class-archiver-dashboard.php',
);

$sslverify_false_hits = 0;
$bare_wp_remote_get_hits = 0;
$conditional_sslverify_hits = 0;

foreach ($first_party as $file) {
    $src = (string) file_get_contents($file);
    if (preg_match('/sslverify[\'"]?\s*=>\s*false/i', $src)) {
        $sslverify_false_hits++;
    }
    if (preg_match('/\bwp_remote_get\s*\(/', $src)) {
        $bare_wp_remote_get_hits++;
    }
    if (preg_match('/sslverify[\'"]?\s*=>\s*\(/i', $src)) {
        $conditional_sslverify_hits++;
    }
}

assert_true($sslverify_false_hits === 0, 'First-party PHP has 0 disabled TLS sslverify occurrences');
assert_true($bare_wp_remote_get_hits === 0, 'First-party PHP has 0 bare wp_remote_get() calls');
assert_true($conditional_sslverify_hits === 0, 'First-party PHP has 0 conditional sslverify bypasses');

// 2. Runtime verification of Archiver_Cache::fetch_from_wayback and fetch_from_wenpai
require_once __DIR__ . '/../includes/class-archiver-cache.php';

$cache_ref = new ReflectionClass('Archiver_Cache');
$cache = $cache_ref->newInstanceWithoutConstructor();

$wayback_m = $cache_ref->getMethod('fetch_from_wayback');
$wayback_m->setAccessible(true);
$wayback_m->invoke($cache, 'https://wenpai.org/');

$wenpai_m = $cache_ref->getMethod('fetch_from_wenpai');
$wenpai_m->setAccessible(true);
$wenpai_m->invoke($cache, 'https://wenpai.org/');

assert_true(count($GLOBALS['__safe_http_calls']) === 2, 'Archiver_Cache invokes wp_safe_remote_get for wayback & wenpai');
assert_true(count($GLOBALS['__unsafe_http_calls']) === 0, 'Archiver_Cache never invokes bare wp_remote_get');

foreach ($GLOBALS['__safe_http_calls'] as $idx => $call) {
    $label_prefix = $idx === 0 ? 'fetch_from_wayback' : 'fetch_from_wenpai';
    assert_true(($call['args']['sslverify'] ?? null) === true, "{$label_prefix} enforces sslverify => true");
    assert_true(
        isset($call['args']['timeout']) && $call['args']['timeout'] > 0 && $call['args']['timeout'] <= 15,
        "{$label_prefix} sets explicit timeout <= 15s"
    );
    assert_true(
        isset($call['args']['redirection']) && $call['args']['redirection'] >= 0 && $call['args']['redirection'] <= 2,
        "{$label_prefix} sets safe redirection limit <= 2"
    );
}

// 3. Runtime verification of Archiver::trigger_single_service_archive for wenpai service
require_once __DIR__ . '/../includes/class-archiver.php';

$archiver_ref = new ReflectionClass('Archiver');
$archiver = $archiver_ref->newInstanceWithoutConstructor();

$services_prop = $archiver_ref->getProperty('services');
$services_prop->setAccessible(true);
$services_prop->setValue($archiver, array(
    'wenpai' => array(
        'save_url' => 'https://archive.wenpai.org/save/',
    ),
));

$cache_prop = $archiver_ref->getProperty('cache');
$cache_prop->setAccessible(true);
$cache_prop->setValue($archiver, null);

$GLOBALS['__safe_http_calls'] = array();
$ok = $archiver->trigger_single_service_archive('https://wenpai.org/', 'wenpai');

assert_true($ok === true, 'trigger_single_service_archive succeeds on HTTP 200');
assert_true(count($GLOBALS['__safe_http_calls']) === 1, 'trigger_single_service_archive invokes wp_safe_remote_get');
assert_true(count($GLOBALS['__unsafe_http_calls']) === 0, 'trigger_single_service_archive never invokes bare wp_remote_get');
assert_true(($GLOBALS['__safe_http_calls'][0]['args']['sslverify'] ?? null) === true, 'trigger_single_service_archive enforces sslverify => true even for wenpai');
assert_true(
    isset($GLOBALS['__safe_http_calls'][0]['args']['redirection']) && $GLOBALS['__safe_http_calls'][0]['args']['redirection'] <= 2,
    'trigger_single_service_archive enforces safe redirection limit <= 2'
);

echo "\nSummary: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
