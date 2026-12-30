<?php

declare(strict_types=1);

namespace WPS\Plugins;

use WPS\Support\Config;

class Relevanssi
{
    public function __construct()
    {
        $capability = Config::get('plugins.relevanssi.options_capability', false);

        if (is_string($capability) && $capability !== '') {
            add_filter('relevanssi_options_capability', static fn (): string => $capability);
        }

        add_action('init', [$this, 'registerFoundPostsPreserveHooks']);
    }

    public function registerFoundPostsPreserveHooks(): void
    {
        if (!function_exists('relevanssi_do_query')) {
            return;
        }

        add_filter('posts_pre_query', static function ($posts, $query) {
            if ($query instanceof \WP_Query && !empty($query->query_vars['relevanssi'])) {
                $posts = relevanssi_do_query($query);
                $query->relevanssi_found_posts = $query->found_posts;
            }

            return $posts;
        }, 10, 2);

        add_filter('found_posts', static function ($foundPosts, $query) {
            if ($query instanceof \WP_Query) {
                return $query->relevanssi_found_posts ?? $query->found_posts;
            }

            return $foundPosts;
        }, 20, 2);
    }
}
