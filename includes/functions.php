<?php

declare(strict_types=1);

use Dflydev\DotAccessData\Data;
use WPS\Admin\Maintenance;
use WPS\Config\Permalink\Links;
use WPS\Content\PostStates;
use WPS\Support\Config;
use WPS\Support\Stream;
use WPS\Template\Templates;
use WPS\Translation\Translator;

/**
 * @param mixed $default
 * @return mixed|Data
 */
function wps_config(?string $key = null, $default = null)
{
    if ($key === null) {
        return Config::instance();
    }

    return Config::get($key, $default);
}

if (!function_exists('wp_stream')) {
    function wp_stream(string $file): bool
    {
        return Stream::send($file);
    }
}

/**
 * @param mixed $taxonomy
 * @return string|false
 */
function get_taxonomy_archive_link($taxonomy)
{
    return Links::getTaxonomyArchiveLink($taxonomy);
}

/**
 * @param mixed $taxonomy
 * @return array<string, mixed>
 */
function get_taxonomy_templates($taxonomy): array
{
    return Templates::getTaxonomyTemplates($taxonomy);
}

/**
 * @param mixed $strict
 * @return mixed
 */
function wp_maintenance_mode($strict = false)
{
    return Maintenance::isEnabled((bool) $strict);
}

/**
 * @param mixed $state
 * @return \WP_Post|array<string, mixed>|false|null
 */
function get_page_by_state($state, string $output = OBJECT)
{
    return PostStates::getPageByState($state, $output);
}

if (!function_exists('__t')) {
    /**
     * @param mixed $key
     * @return mixed
     */
    function __t($key)
    {
        return Translator::translate($key);
    }
}
