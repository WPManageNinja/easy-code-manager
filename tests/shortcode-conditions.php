<?php
/**
 * Pins Advanced Conditions on [fluent_snippet] shortcodes.
 *
 * The shortcode handler read `condition` while the model returns it under `meta`, so
 * conditions on shortcode snippets had no effect.
 *
 *     php tests/shortcode-conditions.php
 *
 * Exit code 0 = pass, 1 = failure.
 *
 * Not shipped: build.sh only copies app/, dist/, language/ and the root files.
 */

$base = dirname(__DIR__) . '/';
$storage = sys_get_temp_dir() . '/fluent-snippets-shortcode-' . getmypid();
mkdir($storage, 0777, true);

register_shutdown_function(function () use ($storage) {
    foreach (glob($storage . '/{,.}*', GLOB_BRACE) as $file) {
        is_file($file) && @unlink($file);
    }
    @rmdir($storage);
});

define('ABSPATH', $base);
define('WP_CONTENT_DIR', $storage);
define('FLUENT_SNIPPETS_STORAGE_DIR', $storage);
define('FLUENT_SNIPPETS_PLUGIN_VERSION', '10.58');

// Roles of whoever is viewing the page; null is a logged-out visitor.
$viewer = null;

function untrailingslashit($string) { return rtrim($string, '/\\'); }
function wp_parse_args($args, $defaults = []) { return array_merge($defaults, (array)$args); }
function wp_mkdir_p($dir) { return is_dir($dir) || mkdir($dir, 0777, true); }
function apply_filters($tag, $value) { return $value; }
function add_action() {}
function add_filter() {}
function add_shortcode() {}
function is_wp_error($thing) { return $thing instanceof \WP_Error; }
function sanitize_file_name($name) { return preg_replace('/[^a-zA-Z0-9._-]/', '', $name); }
function shortcode_atts($pairs, $atts) { return array_merge($pairs, array_intersect_key($atts, $pairs)); }
function wp_kses_post($text) { return $text; }
function __($text, $domain = '') { return $text; }
function is_user_logged_in() { return $GLOBALS['viewer'] !== null; }
function get_current_user_id() { return $GLOBALS['viewer'] === null ? 0 : 5; }
function get_user_by($field, $id) { return (object)['roles' => $GLOBALS['viewer']]; }
function current_user_can($cap) { return in_array('administrator', (array)$GLOBALS['viewer'], true); }

class WP_Error
{
    public function __construct($code = '', $message = '') {}
    public function get_error_message() { return 'error'; }
}

require $base . 'app/Helpers/Arr.php';
require $base . 'app/Helpers/Helper.php';
require $base . 'app/Model/Snippet.php';
require $base . 'app/Services/FluentSnippetCondition.php';
require $base . 'app/Services/CodeRunner.php';
require $base . 'app/Hooks/Handlers/CodeHandler.php';

$failures = 0;
$checks = 0;

function check($label, $passed, $detail = '')
{
    global $failures, $checks;
    $checks++;
    $failures += $passed ? 0 : 1;
    echo $passed ? "  ok    $label\n" : "  FAIL  $label: $detail\n";
}

function writeShortcodeSnippet($fileName, $condition)
{
    $content = "<?php\n// <Internal Doc Start>\n/*\n*";
    foreach (['name' => 'Probe', 'status' => 'published', 'type' => 'php_content', 'run_at' => 'shortcode', 'condition' => json_encode($condition)] as $key => $value) {
        $content .= "\n* @$key: $value";
    }
    $content .= "\n*/\n?>\n<?php if (!defined(\"ABSPATH\")) { return;} // <Internal Doc End> ?>\n";
    file_put_contents(FLUENT_SNIPPETS_STORAGE_DIR . '/' . $fileName, $content . "<?php \$GLOBALS['ran']++; ?>MEMBERS ONLY");
}

function render($fileName, $viewer)
{
    $GLOBALS['viewer'] = $viewer;
    $GLOBALS['ran'] = 0;
    return (new \FluentSnippets\App\Hooks\Handlers\CodeHandler())->handleShortcode(['id' => basename($fileName, '.php')]);
}

$rule = function ($key, $operator, $value, $status = 'yes') {
    return ['status' => $status, 'run_if' => 'assertive', 'items' => [[['source' => ['user', $key], 'operator' => $operator, 'value' => $value]]]];
};

writeShortcodeSnippet('1-open.php', ['status' => 'no', 'run_if' => 'assertive', 'items' => [[]]]);
writeShortcodeSnippet('2-members.php', $rule('authenticated', '=', 'yes'));
writeShortcodeSnippet('3-admins.php', $rule('role', 'in', ['administrator']));
writeShortcodeSnippet('4-switched-off.php', $rule('authenticated', '=', 'yes', 'no'));

$admin = ['administrator'];
$subscriber = ['subscriber'];

foreach ([
    ['no conditions, visitor', '1-open.php', null, true],
    ['logged-in only, visitor', '2-members.php', null, false],
    ['logged-in only, subscriber', '2-members.php', $subscriber, true],
    ['administrators only, visitor', '3-admins.php', null, false],
    ['administrators only, subscriber', '3-admins.php', $subscriber, false],
    ['administrators only, administrator', '3-admins.php', $admin, true],
    ['conditions switched off, visitor', '4-switched-off.php', null, true],
] as [$label, $fileName, $viewer_, $expectRun]) {
    $output = render($fileName, $viewer_);
    $shown = $GLOBALS['ran'] === 1 && strpos($output, 'MEMBERS ONLY') !== false;
    $silent = $GLOBALS['ran'] === 0 && $output === '';
    check($label . ($expectRun ? ' runs' : ' does not run'), $expectRun ? $shown : $silent, var_export($output, true));
}

echo "\n$checks checks, $failures failed\n";

exit($failures ? 1 : 0);
