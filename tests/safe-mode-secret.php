<?php
/**
 * Pins the safe mode URL check.
 *
 * hash_equals() accepts only strings on PHP 8, so the value has to be checked first.
 * What has to hold:
 *
 *   - anything that is not a string is ignored and the page loads
 *   - a wrong or empty secret is ignored
 *   - a config with no usable secret never matches, not even an empty one
 *   - the right secret still turns safe mode on
 *
 *     php tests/safe-mode-secret.php
 *
 * Exit code 0 = pass, 1 = failure.
 *
 * Not shipped: build.sh only copies app/, dist/, language/ and the root files.
 */

$base = dirname(__DIR__) . '/';

// A matching secret ends in die(), so every case runs in a process of its own.
if (($argv[1] ?? '') === '--case') {
    $case = json_decode($argv[2], true);
    $storage = $argv[3];

    define('ABSPATH', $base);
    define('WP_CONTENT_DIR', $storage);
    define('FLUENT_SNIPPETS_STORAGE_DIR', $storage);

    function untrailingslashit($string) { return rtrim($string, '/\\'); }
    function wp_mkdir_p($dir) { return is_dir($dir) || mkdir($dir, 0777, true); }
    function apply_filters($tag, $value) { return $value; }
    function add_action() {}
    function add_filter() {}
    function add_shortcode() {}
    function admin_url($path = '') { return 'https://example.test/wp-admin/' . $path; }
    function is_wp_error($thing) { return false; }

    require $base . 'app/Helpers/Arr.php';
    require $base . 'app/Helpers/Helper.php';
    require $base . 'app/Hooks/Handlers/CodeHandler.php';

    $_REQUEST = $case['request'];
    (new \FluentSnippets\App\Hooks\Handlers\CodeHandler())->register();
    echo 'LOADED';
    exit(0);
}

$storage = sys_get_temp_dir() . '/fluent-snippets-safe-mode-' . getmypid();
mkdir($storage, 0777, true);

register_shutdown_function(function () use ($storage) {
    foreach (glob($storage . '/{,.}*', GLOB_BRACE) as $file) {
        is_file($file) && @unlink($file);
    }
    @rmdir($storage);
});

$secret = str_repeat('a1', 16);
$right = ['fluent_snippets' => '1', 'snippet_secret' => $secret];

$cases = [
    ['no parameters', [], $secret, false],
    ['an array secret', ['fluent_snippets' => '1', 'snippet_secret' => ['x']], $secret, false],
    ['an array holding the right secret', ['fluent_snippets' => '1', 'snippet_secret' => [$secret]], $secret, false],
    ['a nested array secret', ['fluent_snippets' => '1', 'snippet_secret' => ['a' => ['b' => 'x']]], $secret, false],
    ['a wrong secret', ['fluent_snippets' => '1', 'snippet_secret' => 'wrong'], $secret, false],
    ['an empty secret', ['fluent_snippets' => '1', 'snippet_secret' => ''], $secret, false],
    ['an empty secret against an empty stored one', ['fluent_snippets' => '1', 'snippet_secret' => ''], '', false],
    ['a secret when none is stored', $right, null, false],
    ['the right secret', $right, $secret, true],
];

$failures = 0;

foreach ($cases as [$label, $request, $storedSecret, $expectSafeMode]) {
    $meta = ['force_disabled' => 'no'];
    if ($storedSecret !== null) {
        $meta['secret_key'] = $storedSecret;
    }
    file_put_contents($storage . '/index.php', '<?php return ' . var_export(['meta' => $meta, 'published' => [], 'draft' => [], 'error_files' => []], true) . ';');

    $output = [];
    exec(implode(' ', array_map('escapeshellarg', [PHP_BINARY, '-d', 'display_errors=1', __FILE__, '--case', json_encode(['request' => $request]), $storage])) . ' 2>&1', $output, $exit);
    $output = implode("\n", $output);

    $safeMode = strpos(file_get_contents($storage . '/index.php'), "'force_disabled' => 'yes'") !== false;
    $passed = $exit === 0 && $safeMode === $expectSafeMode && $output === ($expectSafeMode ? '' : 'LOADED');

    echo $passed ? "  ok    $label\n" : "  FAIL  $label: exit $exit, safe mode " . ($safeMode ? 'on' : 'off') . ", $output\n";
    $failures += $passed ? 0 : 1;
}

echo "\n" . count($cases) . " checks, $failures failed\n";

exit($failures ? 1 : 0);
