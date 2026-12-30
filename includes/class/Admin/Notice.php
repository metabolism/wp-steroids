<?php

declare(strict_types=1);

namespace WPS\Admin;

class Notice
{
    public function __construct()
    {
        if (!is_admin()) {
            return;
        }

        add_action('admin_notices', [$this, 'adminNotices']);

        if (WP_DEBUG) {
            add_action('init', [$this, 'debugInfo']);
        }
    }

    public function adminNotices(): void
    {
        $currentScreen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$currentScreen || $currentScreen->base !== 'dashboard' || !current_user_can('administrator')) {
            return;
        }

        global $wpdb, $table_prefix;

        if ((($_GET['fix'] ?? '') === 'database') && check_admin_referer('fix_database')) {
            $wpdb->update($table_prefix . 'options', ['option_value' => WP_SITEURL], ['option_name' => 'siteurl']);
            $wpdb->update($table_prefix . 'options', ['option_value' => WP_HOME], ['option_name' => 'home']);
        }

        $siteUrl = (string) $wpdb->get_var("SELECT option_value FROM `{$table_prefix}options` WHERE `option_name` = 'siteurl'");
        $homeUrl = (string) $wpdb->get_var("SELECT option_value FROM `{$table_prefix}options` WHERE `option_name` = 'home'");

        $errors = [];

        if (str_replace('/edition', '', $siteUrl) !== str_replace('/edition', '', $homeUrl)) {
            $errors[] = 'Site url host and Home url host are different, please check your database configuration';
        }

        if (str_contains($homeUrl, '/edition')) {
            $errors[] = 'Home url must not contain /edition, please check your database configuration';
        }

        if (!str_contains($homeUrl, (string) WP_HOME)) {
            $errors[] = 'Home url host is different from current host, please check your database configuration';
        }

        if (!str_contains($siteUrl, (string) WP_HOME)) {
            $errors[] = 'Site url host is different from current host, please check your database configuration';
        }

        if (!empty($errors)) {
            $fixUrl = esc_url(add_query_arg([
                'fix' => 'database',
                '_wpnonce' => wp_create_nonce('fix_database'),
            ]));
            $errors[] = '<a href="' . $fixUrl . '">Fix database now</a>';

            echo '<div class="error"><p>' . implode('<br/>', $errors) . '</p></div>';
        }
    }

    public function debugInfo(): void
    {
        add_action('admin_bar_menu', static function ($wpAdminBar) {
            if (!is_object($wpAdminBar)) {
                return;
            }

            $wpAdminBar->add_node([
                'id' => 'debug',
                'title' => '<span style="position: fixed; left: 0; top: 0; width: 100%; background: #df0f0f; height: 2px; z-index: 99999"></span>',
                'href' => '#',
            ]);
        }, 9999);
    }
}
