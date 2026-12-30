<?php

declare(strict_types=1);

namespace WPS\Config\Feature;

use WPS\Support\Config;

class CoreFeatures
{
    public function __construct()
    {
        add_action('init', [$this, 'disableUnsupported']);
    }

    public function disableUnsupported(): void
    {
        $support = (array) Config::get('support', []);

        if (!in_array('post', $support, true)) {

            register_post_type('post', ['public' => false]);
            remove_permastruct('post');
        }

        if (!in_array('page', $support, true)) {

            register_post_type('page', ['public' => false]);
            remove_permastruct('page');
        }

        if (!in_array('category', $support, true)) {

            register_taxonomy('category', 'post', ['public' => false]);
            remove_permastruct('category');
        }

        if (!in_array('tag', $support, true)) {

            register_taxonomy('post_tag', 'post', ['public' => false]);
            remove_permastruct('post_tag');
        }

        if (in_array('edit-comments.php', (array) Config::get('remove_menu_page', []), true)) {

            remove_post_type_support('post', 'comments');
            remove_post_type_support('page', 'comments');
        }
    }
}
