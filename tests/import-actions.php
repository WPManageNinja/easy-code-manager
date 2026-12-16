<?php
/**
 * Pins the action fired for each imported snippet.
 *
 * Import writes snippets through Snippet::createSnippet() directly, not through
 * Helper::createSnippet(), so it never fired `fluent_snippets/snippet_created`. It now
 * fires `fluent_snippets/snippet_imported` instead, and a listener such as a history or
 * audit log depends on three things this file checks:
 *
 *   - exactly one action per snippet that was actually written, carrying its file name,
 *     in the order the snippets appear in the file
 *   - no action for a snippet that was refused: a bad code hash, a duplicate of an
 *     existing snippet, missing meta, or PHP that does not compile
 *   - every action fires before the index is rebuilt after the loop, and that rebuild
 *     then lists every imported snippet
 *
 * The import file is built the way exportSnippets() builds one, from snippets written
 * by Helper::createSnippet(), so the hashes and meta are the real format.
 *
 *     php tests/import-actions.php
 *
 * Exit code 0 = pass, 1 = failure.
 *
 * Not shipped: build.sh only copies app/, dist/, language/ and the root files.
 */

namespace FluentSnippets\App\Hooks\Handlers {
    // importSnippets() refuses a tmp_name PHP did not upload. The handler calls it
    // unqualified, so this namespaced stand-in is what it reaches in the test.
    function is_uploaded_file($file) { return is_file($file); }
}

namespace {

$base = dirname(__DIR__) . '/';

$storage = sys_get_temp_dir() . '/fluent-snippets-import-actions-' . getmypid();

if (!is_dir($storage)) {
    mkdir($storage, 0777, true);
}

$uploadFile = $storage . '-upload.json';

register_shutdown_function(function () use ($storage, $uploadFile) {
    foreach (glob($storage . '/{,.}*', GLOB_BRACE) as $file) {
        if (basename($file) === '.' || basename($file) === '..') {
            continue;
        }
        is_dir($file) ? @rmdir($file) : @unlink($file);
    }
    @rmdir($storage);
    @unlink($uploadFile);
});

define('ABSPATH', $base);
define('WP_CONTENT_DIR', $storage);
define('FLUENT_SNIPPETS_STORAGE_DIR', $storage);
define('FLUENT_SNIPPETS_PLUGIN_VERSION', '10.58');

$GLOBALS['fs_test'] = [
    'recording' => false,
    'actions'   => [],
];

function untrailingslashit($string) { return rtrim($string, '/\\'); }
function wp_parse_args($args, $defaults = []) { return array_merge($defaults, (array)$args); }
function wp_mkdir_p($dir) { return is_dir($dir) || mkdir($dir, 0777, true); }
function site_url() { return 'https://example.test'; }
function content_url($path = '') { return 'https://example.test/wp-content' . $path; }
function wp_upload_dir() { return ['basedir' => '/tmp/uploads', 'baseurl' => 'https://example.test/uploads']; }
function apply_filters($tag, $value) { return $value; }
function add_action() {}
function is_wp_error($thing) { return $thing instanceof \WP_Error; }
function sanitize_file_name($name) { return preg_replace('/[^a-zA-Z0-9._-]/', '', $name); }
function sanitize_title($title) { return strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $title)); }
function current_time($type) { return date('Y-m-d H:i:s'); }
function get_current_user_id() { return 1; }
function __($text, $domain = '') { return $text; }
function current_user_can($cap) { return true; }
function wp_is_file_mod_allowed($context) { return true; }
function wp_verify_nonce($nonce, $action) { return $nonce === 'valid-nonce' && $action === 'fluent-snippets'; }

/**
 * Records every action, and with it whether the index on disk already listed the
 * snippet the action is about, which is how the order against the rebuild is checked.
 */
function do_action($tag, ...$args)
{
    if (!$GLOBALS['fs_test']['recording']) {
        return;
    }

    $index = @file_get_contents(FLUENT_SNIPPETS_STORAGE_DIR . '/index.php');
    $first = isset($args[0]) && is_string($args[0]) ? $args[0] : '';

    $GLOBALS['fs_test']['actions'][] = [
        'tag'              => $tag,
        'args'             => $args,
        'indexed_at_fire'  => $first !== '' && $index !== false && strpos($index, $first) !== false,
    ];
}

