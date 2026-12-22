<?php

namespace FluentSnippets\App\Http\Controllers;

use FluentSnippets\App\Services\GitHubSync;

class GitHubSyncController
{
    public static function getStatus(\WP_REST_Request $request)
    {
        if ($restricted = self::denyUnlessCanManage()) {
            return $restricted;
        }

        return GitHubSync::getStatus(false);
    }

    public static function refresh(\WP_REST_Request $request)
    {
        if ($restricted = self::denyUnlessCanManage()) {
            return $restricted;
        }

        $status = GitHubSync::getStatus(true);
        if (!$status['connected'] && !empty($status['error'])) {
            return new \WP_Error('github_sync_refresh_failed', $status['error']);
        }

        return $status;
    }

    public static function saveSettings(\WP_REST_Request $request)
    {
        if ($restricted = self::denyUnlessCanModify()) {
            return $restricted;
        }

        $params = $request->get_param('settings');
        if (!is_array($params)) {
            return new \WP_Error('invalid_settings', __('Invalid settings.', 'easy-code-manager'));
        }

        $result = GitHubSync::saveSettings($params);
        if (is_wp_error($result)) {
            return $result;
        }

        return array_merge(
            ['message' => __('GitHub sync settings saved.', 'easy-code-manager')],
            GitHubSync::getStatus(false)
        );
    }

    public static function saveExclusions(\WP_REST_Request $request)
    {
        if ($restricted = self::denyUnlessCanModify()) {
            return $restricted;
        }

        $excluded = $request->get_param('exclude_folders');
        if (!is_array($excluded)) {
            $excluded = [];
        }

        GitHubSync::saveExclusions($excluded);

        return array_merge(
            ['message' => __('Folder visibility updated.', 'easy-code-manager')],
            GitHubSync::getStatus(false)
        );
    }

    public static function pullSnippets(\WP_REST_Request $request)
    {
        if ($restricted = self::denyUnlessCanModify()) {
            return $restricted;
        }

        $paths = $request->get_param('paths');
        if (!is_array($paths)) {
            $paths = [];
        }

        $result = GitHubSync::pullSnippets($paths);
        if (is_wp_error($result)) {
            return $result;
        }

        /* translators: %d: number of snippets synced from GitHub */
        $message = sprintf(
            _n(
                'Synced %d snippet from GitHub. New snippets start as draft.',
                'Synced %d snippets from GitHub. New snippets start as draft.',
                $result['synced'],
                'easy-code-manager'
            ),
            $result['synced']
        );

        return array_merge(
            [
                'message' => $message,
                'synced'  => $result['synced'],
                'errors'  => $result['errors'],
            ],
            GitHubSync::getStatus(false)
        );
    }

    private static function denyUnlessCanManage()
    {
        if (current_user_can('unfiltered_html') && current_user_can('manage_options')) {
            return false;
        }

        return new \WP_Error('invalid_request', 'You do not have permission to perform this action. Required Permission: unfiltered_html & manage_options');
    }

    private static function denyUnlessCanModify()
    {
        if ($restricted = self::denyUnlessCanManage()) {
            return $restricted;
        }

        if (current_user_can('install_plugins')) {
            return false;
        }

        return new \WP_Error('invalid_request', 'You do not have permission to perform this action. Required Permission: install_plugins');
    }
}
