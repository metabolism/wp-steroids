<?php

declare(strict_types=1);

namespace WPS\Plugins;

use WPS\Support\Config;

class Redirection
{
    public function __construct()
    {
        $role = Config::get('plugins.redirection.redirection_role', false);

        if (is_string($role) && $role !== '') {
            add_filter('redirection_role', static fn (): string => $role);
        }
    }
}
