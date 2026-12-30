<?php

declare(strict_types=1);

namespace WPS\Performance;

class QueryDebug
{
    public function __construct()
    {
        if (is_admin()) {
            return;
        }

        remove_action('init', 'check_theme_switched', 99);

        add_action('wp_footer', static function () {
            if (WP_DEBUG) {
                echo '<!-- ' . get_num_queries() . ' queries in ' . timer_stop() . ' seconds. -->' . PHP_EOL;
            }
        });
    }
}
