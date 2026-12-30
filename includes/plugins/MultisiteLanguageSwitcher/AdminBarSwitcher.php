<?php

declare(strict_types=1);

namespace WPS\Plugins\MultisiteLanguageSwitcher;

use lloc\Msls\MslsBlogCollection;
use lloc\Msls\MslsPlugin;

class AdminBarSwitcher
{
    public function registerGlobalHooks(): void
    {
        add_action('init', static function () {
            remove_action('admin_bar_menu', [MslsPlugin::class, 'update_adminbar'], 999);
        });

        add_action('admin_bar_menu', [$this, 'renderLanguageMenu'], 10);
        add_filter('msls_output_get_alternate_links', [$this, 'filterAlternateLink'], 10, 2);
        add_filter('msls_output_get_alternate_links_default', '__return_empty_string');
        add_filter('msls_output_get_alternate_links_arr', [$this, 'appendDefaultHreflang'], 10, 1);
    }

    public function registerFrontendHooks(): void
    {
        add_action('init', static function () {
            if (is_admin_bar_showing() && class_exists(MslsPlugin::class)) {
                $version = defined('MSLS_PLUGIN_VERSION') ? (string) constant('MSLS_PLUGIN_VERSION') : false;
                wp_enqueue_style(
                    'msls-flags',
                    MslsPlugin::plugins_url('assets/css-flags/css/flag-icon.min.css'),
                    [],
                    $version
                );
            }
        });

        add_filter('body_class', static function ($classes) {
            if (is_array($classes)) {
                $classes[] = 'multisite-language-switcher';
            }

            return $classes;
        });
    }

    /**
     * @param mixed $wpAdminBar
     */
    public function renderLanguageMenu($wpAdminBar): void
    {
        if (!is_object($wpAdminBar) || !is_user_logged_in() || !is_multisite()) {
            return;
        }

        $userBlogs = (array) ($wpAdminBar->user->blogs ?? []);
        if (count($userBlogs) < 1 && !current_user_can('manage_network')) {
            return;
        }

        $mySitesUrl = !empty($wpAdminBar->user->active_blog)
            ? get_admin_url((int) $wpAdminBar->user->active_blog->blog_id, 'my-sites.php')
            : admin_url('my-sites.php');

        $currentLang = $this->extractLanguageCode(ReferenceResolver::getLocale());

        $wpAdminBar->add_node([
            'id' => 'languages',
            'parent' => 'top-secondary',
            'title' => $this->formatFlagLabel($currentLang),
            'href' => $mySitesUrl,
        ]);

        if (current_user_can('manage_network')) {
            $wpAdminBar->add_group([
                'parent' => 'languages',
                'id' => 'languages-super-admin',
            ]);

            $wpAdminBar->add_node([
                'parent' => 'languages-super-admin',
                'id' => 'languages-admin',
                'title' => __('Network Admin'),
                'href' => network_admin_url(),
            ]);
        }

        $wpAdminBar->add_group([
            'parent' => 'languages',
            'id' => 'languages-list',
            'meta' => [
                'class' => current_user_can('manage_network') ? 'ab-sub-secondary' : '',
            ],
        ]);

        $currentBlogId = get_current_blog_id();

        foreach ($userBlogs as $blog) {
            $blogId = (int) ($blog->userblog_id ?? 0);
            if ($blogId <= 0 || $blogId === $currentBlogId) {
                continue;
            }

            switch_to_blog($blogId);
            try {
                $langCode = $this->extractLanguageCode(ReferenceResolver::getLocale());
                $wpAdminBar->add_node([
                    'parent' => 'languages-list',
                    'id' => 'language-' . $blogId,
                    'title' => $this->formatFlagLabel($langCode),
                    'href' => is_admin() ? admin_url() : home_url(),
                ]);
            } finally {
                restore_current_blog();
            }
        }
    }

    /**
     * @param mixed $url
     * @param mixed $blog
     * @return mixed
     */
    public function filterAlternateLink($url, $blog)
    {
        if (!is_string($url) || $url === '') {
            return $url;
        }

        if (!str_contains($url, 'http')) {
            return null;
        }

        if (!is_front_page() && is_object($blog) && isset($blog->domain, $blog->path)) {
            if (str_ends_with($url, $blog->domain . $blog->path)) {
                return null;
            }
        }

        return $url;
    }

    /**
     * @param mixed $links
     * @return mixed
     */
    public function appendDefaultHreflang($links)
    {
        if (!is_array($links) || !class_exists(MslsBlogCollection::class)) {
            return $links;
        }

        $mainId = get_main_site_id();
        $blogDetails = get_blog_details($mainId);
        if (!$blogDetails || $blogDetails->path === '/') {
            return $links;
        }

        $languageCode = $this->extractLanguageCode((string) MslsBlogCollection::get_blog_language($mainId));

        foreach ($links as $linkHtml) {
            if (is_string($linkHtml) && str_contains($linkHtml, (string) $blogDetails->home)) {
                $links[] = str_replace('hreflang="' . $languageCode . '"', 'hreflang="x-default"', $linkHtml);
                break;
            }
        }

        return $links;
    }

    private function extractLanguageCode(string $locale): string
    {
        $parts = explode('_', $locale);

        return strtolower($parts[0] !== '' ? $parts[0] : 'en');
    }

    private function formatFlagLabel(string $langCode): string
    {
        return sprintf(
            '<span class="flag-icon flag-icon-%s"></span>%s',
            esc_attr($langCode),
            esc_html((string) __(strtoupper($langCode)))
        );
    }
}
