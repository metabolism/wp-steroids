<?php

declare(strict_types=1);

namespace WPS\Admin;

use WPS\Support\Config;

class Users
{
    private const ALLOWED_ACTIONS = ['wps_user_reload', 'wps_user_populate'];

    public function __construct()
    {

        add_action('admin_bar_menu', [$this, 'roleToolbarButtons'], 100);
        add_action('admin_init', [$this, 'init']);
        add_action('init', [$this, 'handleActions']);

        add_filter('editable_roles', static function ($allRoles) {
            if (is_array($allRoles) && !current_user_can('administrator')) {
                unset($allRoles['administrator']);
            }

            return $allRoles;
        });
    }

    public function render_custom_user_profile_css(): void
    {
        $styles = ['.user-keyboard-shortcuts-wrap { display: none !important; }'];

        if (!Config::get('user_profile.keyboard_shortcuts', false)) {
            $styles[] = '.user-user-login-wrap .description{ display: none !important; }';
        }

        if (!Config::get('user_profile.app_passwords', false)) {
            $styles[] = '#application-passwords-section { display: none !important; }';
        }

        if (!Config::get('user_profile.admin_bar_option', false)) {
            $styles[] = '.show-admin-bar { display: none !important; }';
        }

        if (!Config::get('user_profile.comment_shortcuts', false)) {
            $styles[] = '.user-comment-shortcuts-wrap { display: none !important; }';
        }

        if (!in_array('url', $this->getConfiguredContactMethods(), true)) {
            $styles[] = '.user-url-wrap { display: none !important; }';
        }

        echo '<style>' . implode(' ', $styles) . '</style>';
    }

    public function init(): void
    {
        if (!Config::get('user_profile.color_scheme', false)) {
            remove_action('admin_color_scheme_picker', 'admin_color_scheme_picker');
        }

        if (Config::get('user_profile.syntax_highlighting', false)) {
            add_filter('user_can_richedit', '__return_true');
            add_action('admin_enqueue_scripts', static function () {
                wp_deregister_script('code-editor');
            });
        }

        add_filter('user_contactmethods', function ($methods) {
            if (!is_array($methods)) {
                return $methods;
            }

            $allowed = $this->getConfiguredContactMethods();
            foreach (array_keys($methods) as $method) {
                if (!in_array($method, $allowed, true)) {
                    unset($methods[$method]);
                }
            }

            return $methods;
        }, 99);

        add_action('admin_head-user-edit.php', [$this, 'render_custom_user_profile_css']);
        add_action('admin_head-profile.php', [$this, 'render_custom_user_profile_css']);
    }

    public function handleActions(): void
    {
        if (!is_admin() || !current_user_can('administrator')) {
            return;
        }

        $action = isset($_GET['action']) ? (string) wp_unslash($_GET['action']) : '';
        if (!in_array($action, self::ALLOWED_ACTIONS, true) || !check_admin_referer($action)) {
            return;
        }

        if ($action === 'wps_user_populate') {
            if (!function_exists('populate_roles')) {
                require_once ABSPATH . 'wp-admin/includes/schema.php';
            }
            populate_roles();
        } elseif ($action === 'wps_user_reload') {
            $this->reloadConfiguredRoles();
        }

        wp_safe_redirect(admin_url('users.php'));
        exit;
    }

    /**
     * @param mixed $toolbar
     */
    public function roleToolbarButtons($toolbar): void
    {
        global $pagenow;

        if (!is_object($toolbar) || $pagenow !== 'users.php' || !current_user_can('administrator')) {
            return;
        }

        foreach (['reload' => 'Reload user roles', 'populate' => 'Populate roles'] as $operation => $label) {
            $actionName = 'wps_user_' . $operation;
            $toolbar->add_node([
                'id' => 'wps-roles-' . $operation,
                'title' => $label,
                'href' => add_query_arg([
                    'action' => $actionName,
                    '_wpnonce' => wp_create_nonce($actionName),
                    'operation' => $operation,
                ], admin_url('users.php')),
            ]);
        }
    }

    private function reloadConfiguredRoles(): void
    {
        foreach ((array) Config::get('role', []) as $role => $args) {
            if (!is_array($args)) {
                continue;
            }

            $role = (string) $role;
            remove_role($role);

            $capabilities = is_array($args['capabilities'] ?? null) ? $args['capabilities'] : [];
            $inheritFrom = (string) ($args['inherit'] ?? '');

            if ($inheritFrom !== '') {
                $inheritedRole = get_role($inheritFrom);
                if ($inheritedRole instanceof \WP_Role) {
                    $capabilities = array_merge($inheritedRole->capabilities, $capabilities);
                }
            }

            add_role($role, (string) ($args['display_name'] ?? ucfirst($role)), $capabilities);
        }
    }

    /**
     * @return array<int, string>
     */
    private function getConfiguredContactMethods(): array
    {
        $methods = Config::get('user_profile.contact_methods', []);

        return is_array($methods) ? array_values(array_map('strval', $methods)) : [];
    }
}
