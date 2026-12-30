<?php

declare(strict_types=1);

namespace WPS\Plugins;

class Cf7Antispam
{
    public function __construct()
    {
        if (is_admin() || wp_is_json_request()) {
            return;
        }

        add_action('init', static function () {
            if (!function_exists('run_cf7a')) {
                return;
            }

            remove_action('init', 'run_cf7a', 11);
            add_action('wpcf7_enqueue_scripts', 'run_cf7a');
        }, 12);
    }
}
