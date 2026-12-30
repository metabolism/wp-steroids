<?php

declare(strict_types=1);

namespace WPS\Sitemap;

class ProviderFilter
{
    public function __construct()
    {
        add_filter('wp_sitemaps_add_provider', static fn ($provider, $name) => $name === 'users' ? null : $provider, 10, 2);
    }
}
