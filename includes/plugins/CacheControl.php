<?php

declare(strict_types=1);

namespace WPS\Plugins;

class CacheControl
{
    private const DEFAULT_CACHE_DIRECTIVE = [
        'max_age' => 600,
        's_maxage' => 0,
        'staleerror' => 0,
        'stalereval' => 0,
    ];

    public function __construct()
    {
        if (!function_exists('cache_control_send_http_header')) {
            return;
        }

        add_action('init', [$this, 'registerContentTypeOptions']);
        remove_action('template_redirect', 'cache_control_send_headers');
        add_action('template_redirect', [$this, 'sendHeaders']);
    }

    public function sendHeaders(): void
    {
        global $cache_control_options;

        if (empty($cache_control_options) || !function_exists('cache_control_send_http_header')) {
            return;
        }

        $postTypes = get_post_types(['publicly_queryable' => true, '_builtin' => false]);
        $taxonomies = get_taxonomies(['publicly_queryable' => true, '_builtin' => false]);
        $queriedObject = get_queried_object();

        if (cache_control_nocacheables()) {
            $directive = cache_control_build_directive_header(false, false, false, false);
        } elseif (!empty($postTypes) && is_post_type_archive($postTypes) && is_object($queriedObject)) {
            $directive = cache_control_build_directive_from_option($queriedObject->name . '_archive');
        } elseif (!empty($postTypes) && is_singular($postTypes) && is_object($queriedObject)) {
            $directive = cache_control_build_directive_from_option($queriedObject->post_type);
        } elseif (!empty($taxonomies) && is_tax($taxonomies) && is_object($queriedObject)) {
            $directive = cache_control_build_directive_from_option($queriedObject->taxonomy);
        } else {
            $directive = cache_control_select_directive();
        }

        cache_control_send_http_header($directive);
    }

    public function registerContentTypeOptions(): void
    {
        global $cache_control_options;

        if (empty($cache_control_options) || !is_array($cache_control_options)) {
            return;
        }

        foreach (get_post_types(['publicly_queryable' => true, '_builtin' => false], 'objects') as $postType) {
            if (!isset($cache_control_options[$postType->name])) {
                $cache_control_options[$postType->name] = array_merge([
                    'id' => $postType->name,
                    'name' => $postType->label,
                ], self::DEFAULT_CACHE_DIRECTIVE);
            }

            $archiveKey = $postType->name . '_archive';
            if ($postType->has_archive && !isset($cache_control_options[$archiveKey])) {
                $cache_control_options[$archiveKey] = array_merge([
                    'id' => $archiveKey,
                    'name' => $postType->labels->all_items,
                ], self::DEFAULT_CACHE_DIRECTIVE);
            }
        }

        foreach (get_taxonomies(['publicly_queryable' => true, '_builtin' => false], 'objects') as $taxonomy) {
            if (!isset($cache_control_options[$taxonomy->name])) {
                $cache_control_options[$taxonomy->name] = array_merge([
                    'id' => $taxonomy->name,
                    'name' => $taxonomy->label,
                ], self::DEFAULT_CACHE_DIRECTIVE);
            }
        }
    }
}
