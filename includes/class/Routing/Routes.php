<?php

declare(strict_types=1);

namespace WPS\Routing;

use WPS\Support\Config;

class Routes
{
    public function __construct()
    {
        $routes = Config::get('custom_routes', []);

        if (is_array($routes) && !empty($routes)) {
            $this->initRouting($routes);
        }
    }

    /**
     * @param array<string, string> $routes
     */
    public function initRouting(array $routes): void
    {
        add_action('init', static function () use ($routes) {
            foreach ($routes as $name => $url) {
                $regex = str_replace('.', '\.', (string) $url);
                add_rewrite_rule('^' . $regex . '$', 'index.php?wps_custom_route=' . $name, 'top');
            }
        });

        add_filter('query_vars', static function ($vars): array {
            $vars = is_array($vars) ? $vars : [];
            $vars[] = 'wps_custom_route';

            return $vars;
        });

        add_action('template_redirect', static function () use ($routes) {
            $requestedRoute = (string) get_query_var('wps_custom_route');
            if ($requestedRoute === '' || !array_key_exists($requestedRoute, $routes)) {
                return;
            }

            do_action('custom_route_' . $requestedRoute);
            exit;
        });
    }
}
