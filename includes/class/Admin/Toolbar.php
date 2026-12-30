<?php

declare(strict_types=1);

namespace WPS\Admin;

class Toolbar
{
    public function __construct()
    {
        if (!is_admin()) {
            return;
        }

        add_action('init', function () {
            $this->addBuildButton();
            $this->addLinks();
        });
    }

    public function addLinks(): void
    {
        if (!$this->userCanAccessToolbar() || !defined('WP_ADMIN_LINKS') || !WP_ADMIN_LINKS) {
            return;
        }

        add_action('admin_bar_menu', static function ($wpAdminBar) {
            if (!is_object($wpAdminBar)) {
                return;
            }

            $links = explode(',', (string) WP_ADMIN_LINKS);
            $title = defined('WP_ADMIN_LINKS_TITLE')
                ? (string) WP_ADMIN_LINKS_TITLE
                : __('Quick links', 'wp-steroids');

            $wpAdminBar->add_node([
                'id' => 'quick_links',
                'title' => '<span class="ab-icon"></span>' . esc_html($title),
            ]);

            foreach ($links as $rawLink) {
                $parts = explode('|', trim($rawLink));
                $href = trim($parts[0]);
                if ($href === '') {
                    continue;
                }

                $wpAdminBar->add_node([
                    'parent' => 'quick_links',
                    'id' => md5($href),
                    'title' => esc_html(trim($parts[1] ?? $href)),
                    'href' => esc_url($href),
                    'meta' => ['target' => '_blank'],
                ]);
            }
        }, 999);
    }

    public function addBuildButton(): void
    {
        if (!$this->userCanAccessToolbar()) {
            return;
        }

        if (defined('WP_BUILD_HOOK') && WP_BUILD_HOOK) {
            add_action('admin_bar_menu', static function ($wpAdminBar) {
                if (!is_object($wpAdminBar)) {
                    return;
                }

                $buildHookUrl = (string) apply_filters('wps_build_hook_url', WP_BUILD_HOOK);
                $defaultMessage = defined('WP_BUILD_MESSAGE')
                    ? (string) WP_BUILD_MESSAGE
                    : __('Launch build ?', 'wp-steroids');
                $buildMessage = (string) apply_filters('wps_build_hook_message', $defaultMessage);

                $wpAdminBar->add_node([
                    'id' => 'build',
                    'title' => '<span class="ab-icon"></span>' . esc_html__('Build', 'wp-steroids'),
                    'href' => $buildHookUrl,
                    'meta' => ['title' => $buildMessage],
                ]);
            }, 999);
        }

        if (defined('WP_BUILD_BADGE') && WP_BUILD_BADGE) {
            add_action('rightnow_end', static function () {
                $badgeUrl = (string) apply_filters('wps_build_badge_url', WP_BUILD_BADGE);
                $versionedUrl = add_query_arg(['v' => uniqid()], $badgeUrl);

                printf(
                    '<div class="wps-build-badge"><img src="%s" data-url="%s" id="wps-build-badge" alt=""/></div>',
                    esc_url($versionedUrl),
                    esc_url($badgeUrl)
                );
            }, 999);
        }
    }

    private function userCanAccessToolbar(): bool
    {
        return current_user_can('editor') || current_user_can('administrator');
    }
}
