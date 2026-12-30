<?php

declare(strict_types=1);

namespace WPS\Config\Feature;

use WPS\Support\Config;

class PostTypeSupport
{
    public function __construct()
    {
        add_action('init', [$this, 'apply']);
    }

    public function apply(): void
    {
        foreach ((array) Config::get('post_type_support', []) as $postType => $features) {

            foreach ((array) $features as $feature) {
                add_post_type_support((string) $postType, (string) $feature);
            }
        }
    }
}
