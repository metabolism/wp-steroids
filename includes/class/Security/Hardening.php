<?php

declare(strict_types=1);

namespace WPS\Security;

use WPS\Support\Config;

class Hardening
{
    public function __construct()
    {
        $updatesDisabler = new UpdatesDisabler();

        add_filter('body_class', [$this, 'filterClass'], 10, 2);
        add_filter('sanitize_title', [$this, 'sanitizeTitle'], 20);
        add_filter('flush_rewrite_rules_hard', '__return_false');
        remove_action('template_redirect', 'wp_redirect_admin_locations', 1000);

        if (!WP_DEBUG) {
            add_filter('login_errors', static fn (): string => __('Something is wrong!', 'wp-steroids'));
        }

        $disableUpdates = (bool) Config::get('security.disable_update', false);

        if ($disableUpdates) {
            $updatesDisabler->disableAutomaticChecks();
        }

        add_filter('map_meta_cap', [$this, 'mapMetaCap'], 1, 3);
        add_filter('x_redirect_by', '__return_false');
        add_filter('http_origin', [$this, 'forceHttpsOrigin']);

        if (is_admin()) {

            add_filter('admin_footer_text', [$this, 'adminFooterText']);
            $uploadPermissions = new UploadPermissions();
            $uploadPermissions->registerAdminHooks();

            if ($disableUpdates) {
                $updatesDisabler->registerAdminHooks();
            }

        } else {

            $restApiPolicy = new RestApiPolicy();
            $restApiPolicy->apply();
            $frontendCleanup = new FrontendCleanup();
            $frontendCleanup->registerHooks();
        }
    }

    /**
     * @param mixed $title
     */
    public function sanitizeTitle($title): string
    {
        if (!is_string($title)) {
            return '';
        }

        $cleaned = (string) preg_replace('/%[a-fA-F0-9]{2}/', '-', $title);
        $cleaned = (string) preg_replace('/-{2,}/', '-', $cleaned);

        return trim($cleaned, '-');
    }

    /**
     * @param mixed $classes
     * @return array<int, string>
     */
    public function filterClass($classes): array
    {
        if (!is_array($classes)) {
            return [];
        }

        $toRemove = [
            'wp-singular',
            'wp-theme-' . sanitize_html_class(get_template())
        ];

        if (is_child_theme()) {
            $toRemove[] = 'wp-child-theme-' . sanitize_html_class(get_stylesheet());
        }

        return array_diff($classes, $toRemove);
    }

    /**
     * @param mixed $caps
     * @param mixed $cap
     * @param mixed $userId
     * @return mixed
     */
    public function mapMetaCap($caps, $cap, $userId)
    {
        if (!is_array($caps) || !is_user_logged_in()) {
            return $caps;
        }

        if ($cap === 'unfiltered_html' && Config::get('security.unfiltered_html', false)) {
            $caps = ['unfiltered_html'];
        }

        if ($cap === 'manage_privacy_options' && current_user_can('edit_others_pages')) {

            $manageCap = is_multisite() ? 'manage_network' : 'manage_options';
            $caps = array_diff($caps, [$manageCap]);
        }

        return $caps;
    }

    /**
     * @param mixed $text
     */
    public function adminFooterText($text): string
    {
        $text = is_string($text) ? $text : '';

        if (defined('WP_PROXY_HOST') && WP_PROXY_HOST) {

            $proxy = (string) WP_PROXY_HOST;

            if (defined('WP_PROXY_PORT') && WP_PROXY_PORT) {
                $proxy .= ':' . WP_PROXY_PORT;
            }

            $text .= '<span id="footer-proxy">Using proxy ' . esc_html($proxy) . '</span>';
        }

        return $text;
    }

    /**
     * @param mixed $origin
     * @return mixed
     */
    public function forceHttpsOrigin($origin)
    {
        if (!is_string($origin) || $origin === '') {
            return $origin;
        }

        if (str_contains($origin, '.local') || str_contains($origin, 'localhost')) {
            return $origin;
        }

        return str_replace('http://', 'https://', $origin);
    }
}