class FsTestJsonResponse extends \Exception
{
    public $data;
    public $status;

    public function __construct($data, $status)
    {
        parent::__construct('wp_send_json');
        $this->data = $data;
        $this->status = $status;
    }
}

function wp_send_json($data, $status = null) { throw new FsTestJsonResponse($data, $status); }

class WP_Error
{
    private $code;
    private $message;
    private $data;

    public function __construct($code = '', $message = '', $data = [])
    {
        $this->code = $code;
        $this->message = $message;
        $this->data = $data;
    }

    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
    public function add_data($data) { $this->data = $data; }
}

require $base . 'app/Helpers/Arr.php';
require $base . 'app/Helpers/Helper.php';
require $base . 'app/Model/Snippet.php';
require $base . 'app/Services/PhpValidator.php';
require $base . 'app/Services/SnippetErrors.php';
require $base . 'app/Services/Permissions.php';
require $base . 'app/Services/RestAuthoring.php';
require $base . 'app/Http/Controllers/SnippetsController.php';
require $base . 'app/Hooks/Handlers/AdminMenuHandler.php';

use FluentSnippets\App\Helpers\Helper;
use FluentSnippets\App\Hooks\Handlers\AdminMenuHandler;
use FluentSnippets\App\Model\Snippet;

$failures = 0;
$checks = 0;

function check($label, $passed, $detail = '')
{
    global $failures, $checks;
    $checks++;
    if ($passed) {
        echo "  ok    $label\n";
        return;
    }
    $failures++;
    echo "  FAIL  $label" . ($detail ? " — $detail" : '') . "\n";
}

/**
 * Write a snippet through the normal create path and return its export entry, built
 * exactly as exportSnippets() builds one.
 */
function exportEntry($storage, $name, $code)
{
    $fileName = Helper::createSnippet([
        'code' => $code,
        'meta' => ['name' => $name, 'type' => 'PHP', 'run_at' => 'wp', 'status' => 'published'],
    ]);

    if (!is_string($fileName)) {
        fwrite(STDERR, "Could not create the source snippet '$name'\n");
        exit(1);
    }

    [$docBlockArray, $exportedCode] = (new Snippet())->parseBlock(file_get_contents($storage . '/' . $fileName));

    return [
        'file_name' => $fileName,
        'entry'     => [
            'code'      => base64_encode($exportedCode),
            'code_hash' => md5($exportedCode),
            'info'      => $docBlockArray,
        ],
    ];
}

echo "Import fires one action per imported snippet\n";

// The site already has this one, so importing it again must be refused as a duplicate.
$existing = exportEntry($storage, 'Existing Snippet', "add_action('init', function () { return 'existing'; });");

// These are only sources for the import file: written, exported, then removed, so the
// import is the thing that creates them.
$first = exportEntry($storage, 'First Import', "add_action('init', function () { return 'first'; });");
$second = exportEntry($storage, 'Second Import', "add_action('init', function () { return 'second'; });");
$tampered = exportEntry($storage, 'Tampered Hash', "add_action('init', function () { return 'tampered'; });");
$noType = exportEntry($storage, 'Missing Type', "add_action('init', function () { return 'no type'; });");
$broken = exportEntry($storage, 'Broken Code', "add_action('init', function () { return 'broken'; });");

foreach ([$first, $second, $tampered, $noType, $broken] as $source) {
    unlink($storage . '/' . $source['file_name']);
}
Helper::cacheSnippetIndex();

$tampered['entry']['code_hash'] = md5('not the code');

unset($noType['entry']['info']['type']);

$brokenCode = base64_decode($broken['entry']['code']) . "\n\$broken = ;";
$broken['entry']['code'] = base64_encode($brokenCode);
$broken['entry']['code_hash'] = md5($brokenCode);

