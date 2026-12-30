<?php

declare(strict_types=1);

namespace WPS\Config\Feature;

use WPS\Support\Config;

class ThemeSupport
{
    private const THUMBNAIL_ALIASES = ['post_thumbnails', 'post_thumbnail', 'thumbnail'];

    private const DISABLED_DEFAULTS = [
        'disable-custom-colors',
        'disable-custom-font-sizes',
        'disable-custom-gradients',
        'disable-layout-styles'
    ];

    public function __construct()
    {
        add_action('init', [$this, 'apply']);
    }

    public function apply(): void
    {
        $support = (array) Config::get('theme_support', []);

        foreach ($support as $feature) {

            if (is_string($feature) && in_array($feature, self::THUMBNAIL_ALIASES, true)) {
                $feature = 'post-thumbnails';
            }

            if (is_array($feature) && !empty($feature)) {

                $key = (string) array_key_first($feature);
                add_theme_support($key, $feature[$key]);
                continue;
            }

            if (is_string($feature) && $feature !== '') {
                add_theme_support($feature);
            }
        }

        foreach (self::DISABLED_DEFAULTS as $feature) {

            if (!in_array($feature, $support, true)) {
                add_theme_support($feature);
            }
        }

        if (!in_array('core-block-patterns', $support, true)) {
            remove_theme_support('core-block-patterns');
        }
    }
}
