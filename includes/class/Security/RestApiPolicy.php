<?php

declare(strict_types=1);

namespace WPS\Security;

use WPS\Support\Config;

class RestApiPolicy
{
    private const DEFAULT_REMOVED_CORE_ENDPOINTS = [
        'menu-items', 'blocks', 'templates', 'global-styles', 'navigation', 'font-families',
        'statuses', 'taxonomies', 'menus', 'wp_pattern_category', 'users', 'comments', 'search',
        'block-renderer', 'block-types', 'settings', 'themes', 'plugins', 'sidebars',
        'widget-types', 'widgets', 'block-directory', 'pattern-directory', 'block-patterns',
        'menu-locations', 'font-collections', 'template-parts',
    ];

    private const BLOCKED_SUBROUTE_PATTERNS = [
        '/autosaves',
        '/revisions',
        '/post-process',
        '/edit',
    ];

    public function apply(): void
    {
        if (!Config::get('security.rest_api', false)) {
            $this->disableRest();
            return;
        }

        $this->configureRest();
    }

    public function disableRest(): void
    {
        add_filter('rest_jsonp_enabled', '__return_false');

        add_filter('rest_authentication_errors', static function ($result) {
            if ($result === true || is_wp_error($result)) {
                return $result;
            }

            if (!is_user_logged_in()) {
                return new \WP_Error(
                    'restricted_rest_api_access',
                    'REST API access has been restricted for security reasons.'
                );
            }

            return $result;
        });
    }

    public function configureRest(): void
    {
        $removeCore = Config::get('security.rest_api.remove_core', false);

        if ($removeCore) {
            $endpoints = is_array($removeCore)
                ? array_values(array_map('strval', $removeCore))
                : self::DEFAULT_REMOVED_CORE_ENDPOINTS;

            $prefixes = array_map(
                static fn (string $endpoint): string => '/wp/v2/' . ltrim($endpoint, '/'),
                $endpoints
            );

            add_filter('rest_endpoints', function ($routes) use ($prefixes) {
                if (!is_array($routes)) {
                    return $routes;
                }

                foreach (array_keys($routes) as $endpoint) {
                    if ($this->shouldRemoveEndpoint((string) $endpoint, $prefixes)) {
                        unset($routes[$endpoint]);
                    }
                }

                return $routes;
            });
        }

        if (Config::get('security.rest_api.ip_whitelist', false)) {
            add_action('rest_api_init', [$this, 'enforceIpWhitelist']);
        }
    }

    public function enforceIpWhitelist(): void
    {
        if (is_admin()) {
            return;
        }

        $envWhitelist = (string) ($_ENV['REST_API_IP_WHITELIST'] ?? getenv('REST_API_IP_WHITELIST') ?: '');
        $configuredIps = array_filter(array_map('trim', explode(',', $envWhitelist)));
        $whitelist = array_merge($configuredIps, ['127.0.0.1', '::1']);
        $remoteAddr = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

        if (!in_array($remoteAddr, $whitelist, true)) {
            wp_send_json_error(
                'REST API access has been restricted for security reasons. Ensure that your IP is whitelisted (' . esc_html($remoteAddr) . ')',
                403
            );
        }
    }

    /**
     * @param array<int, string> $blockedPrefixes
     */
    private function shouldRemoveEndpoint(string $endpoint, array $blockedPrefixes): bool
    {
        if ($endpoint === '/') {
            return false;
        }

        if (!str_starts_with($endpoint, '/wp/v2')) {
            return true;
        }

        foreach ($blockedPrefixes as $prefix) {
            if (str_starts_with($endpoint, $prefix)) {
                return true;
            }
        }

        foreach (self::BLOCKED_SUBROUTE_PATTERNS as $pattern) {
            if (str_contains($endpoint, $pattern)) {
                return true;
            }
        }

        return false;
    }
}
