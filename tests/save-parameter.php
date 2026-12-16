<?php
/**
 * Pins when fluent_saving_snippet_name is honoured.
 *
 * The editor sends it so a snippet is not already running while its new code is checked.
 * It applies only to users who can save a snippet, the same capabilities saving needs.
 *
 * Runs against CodeRunner and against the standalone copy in mu.stub.
 *
 *     php tests/save-parameter.php
 *
 * Exit code 0 = pass, 1 = failure.
 *
 * Not shipped: build.sh only copies app/, dist/, language/ and the root files.
 */

$base = dirname(__DIR__) . '/';
$storage = sys_get_temp_dir() . '/fluent-snippets-save-param-' . getmypid();
mkdir($storage, 0777, true);

register_shutdown_function(function () use ($storage) {
    foreach (glob($storage . '/*') as $file) {
        @unlink($file);
    }
    @rmdir($storage);
});

define('ABSPATH', $base);
define('WP_CONTENT_DIR', $storage);
define('FLUENT_SNIPPETS_STORAGE_DIR', $storage);

$caps = [];
$hooks = [];

function untrailingslashit($string) { return rtrim($string, '/\\'); }
function content_url($path = '') { return 'https://example.test/wp-content' . $path; }
function site_url() { return 'https://example.test'; }
function wp_upload_dir() { return ['basedir' => '/tmp/uploads', 'baseurl' => 'https://example.test/uploads']; }
function apply_filters($tag, $value) { return $value; }
function do_action() {}
function add_action($hook, $callback) { $GLOBALS['hooks'][$hook][] = $callback; }
function sanitize_file_name($name) { return $name; }
function is_admin() { return false; }
function wp_get_current_user() {}
function current_user_can($cap) { return in_array($cap, $GLOBALS['caps'], true); }

require $base . 'app/Helpers/Arr.php';
require $base . 'app/Helpers/Helper.php';
require $base . 'app/Services/FluentSnippetCondition.php';
require $base . 'app/Services/CodeRunner.php';

// Included from a copy because the stub has no .php extension of its own to load by.
copy($base . 'app/Services/mu.stub', $storage . '/mu-copy.php');
require $storage . '/mu-copy.php';

// The runner loads a snippet file once per process, so every case gets its own pair.
function publishSnippets($number)
{
    $storage = FLUENT_SNIPPETS_STORAGE_DIR;
    $published = [];
    foreach (['restrict', 'other'] as $name) {
        $fileName = "$number-$name.php";
        $published[$fileName] = ['type' => 'PHP', 'run_at' => 'all', 'condition' => [], 'file_name' => $fileName];
        file_put_contents("$storage/$fileName", "<?php \$GLOBALS['ran'][] = '$name';");
    }
    file_put_contents("$storage/index.php", '<?php return ' . var_export(['meta' => ['force_disabled' => 'no'], 'published' => $published, 'error_files' => []], true) . ';');
}

$siteAdmin = ['manage_options'];
$author = ['manage_options', 'install_plugins', 'unfiltered_html'];
$both = ['restrict', 'other'];

$cases = [
    ['no parameter, author', $author, null, $both],
    ['visitor', [], '%d-restrict.php', $both],
    ['site admin on a network', $siteAdmin, '%d-restrict.php', $both],
    ['install_plugins without unfiltered_html', ['manage_options', 'install_plugins'], '%d-restrict.php', $both],
    ['author saving that snippet', $author, '%d-restrict.php', ['other']],
    ['author sending an array', $author, ['%d-restrict.php'], $both],
];

$failures = 0;
$checks = 0;

foreach (['FluentSnippets\App\Services\CodeRunner', 'FluentSnippets\Mu\CodeRunner'] as $class) {
    echo "\n$class\n";
    foreach ($cases as [$label, $caseCaps, $parameter, $expected]) {
        $caps = $caseCaps;
        $hooks = [];
        $ran = [];
        $checks++;
        publishSnippets($checks);
        $_REQUEST = $parameter === null ? [] : ['fluent_saving_snippet_name' => str_replace('%d', (string)$checks, $parameter)];

        (new $class())->runSnippets();
        foreach ($hooks['setup_theme'] ?? [] as $callback) {
            $callback();
        }

        $passed = $ran === $expected;
        $failures += $passed ? 0 : 1;
        echo $passed ? "  ok    $label\n" : "  FAIL  $label: ran " . json_encode($ran) . "\n";
    }
}

echo "\n$checks checks, $failures failed\n";

exit($failures ? 1 : 0);
