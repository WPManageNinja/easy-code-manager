<?php
/**
 * Pins the status and tag filters of the snippet list.
 *
 * The filters have to run before the list is cut into pages, or a snippet past the first
 * page is never found.
 *
 *     php tests/list-status.php
 *
 * Exit code 0 = pass, 1 = failure.
 *
 * Not shipped: build.sh only copies app/, dist/, language/ and the root files.
 */

$base = dirname(__DIR__) . '/';
$storage = sys_get_temp_dir() . '/fluent-snippets-list-status-' . getmypid();
mkdir($storage, 0777, true);

register_shutdown_function(function () use ($storage) {
    @unlink($storage . '/index.php');
    @rmdir($storage);
});

define('ABSPATH', $base);
define('WP_CONTENT_DIR', $storage);
define('FLUENT_SNIPPETS_STORAGE_DIR', $storage);

function untrailingslashit($string) { return rtrim($string, '/\\'); }
function wp_parse_args($args, $defaults = []) { return array_merge($defaults, (array)$args); }
function apply_filters($tag, $value) { return $value; }

require $base . 'app/Helpers/Arr.php';
require $base . 'app/Helpers/Helper.php';
require $base . 'app/Model/Snippet.php';

use FluentSnippets\App\Model\Snippet;

$row = function ($name, $status, $day) {
    return ['name' => $name, 'description' => '', 'tags' => '', 'group' => '', 'type' => 'PHP', 'status' => $status, 'created_at' => "2026-01-$day 00:00:00"];
};

file_put_contents($storage . '/index.php', '<?php return ' . var_export([
    'meta'        => ['secret_key' => 'x'],
    'published'   => ['on-1.php' => $row('on-1', 'published', '04'), 'on-2.php' => $row('on-2', 'published', '05'), 'on-broken.php' => $row('on-broken', 'published', '06')],
    'draft'       => ['off-old.php' => array_merge($row('off-old', 'draft', '01'), ['tags' => 'old, 0']), 'off-broken.php' => $row('off-broken', 'draft', '02')],
    'error_files' => ['on-broken.php' => 'Error', 'off-broken.php' => 'Error'],
], true) . ';');

$failures = 0;
$checks = 0;

foreach ([
    ['', ['on-broken', 'on-2'], 5],
    ['', ['off-old'], 1, 'old'],
    ['', ['off-old'], 1, '0'],
    ['active', ['on-2', 'on-1'], 2],
    ['inactive', ['off-old'], 1],
    ['paused', ['on-broken', 'off-broken'], 2],
] as $case) {
    [$status, $names, $total] = $case;
    $tag = $case[3] ?? '';
    $page = (new Snippet(['status' => $status, 'tag' => $tag, 'sort_by' => 'created_at', 'sort_order' => 'desc']))->getIndexedSnippets(2, 1);
    $passed = array_column($page['data'], 'name') === $names && $page['total'] === $total;
    $checks++;
    $failures += $passed ? 0 : 1;
    echo ($passed ? '  ok    ' : '  FAIL  ') . ($status ?: 'any status') . ($tag === '' ? '' : ", tag $tag") . ($passed ? '' : ': ' . json_encode($page)) . "\n";
}

echo "\n$checks checks, $failures failed\n";

exit($failures ? 1 : 0);
