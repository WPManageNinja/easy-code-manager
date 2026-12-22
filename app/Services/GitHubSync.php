<?php

namespace FluentSnippets\App\Services;

use FluentSnippets\App\Helpers\Helper;

class GitHubSync
{
    const OPTION_SETTINGS = 'fluent_snippets_github_sync_settings';
    const OPTION_STATE = 'fluent_snippets_github_sync_state';
    const TRANSIENT_TREE = 'fluent_snippets_github_sync_tree';
    const TRANSIENT_GROUPS = 'fluent_snippets_github_sync_groups';
    const FILE_PREFIX = 'lib-';

    public static function getDefaults()
    {
        return [
            'repo'            => '',
            'branch'          => 'main',
            'folders'         => 'snippets',
            'exclude_folders' => [],
            'token'           => '',
        ];
    }

    public static function getSettings()
    {
        $saved = get_option(self::OPTION_SETTINGS, []);
        return wp_parse_args(is_array($saved) ? $saved : [], self::getDefaults());
    }

    public static function isTokenLocked()
    {
        return defined('FLUENT_SNIPPETS_GITHUB_TOKEN') && FLUENT_SNIPPETS_GITHUB_TOKEN;
    }

    public static function getEffectiveToken($settings = null)
    {
        if (self::isTokenLocked()) {
            return (string) FLUENT_SNIPPETS_GITHUB_TOKEN;
        }
        if (null === $settings) {
            $settings = self::getSettings();
        }
        return isset($settings['token']) ? (string) $settings['token'] : '';
    }

    public static function parseFolders($foldersRaw)
    {
        if (is_array($foldersRaw)) {
            $parts = array_map('trim', $foldersRaw);
        } else {
            $parts = array_map('trim', explode(',', (string) $foldersRaw));
        }

        $clean = [];
        foreach ($parts as $p) {
            $p = trim(str_replace('\\', '/', (string) $p), '/');
            if ($p !== '') {
                $clean[] = $p;
            }
        }

        return array_values(array_unique($clean));
    }

    public static function sanitizeRepo($repo)
    {
        $repo = trim((string) $repo);
        $repo = preg_replace('#^https?://github\.com/#i', '', $repo);
        $repo = preg_replace('#\.git$#i', '', $repo);
        $repo = trim($repo, '/');

        return preg_match('#^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+$#', $repo) ? $repo : '';
    }

