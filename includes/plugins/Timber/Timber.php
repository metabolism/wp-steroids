<?php

declare(strict_types=1);

namespace WPS\Plugins\Timber;

use Timber\Timber as BaseTimber;

class Timber
{
    public function __construct()
    {
        if (!class_exists(BaseTimber::class)) {
            return;
        }

        add_action('init', static function () {
            $postTypes = get_post_types(['public' => true]);
            unset($postTypes['attachment']);

            $customClassmap = array_fill_keys($postTypes, Post::class);

            add_filter('timber/post/classmap', static function ($classmap) use ($customClassmap): array {
                return array_merge(is_array($classmap) ? $classmap : [], $customClassmap);
            });

            add_filter('timber/menuitem/class', static fn (): string => MenuItem::class);
        });
    }
}
