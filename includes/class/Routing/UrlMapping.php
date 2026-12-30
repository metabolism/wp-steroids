<?php

declare(strict_types=1);

namespace WPS\Routing;

use WPS\Support\Config;

class UrlMapping
{

    public function __construct()
    {

        if (WP_HEADLESS) {
            add_action('wp_before_admin_bar_render', [$this, 'removeAdminBarLinks']);

            if (WP_URL_MAPPING) {
                add_filter('get_sample_permalink_html', [$this, 'applyUrlMapping']);
            }
        } else {
            add_filter('term_link', [$this, 'filterTermLink'], 10, 3);
        }

        $this->redirectAdmin();
    }

    public function removeAdminBarLinks(): void
    {
        global $wp_admin_bar;

        if (is_object($wp_admin_bar) && method_exists($wp_admin_bar, 'remove_menu')) {
            $wp_admin_bar->remove_menu('view-site');
            $wp_admin_bar->remove_menu('site-name');
        }
    }

    /**
     * @param mixed $html
     * @return mixed
     */
    public function applyUrlMapping($html)
    {
        if (!is_string($html)) {
            return $html;
        }

        $mappingPrefix = (string) WP_URL_MAPPING;
        $html = (string) preg_replace(
            '/<span id="sample-permalink"><a href="(.*)">(.*)<span/',
            '<span id="sample-permalink"><a href="' . $mappingPrefix . '$1">' . $mappingPrefix . '$2<span',
            $html
        );

        return (string) preg_replace(
            '/<a id="sample-permalink" href="(.*)">(.*)<\/a>/',
            '<a id="sample-permalink" href="' . $mappingPrefix . '$1">' . $mappingPrefix . '$2</a>',
            $html
        );
    }

    public function redirectAdmin(): void
    {
        foreach ((array) Config::get('role', []) as $role => $args) {
            if (!is_array($args) || empty($args['redirect_to'])) {
                continue;
            }

            $roleName = (string) $role;
            $targetPath = (string) $args['redirect_to'];

            add_filter('login_redirect', static function ($redirectTo, $requestedRedirectTo, $user) use ($roleName, $targetPath) {

                if ($user instanceof \WP_User && in_array($roleName, $user->roles, true)) {
                    return get_admin_url(null, $targetPath);
                }

                return $redirectTo;

            }, 10, 3);
        }
    }

    /**
     * @param mixed $url
     * @param mixed $term
     * @param mixed $taxonomy
     * @return mixed
     */
    public function filterTermLink($url, $term, $taxonomy)
    {
        if (!is_string($url) || !($term instanceof \WP_Term) || !is_string($taxonomy)) {
            return $url;
        }

        $taxonomyObject = get_taxonomy($taxonomy);
        if (!$taxonomyObject || count((array) $taxonomyObject->object_type) <= 1) {
            return $url;
        }

        global $wp_query;
        $postType = is_admin()
            ? (isset($_GET['post_type']) ? sanitize_key((string) wp_unslash($_GET['post_type'])) : null)
            : ($wp_query->query['post_type'] ?? null);

        if (!is_string($postType) || $postType === '' || !post_type_exists($postType)) {
            return $url;
        }

        $archiveLink = get_post_type_archive_link($postType);
        if (!is_string($archiveLink) || $archiveLink === '') {
            return $url;
        }

        if (!$taxonomyObject->rewrite) {
            return add_query_arg($taxonomy, $term->slug, $archiveLink);
        }

        $rewriteSlug = (string) ($taxonomyObject->rewrite['slug'] ?? $taxonomy);

        return rtrim($archiveLink, '/') . '/' . $rewriteSlug . '/' . $term->slug;
    }
}
