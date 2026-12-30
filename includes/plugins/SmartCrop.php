<?php

declare(strict_types=1);

namespace WPS\Plugins;

class SmartCrop
{
    public function __construct()
    {
        if (is_admin()) {
            return;
        }

        add_action('init', static function () {
            if (class_exists('WP_Smart_Crop')) {
                $instance = \WP_Smart_Crop::Instance();
                remove_action('wp_enqueue_scripts', [$instance, 'wp_enqueue_scripts']);
            }
        });
    }
}