file_put_contents($uploadFile, json_encode([
    'file_type' => 'fluent_code_snippets',
    'version'   => FLUENT_SNIPPETS_PLUGIN_VERSION,
    'snippets'  => [
        $first['entry'],
        $tampered['entry'],
        $existing['entry'],
        $noType['entry'],
        $broken['entry'],
        $second['entry'],
    ],
]));

$_REQUEST['_nonce'] = 'valid-nonce';
$_FILES['file'] = [
    'name'     => 'snippets.json',
    'type'     => 'application/json',
    'tmp_name' => $uploadFile,
    'error'    => UPLOAD_ERR_OK,
    'size'     => filesize($uploadFile),
];

$response = null;
$GLOBALS['fs_test']['recording'] = true;
try {
    (new AdminMenuHandler())->importSnippets();
} catch (FsTestJsonResponse $sent) {
    $response = $sent;
}
$GLOBALS['fs_test']['recording'] = false;

check('the import responds', $response !== null && $response->status === null, $response ? 'status ' . var_export($response->status, true) : 'no response');

$results = $response ? (array)\FluentSnippets\App\Helpers\Arr::get($response->data, 'snippets', []) : [];

$byName = [];
foreach ($results as $result) {
    $byName[$result['name']] = $result;
}

$imported = array_values(array_filter($results, function ($result) {
    return $result['is_success'] === 'yes';
}));
$importedFiles = array_column($imported, 'file_name');

check('two snippets are imported', count($imported) === 2, count($imported) . ' imported');
check('the two valid snippets are the ones imported, in file order',
    array_column($imported, 'name') === ['First Import', 'Second Import'],
    implode(', ', array_column($imported, 'name')));

// Each is refused by a different check in the loop, so the reason is pinned too: a
// snippet refused for the wrong reason would leave one of those checks untested.
$expectedRefusals = [
    'Tampered Hash'    => 'Invalid code hash',
    'Existing Snippet' => 'Snippet already exists',
    'Missing Type'     => 'Snippet Type is required',
    'Broken Code'      => 'syntax error',
];
foreach ($expectedRefusals as $refused => $reason) {
    $result = isset($byName[$refused]) ? $byName[$refused] : null;
    check("'$refused' is refused: $reason",
        $result && $result['is_success'] === 'no' && strpos($result['reason'], $reason) !== false,
        $result ? $result['is_success'] . ': ' . $result['reason'] : 'not in the response');
}

foreach ($importedFiles as $file) {
    check("$file exists on disk", is_file($storage . '/' . $file));
}

$actions = $GLOBALS['fs_test']['actions'];
$importActions = array_values(array_filter($actions, function ($action) {
    return $action['tag'] === 'fluent_snippets/snippet_imported';
}));

check('snippet_imported fires once per imported snippet', count($importActions) === 2, count($importActions) . ' fired');
check('each action carries one argument, the imported file name, in import order',
    array_map(function ($action) { return $action['args']; }, $importActions) === array_map(function ($file) { return [$file]; }, $importedFiles),
    json_encode(array_column($importActions, 'args')));

$refusedNames = ['tampered-hash', 'existing-snippet', 'missing-type', 'broken-code'];
$refusedFired = array_filter($importActions, function ($action) use ($refusedNames) {
    foreach ($refusedNames as $slug) {
        if (strpos((string)$action['args'][0], $slug) !== false) {
            return true;
        }
    }
    return false;
});
check('no action fires for a refused snippet', !$refusedFired, json_encode(array_column($refusedFired, 'args')));

check('snippet_created is not fired by import', !array_filter($actions, function ($action) {
    return $action['tag'] === 'fluent_snippets/snippet_created';
}));

check('every action fires before the index lists its snippet',
    $importActions && !array_filter(array_column($importActions, 'indexed_at_fire')));

$index = (string)@file_get_contents($storage . '/index.php');
check('the rebuild after the loop lists every imported snippet', $importedFiles && !array_filter($importedFiles, function ($file) use ($index) {
    return strpos($index, $file) === false;
}));

echo "\n$checks checks, $failures failed\n";
exit($failures ? 1 : 0);

}