    private static function githubRequest($url, $token = '', $raw = false)
    {
        $version = defined('FLUENT_SNIPPETS_PLUGIN_VERSION') ? FLUENT_SNIPPETS_PLUGIN_VERSION : '1.0';
        $headers = [
            'User-Agent'           => 'WordPress-Fluent-Snippets/' . $version,
            'X-GitHub-Api-Version' => '2022-11-28',
            'Accept'               => $raw ? 'application/vnd.github.raw+json' : 'application/vnd.github+json',
        ];

        if ($token !== '') {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        $response = wp_remote_get($url, [
            'headers' => $headers,
            'timeout' => 20,
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code < 200 || $code >= 300) {
            /* translators: %d: HTTP status code returned by the GitHub API */
            $msg = sprintf(__('GitHub API error (HTTP %d).', 'easy-code-manager'), $code);
            $dec = json_decode($body, true);
            if (is_array($dec) && !empty($dec['message'])) {
                $msg .= ' ' . sanitize_text_field($dec['message']);
            }
            return new \WP_Error('github_sync_http_' . $code, $msg);
        }

        if ($raw) {
            return $body;
        }

        $data = json_decode($body, true);
        if (!is_array($data)) {
            return new \WP_Error('github_sync_json', __('Invalid JSON returned by GitHub API.', 'easy-code-manager'));
        }

        return $data;
    }

    public static function relativeToRoot($remotePath, $folders = [])
    {
        $normalized = ltrim(str_replace('\\', '/', (string) $remotePath), '/');
        foreach ($folders as $folder) {
            $prefix = trim(str_replace('\\', '/', (string) $folder), '/') . '/';
            if ($prefix !== '/' && strpos($normalized, $prefix) === 0) {
                return substr($normalized, strlen($prefix));
            }
        }
        return $normalized;
    }

    public static function isPathExcluded($relativePath, $excludedFolders)
    {
        if (empty($excludedFolders)) {
            return false;
        }

        $relativePath = ltrim(str_replace('\\', '/', (string) $relativePath), '/');
        $dir = strpos($relativePath, '/') !== false ? dirname($relativePath) : '';

        $normalizedExclusions = [];
        foreach ($excludedFolders as $ex) {
            $exClean = trim(str_replace('\\', '/', (string) $ex), '/');
            if ($exClean === '') {
                continue;
            }
            $parts = array_map('sanitize_title', explode('/', $exClean));
            $normalizedExclusions[] = implode('/', $parts);
        }

        if (empty($normalizedExclusions)) {
            return false;
        }

        if ($dir === '' || $dir === '.') {
            return in_array('shared', $normalizedExclusions, true);
        }

        $dirSegments = array_map('sanitize_title', explode('/', trim($dir, '/')));
        $dirSlugPath = implode('/', $dirSegments);

        foreach ($normalizedExclusions as $exSlug) {
            if ($dirSlugPath === $exSlug || strpos($dirSlugPath, $exSlug . '/') === 0) {
                return true;
            }
            if (strpos($exSlug, '/') === false && in_array($exSlug, $dirSegments, true)) {
                return true;
            }
        }

        return false;
    }

    public static function pathToGroup($relativePath)
    {
        $relativePath = ltrim(str_replace('\\', '/', (string) $relativePath), '/');
        if (strpos($relativePath, '/') === false) {
            return 'shared';
        }
        $dir = dirname($relativePath);
        if ($dir === '' || $dir === '.') {
            return 'shared';
        }
        $slug = sanitize_title(basename($dir));
        return $slug !== '' ? $slug : 'shared';
    }

    public static function pathToLocalFilename($remotePath)
    {
        $normalized = ltrim(str_replace('\\', '/', (string) $remotePath), '/');
        $base = basename($normalized, '.php');
        $slug = sanitize_title($base);
        if ($slug === '') {
            $slug = 'snippet';
        }
        $hash = substr(sha1($normalized), 0, 8);
        return self::FILE_PREFIX . $slug . '-' . $hash . '.php';
    }

    private static function resolveLocalFilename($remotePath, $info, $state, $storageDir)
    {
        if (isset($state[$remotePath]['local_file']) && $state[$remotePath]['local_file'] !== '') {
            $tracked = sanitize_file_name($state[$remotePath]['local_file']);
            if (strpos($tracked, self::FILE_PREFIX) === 0) {
                return $tracked;
            }
        }

        return sanitize_file_name($info['local_file']);
    }

    public static function fetchRemoteFiles($force = false)
    {
        if (!$force) {
            $cached = get_transient(self::TRANSIENT_TREE);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $settings = self::getSettings();
        $repo = self::sanitizeRepo($settings['repo']);
        $branch = trim((string) $settings['branch']);
        $token = self::getEffectiveToken($settings);
        $folders = self::parseFolders($settings['folders']);

        if (!$repo) {
            return new \WP_Error('github_sync_repo', __('Enter a valid GitHub repository in owner/repo format.', 'easy-code-manager'));
        }

        if ($branch === '') {
            $branch = 'main';
        }

        $url = sprintf('https://api.github.com/repos/%s/git/trees/%s?recursive=1', $repo, rawurlencode($branch));
        $data = self::githubRequest($url, $token, false);

        if (is_wp_error($data)) {
            return $data;
        }

        $tree = isset($data['tree']) && is_array($data['tree']) ? $data['tree'] : [];
        $files = [];
        $allGroups = [];

        foreach ($tree as $item) {
            if (empty($item['type']) || $item['type'] !== 'blob' || empty($item['path'])) {
                continue;
            }

            $path = $item['path'];
            if (substr(strtolower($path), -4) !== '.php') {
                continue;
            }

            $matchedRoot = '';
            if (!empty($folders)) {
                foreach ($folders as $folder) {
                    if (strpos($path, $folder . '/') === 0) {
                        $matchedRoot = $folder;
                        break;
                    }
                }
                if ($matchedRoot === '') {
                    continue;
                }
            }

            $relativePath = $matchedRoot !== '' ? substr($path, strlen($matchedRoot) + 1) : $path;
            $group = self::pathToGroup($relativePath);
            if (!isset($allGroups[$group])) {
                $allGroups[$group] = 0;
            }
            $allGroups[$group]++;

            $files[$path] = [
                'path'          => $path,
                'relative_path' => $relativePath,
                'sha'           => isset($item['sha']) ? (string) $item['sha'] : '',
                'size'          => isset($item['size']) ? (int) $item['size'] : 0,
                'local_file'    => self::pathToLocalFilename($path),
                'group'         => $group,
                'label'         => ucwords(str_replace(['-', '_'], ' ', basename($path, '.php'))),
            ];
        }

        ksort($allGroups);
        ksort($files);

        set_transient(self::TRANSIENT_GROUPS, $allGroups, 15 * MINUTE_IN_SECONDS);
        set_transient(self::TRANSIENT_TREE, $files, 15 * MINUTE_IN_SECONDS);

        return $files;
    }

    public static function parseFluentHeader($content)
    {
        $meta = [];
        if (preg_match('#//\s*<Internal Doc Start>\s*/\*(.*?)\*/#is', $content, $m)) {
            $lines = preg_split('/\r\n|\r|\n/', $m[1]);
            foreach ($lines as $line) {
                if (preg_match('/^\s*\*?\s*@([a-zA-Z0-9_-]+)\s*:\s*(.*)\s*$/', $line, $kv)) {
                    $meta[strtolower($kv[1])] = trim($kv[2]);
                }
            }
        }
        return $meta;
    }

    private static function extractDocBlock($content)
    {
        $head = substr(ltrim($content), 0, 4000);
        if (!preg_match('#^(?:<\?php\s*)?/\*\*(.*?)\*/#is', $head, $doc)) {
            if (!preg_match('#^(?:<\?php\s*)?/\*(.*?)\*/#is', $head, $doc)) {
                return '';
            }
        }

        return $doc[1];
    }

    private static function extractDocField($content, $keys)
    {
        $block = self::extractDocBlock($content);
        if ($block === '') {
            return '';
        }

        foreach ($keys as $key) {
            if (preg_match('/^\s*\*?\s*' . preg_quote($key, '/') . '\s*:\s*(.+)$/im', $block, $m)) {
                return trim($m[1]);
            }
        }

        return '';
    }

    private static function stripLeadingPhpTag($code)
    {
        $code = ltrim($code);
        if (strpos($code, '<?php') === 0) {
            $code = substr($code, 5);
        }
        return ltrim($code, "\r\n");
    }

    private static function bodyStartsWithNamespaceOrDeclare($body)
    {
        $trimmed = ltrim($body);
        while (strpos($trimmed, '//') === 0 || strpos($trimmed, '#') === 0 || strpos($trimmed, '/*') === 0) {
            if (strpos($trimmed, '/*') === 0) {
                $end = strpos($trimmed, '*/');
                if ($end === false) {
                    return false;
                }
                $trimmed = ltrim(substr($trimmed, $end + 2));
            } else {
                $nl = strpos($trimmed, "\n");
                if ($nl === false) {
                    return false;
                }
                $trimmed = ltrim(substr($trimmed, $nl + 1));
            }
        }

        return (bool) preg_match('/^(namespace|declare)\b/i', $trimmed);
    }

    public static function validatePhpSyntax($code)
    {
        try {
            token_get_all($code, TOKEN_PARSE);
            return true;
        } catch (\ParseError $e) {
            /* translators: %s: PHP parse error message */
            return new \WP_Error('github_sync_php_syntax', sprintf(__('PHP syntax error: %s', 'easy-code-manager'), $e->getMessage()));
        }
    }

    public static function buildFluentFile($remoteCode, $remotePath, $existingLocalContent = '', $relativePath = '')
    {
        $existingMeta = $existingLocalContent !== '' ? self::parseFluentHeader($existingLocalContent) : [];
        $remoteMeta = self::parseFluentHeader($remoteCode);

        $fallbackName = ucwords(str_replace(['-', '_'], ' ', basename($remotePath, '.php')));
        $title = self::extractDocField($remoteCode, ['Title', 'Plugin Name']);
        $desc = self::extractDocField($remoteCode, ['Description', 'Usage']);
        $groupDefault = self::pathToGroup($relativePath !== '' ? $relativePath : $remotePath);
        $runAtDefault = (stripos(self::extractDocBlock($remoteCode), 'Admin Only') !== false) ? 'backend' : 'all';

        $name = !empty($remoteMeta['name']) ? $remoteMeta['name'] : ($title !== '' ? $title : $fallbackName);
        $description = !empty($remoteMeta['description']) ? $remoteMeta['description'] : $desc;
        $type = !empty($remoteMeta['type']) ? $remoteMeta['type'] : 'PHP';
        $runAt = !empty($existingMeta['run_at']) ? $existingMeta['run_at'] : (!empty($remoteMeta['run_at']) ? $remoteMeta['run_at'] : $runAtDefault);
        $priority = !empty($existingMeta['priority']) ? $existingMeta['priority'] : (!empty($remoteMeta['priority']) ? $remoteMeta['priority'] : '10');
        $status = !empty($existingMeta['status']) ? $existingMeta['status'] : 'draft';
        $group = array_key_exists('group', $existingMeta)
            ? $existingMeta['group']
            : (array_key_exists('group', $remoteMeta) ? $remoteMeta['group'] : $groupDefault);
        $tags = array_key_exists('tags', $existingMeta)
            ? $existingMeta['tags']
            : (array_key_exists('tags', $remoteMeta) ? $remoteMeta['tags'] : 'github-sync');
        $condition = !empty($existingMeta['condition']) ? $existingMeta['condition'] : (!empty($remoteMeta['condition']) ? $remoteMeta['condition'] : '{"status":"no","run_if":"assertive","items":[[]]}');

        $body = $remoteCode;
        if (preg_match('#^<\?php\s*//\s*<Internal Doc Start>.*?//\s*<Internal Doc End>\s*\?>\s*#is', $body)) {
            $body = preg_replace('#^<\?php\s*//\s*<Internal Doc Start>.*?//\s*<Internal Doc End>\s*\?>\s*#is', '', $body);
        }
        $body = self::stripLeadingPhpTag($body);

        $cleanLine = function ($v) {
            return trim((string) Helper::sanitizeMetaValue((string) $v));
        };

        $now = current_time('mysql');
        $userId = get_current_user_id() ? get_current_user_id() : 1;
        $createdBy = !empty($existingMeta['created_by']) ? $existingMeta['created_by'] : (string) $userId;
        $createdAt = !empty($existingMeta['created_at']) ? $existingMeta['created_at'] : $now;

        $header = "<?php\n";
        $header .= "// <Internal Doc Start>\n";
        $header .= "/*\n";
        $header .= " * @name: " . $cleanLine($name) . "\n";
        $header .= " * @tags: " . $cleanLine($tags) . "\n";
        $header .= " * @description: " . $cleanLine($description) . "\n";
        $header .= " * @type: " . $cleanLine($type) . "\n";
        $header .= " * @status: " . $cleanLine($status) . "\n";
        $header .= " * @created_by: " . $cleanLine($createdBy) . "\n";
        $header .= " * @created_at: " . $cleanLine($createdAt) . "\n";
        $header .= " * @updated_at: " . $cleanLine($now) . "\n";
        $header .= " * @is_valid: 1\n";
        $header .= " * @updated_by: " . (int) $userId . "\n";
        $header .= " * @priority: " . $cleanLine($priority) . "\n";
        $header .= " * @group: " . $cleanLine($group) . "\n";
        $header .= " * @condition: " . $cleanLine($condition) . "\n";
        $header .= " * @load_as_file: \n";
        $header .= " * @run_at: " . $cleanLine($runAt) . "\n";
        $header .= " */\n";
        $header .= "// <Internal Doc End> ?>\n";
        $header .= "<?php\n";

        if (stripos($body, 'ABSPATH') === false && !self::bodyStartsWithNamespaceOrDeclare($body)) {
            $header .= "if ( ! defined( 'ABSPATH' ) ) { exit; }\n\n";
        }

        return $header . ltrim($body, "\r\n");
    }

    public static function getStatus($forceRefresh = false)
    {
        $settings = self::getSettings();
        $state = get_option(self::OPTION_STATE, []);
        $state = is_array($state) ? $state : [];
        $storageDir = Helper::getStorageDir();
        $storageOk = is_dir($storageDir) && is_writable($storageDir);
        $folders = self::parseFolders($settings['folders']);
        $excludedList = self::parseFolders($settings['exclude_folders']);
        $excludedMap = array_flip(array_map('sanitize_title', $excludedList));
        $hasRepo = self::sanitizeRepo($settings['repo']) !== '';

        $remoteFiles = $hasRepo ? self::fetchRemoteFiles($forceRefresh) : new \WP_Error('github_sync_unconfigured', '');
        $remoteGroups = get_transient(self::TRANSIENT_GROUPS);
        $remoteGroups = is_array($remoteGroups) ? $remoteGroups : [];

        $connected = $hasRepo && !is_wp_error($remoteFiles) && is_array($remoteFiles);
        $error = ($hasRepo && is_wp_error($remoteFiles)) ? $remoteFiles->get_error_message() : '';

        $groupsOut = [];
        $countUpdates = 0;
        $countNew = 0;
        $countUpToDate = 0;

        if ($connected) {
            foreach ($remoteFiles as $path => $info) {
                $relativePath = isset($info['relative_path']) ? $info['relative_path'] : self::relativeToRoot($path, $folders);
                if (self::isPathExcluded($relativePath, $excludedList)) {
                    continue;
                }

                $localFile = self::resolveLocalFilename($path, $info, $state, $storageDir);
                $localPath = $storageDir . DIRECTORY_SEPARATOR . $localFile;
                $localExists = file_exists($localPath);
                $savedSha = isset($state[$path]['sha']) ? (string) $state[$path]['sha'] : '';
                $savedLocalHash = isset($state[$path]['local_hash']) ? (string) $state[$path]['local_hash'] : '';
                $syncedAt = isset($state[$path]['synced_at']) ? (string) $state[$path]['synced_at'] : '';
                $localName = $info['label'];
                $localStatus = 'none';

                if ($localExists) {
                    $localMeta = self::parseFluentHeader((string) file_get_contents($localPath));
                    if (!empty($localMeta['name'])) {
                        $localName = $localMeta['name'];
                    }
                    $localStatus = !empty($localMeta['status']) ? $localMeta['status'] : 'draft';
                }

                $localChanged = false;
                if ($localExists && $savedLocalHash !== '') {
                    $currentLocalHash = @sha1_file($localPath);
                    $localChanged = ($currentLocalHash !== false && $currentLocalHash !== $savedLocalHash);
                }

                if (!$localExists) {
                    $syncStatus = 'new';
                    $countNew++;
                } elseif ($savedSha !== '' && $savedSha === $info['sha'] && !$localChanged) {
                    $syncStatus = 'ok';
                    $countUpToDate++;
                } else {
                    $syncStatus = 'update';
                    $countUpdates++;
                }

                $group = $info['group'];
                if (!isset($groupsOut[$group])) {
                    $groupsOut[$group] = [
                        'name'  => $group,
                        'items' => [],
                    ];
                }

                $groupsOut[$group]['items'][] = [
                    'path'         => $path,
                    'sha'          => $info['sha'],
                    'size'         => $info['size'],
                    'file_name'    => basename($path),
                    'local_file'   => $localFile,
                    'group'        => $group,
                    'display_name' => $localName,
                    'local_status' => $localStatus,
                    'sync_status'  => $syncStatus,
                    'synced_at'    => $syncedAt,
                ];
            }
            ksort($groupsOut);
        }

        $folderVisibility = $remoteGroups;
        foreach ($excludedList as $savedEx) {
            $savedSlug = sanitize_title($savedEx);
            $found = false;
            foreach ($folderVisibility as $gName => $gCount) {
                if (sanitize_title($gName) === $savedSlug) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $folderVisibility[$savedEx] = null;
            }
        }
        ksort($folderVisibility);

        $availableFolders = [];
        foreach ($folderVisibility as $gName => $gCount) {
            $availableFolders[] = [
                'name'     => $gName,
                'count'    => $gCount,
                'excluded' => isset($excludedMap[sanitize_title($gName)]),
            ];
        }

        return [
            'settings' => [
                'repo'            => $settings['repo'],
                'branch'          => $settings['branch'],
                'folders'         => $settings['folders'],
                'exclude_folders' => $excludedList,
                'has_token'       => !empty($settings['token']) || self::isTokenLocked(),
                'has_saved_token' => !empty($settings['token']),
                'token_locked'    => self::isTokenLocked(),
            ],
            'storage_ok'        => $storageOk,
            'storage_dir'       => $storageDir,
            'configured'        => $hasRepo,
            'connected'         => $connected,
            'error'             => $error,
            'counts'            => [
                'updates'    => $countUpdates,
                'new'        => $countNew,
                'up_to_date' => $countUpToDate,
            ],
            'available_folders' => $availableFolders,
            'groups'            => array_values($groupsOut),
        ];
    }

    public static function saveSettings($params)
    {
        $current = self::getSettings();
        $repoRaw = isset($params['repo']) ? trim((string) $params['repo']) : '';
        $repo = $repoRaw !== '' ? self::sanitizeRepo($repoRaw) : '';

        if ($repoRaw !== '' && $repo === '') {
            return new \WP_Error('github_sync_invalid_repo', __('Invalid GitHub repository format. Use owner/repo.', 'easy-code-manager'));
        }

        $branch = isset($params['branch']) ? sanitize_text_field($params['branch']) : 'main';
        $folders = isset($params['folders']) ? sanitize_text_field($params['folders']) : '';
        $token = isset($params['token']) ? trim((string) $params['token']) : '';
        $clearToken = !empty($params['clear_token']);

        if (isset($params['exclude_folders']) && is_array($params['exclude_folders'])) {
            $excludeFolders = self::parseFolders(array_map('sanitize_text_field', $params['exclude_folders']));
        } else {
            $excludeFolders = self::parseFolders($current['exclude_folders']);
        }

        if ($clearToken) {
            $newToken = '';
        } elseif ($token !== '') {
            $newToken = $token;
        } else {
            $newToken = isset($current['token']) ? $current['token'] : '';
        }

        update_option(self::OPTION_SETTINGS, [
            'repo'            => $repo,
            'branch'          => $branch !== '' ? $branch : 'main',
            'folders'         => $folders,
            'exclude_folders' => $excludeFolders,
            'token'           => $newToken,
        ], false);

        delete_transient(self::TRANSIENT_TREE);
        delete_transient(self::TRANSIENT_GROUPS);

        return true;
    }

    public static function saveExclusions($excludedFolders)
    {
        $current = self::getSettings();
        $current['exclude_folders'] = self::parseFolders(array_map('sanitize_text_field', $excludedFolders));
        update_option(self::OPTION_SETTINGS, $current, false);
        return true;
    }

    public static function pullSnippets($selectedPaths)
    {
        if (empty($selectedPaths) || !is_array($selectedPaths)) {
            return new \WP_Error('github_sync_empty', __('No snippets selected to sync.', 'easy-code-manager'));
        }

        $files = self::fetchRemoteFiles(true);
        if (is_wp_error($files)) {
            return $files;
        }

        $storageDir = Helper::getStorageDir();
        if (!is_dir($storageDir) && !wp_mkdir_p($storageDir)) {
            /* translators: %s: filesystem path of the snippets storage directory */
            return new \WP_Error('github_sync_storage', sprintf(__('Storage folder could not be created: %s', 'easy-code-manager'), $storageDir));
        }

        $settings = self::getSettings();
        $repo = self::sanitizeRepo($settings['repo']);
        $branch = $settings['branch'] !== '' ? $settings['branch'] : 'main';
        $token = self::getEffectiveToken($settings);
        $folders = self::parseFolders($settings['folders']);
        $state = get_option(self::OPTION_STATE, []);
        if (!is_array($state)) {
            $state = [];
        }

        $synced = 0;
        $errors = [];

        foreach ($selectedPaths as $path) {
            $path = (string) $path;
            if (!isset($files[$path])) {
                continue;
            }

            $info = $files[$path];
            $relativePath = isset($info['relative_path']) ? $info['relative_path'] : self::relativeToRoot($path, $folders);
            $localName = self::resolveLocalFilename($path, $info, $state, $storageDir);
            if (strpos($localName, self::FILE_PREFIX) !== 0) {
                continue;
            }

            $targetPath = $storageDir . DIRECTORY_SEPARATOR . $localName;
            if (file_exists($targetPath) && !isset($state[$path])) {
                $ownedByOther = false;
                foreach ($state as $otherPath => $entry) {
                    if ($otherPath !== $path && isset($entry['local_file']) && $entry['local_file'] === $localName) {
                        $ownedByOther = true;
                        break;
                    }
                }
                if ($ownedByOther) {
                    /* translators: %s: conflicting local snippet filename */
                    $errors[] = $path . ': ' . sprintf(__('Target filename %s is already tracked by another snippet.', 'easy-code-manager'), $localName);
                    continue;
                }
            }

            $encodedPath = implode('/', array_map('rawurlencode', explode('/', $path)));
            $url = sprintf('https://api.github.com/repos/%s/contents/%s?ref=%s', $repo, $encodedPath, rawurlencode($branch));
            $rawCode = self::githubRequest($url, $token, true);

            if (is_wp_error($rawCode)) {
                $errors[] = $path . ': ' . $rawCode->get_error_message();
                continue;
            }

            // Read existing local metadata immediately before writing so concurrent edits are not lost during the HTTP fetch.
            $existing = file_exists($targetPath) ? (string) file_get_contents($targetPath) : '';
            $finalCode = self::buildFluentFile($rawCode, $path, $existing, $relativePath);

            $validation = self::validatePhpSyntax($finalCode);
            if (is_wp_error($validation)) {
                $errors[] = $path . ': ' . $validation->get_error_message();
                continue;
            }

            $written = Helper::atomicPut($targetPath, $finalCode);
            if (false === $written) {
                /* translators: %s: snippet filename */
                $errors[] = $path . ': ' . sprintf(__('Failed to write %s', 'easy-code-manager'), $localName);
                continue;
            }

            Helper::invalidateOpcache($targetPath);

            $state[$path] = [
                'sha'        => $info['sha'],
                'local_file' => $localName,
                'local_hash' => sha1($finalCode),
                'synced_at'  => current_time('mysql'),
            ];
            $synced++;
        }

        update_option(self::OPTION_STATE, $state, false);

        if ($synced > 0) {
            $indexed = Helper::cacheSnippetIndex();
            if (is_wp_error($indexed)) {
                $errors[] = $indexed->get_error_message();
            } elseif ($indexed === false) {
                $errors[] = __('Failed to rebuild the snippet index.', 'easy-code-manager');
            }
        }

        return [
            'synced' => $synced,
            'errors' => $errors,
        ];
    }
}
