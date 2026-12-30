<?php

declare(strict_types=1);

namespace WPS\Config\Feature;

use WPS\Support\Config;

class Sidebars
{
    public function __construct()
    {
        add_action('init', [$this, 'register']);
    }

    public function register(): void
    {
        foreach ((array) Config::get('sidebar', []) as $id => $params) {

            if (!is_array($params)) {
                continue;
            }

            $params['id'] = (string) $id;
            register_sidebar($params);
        }
    }
}
