<?php

declare(strict_types=1);

namespace WPS\Plugins\MultisiteLanguageSwitcher;

use WPS\Support\Config;

class MultisiteLanguageSwitcher
{
    public function __construct()
    {
        if (!is_multisite() || !defined('MSLS_PLUGIN_VERSION')) {
            return;
        }
        $resolver = new ReferenceResolver();
        $cloner = new ContentCloner($resolver);
        $synchronizer = new BlogSynchronizer();
        $adminBarSwitcher = new AdminBarSwitcher();

        if (is_admin()) {
            add_action('init', static function () {
                add_filter('msls_metabox_post_select_title', static fn (): string => __('Language Switcher', 'wp-steroids'));
            });

            add_filter('msls_meta_box_render_select_hierarchical', static function ($args) {
                if (is_array($args)) {
                    $args['post_status'] = ['publish', 'pending', 'draft', 'future', 'private'];
                }

                return $args;
            });

            if (Config::get('multisite.clone_post', false)) {
                $cloner->registerHooks();
            }

            add_filter('admin_body_class', static fn ($classes): string => (is_string($classes) ? $classes : '') . ' multisite-language-switcher');

            $synchronizer->registerAdminHooks();
        } else {
            $adminBarSwitcher->registerFrontendHooks();
        }

        $adminBarSwitcher->registerGlobalHooks();
    }

    public static function getLocale(int $blogId = 0): string
    {
        return ReferenceResolver::getLocale($blogId);
    }
}
