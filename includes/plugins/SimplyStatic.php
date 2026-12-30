<?php

declare(strict_types=1);

namespace WPS\Plugins;

class SimplyStatic
{
    public function __construct()
    {
        if (!defined('SIMPLY_STATIC_VERSION')) {
            return;
        }

        add_filter('clean_url', static function ($url) {
            if (is_string($url) && str_contains($url, '/simply-static-') && defined('CONTENT_DIR')) {
                $baseUrl = is_multisite() ? network_home_url() : get_home_url();
                $rootPath = str_replace((string) CONTENT_DIR, '', (string) WP_CONTENT_DIR);

                return str_replace($rootPath, $baseUrl, $url);
            }

            return $url;
        }, 10);
    }
}
