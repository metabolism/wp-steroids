<?php

declare(strict_types=1);

namespace WPS\Admin;

use WPS\Support\Config;

class ClassicEditor
{
    private const DEFAULT_BUTTONS = [
        'formatselect', 'bold', 'italic', 'underline', 'sup', 'strikethrough',
        'bullist', 'numlist', 'blockquote', 'hr', 'alignleft', 'aligncenter',
        'alignright', 'alignjustify', 'link', 'unlink', 'wp_more', 'spellchecker',
        'wp_adv', 'dfw'
    ];

    public function __construct()
    {
        if (!is_admin()) {
            return;
        }

        add_filter('mce_buttons', [$this, 'filterButtons']);
        add_filter('tiny_mce_before_init', [$this, 'filterBeforeInit']);
        add_filter('mce_css', [$this, 'filterCss']);
        add_filter('mce_external_plugins', [$this, 'registerExternalPlugins']);
    }

    /**
     * @param mixed $mceCss
     */
    public function filterCss($mceCss): string
    {
        $mceCss = is_string($mceCss) ? $mceCss : '';
        $customCss = Config::get('mce.css', false) ?: Config::get('mce_css', false);

        if (is_string($customCss) && $customCss !== '') {

            if ($mceCss !== '') {
                $mceCss .= ',';
            }

            $mceCss .= $customCss;
        }

        return $mceCss;
    }

    /**
     * @param mixed $init
     * @return array<string, mixed>
     */
    public function filterBeforeInit($init): array
    {
        $init = is_array($init) ? $init : [];
        $init['entities'] = '160,nbsp,38,amp,60,lt,62,gt';
        $init['entity_encoding'] = 'named';

        return $init;
    }

    /**
     * @param mixed $buttons
     * @return array<int, string>
     */
    public function filterButtons($buttons): array
    {
        $customButtons = Config::get('mce.buttons', false) ?: Config::get('mce_buttons', false);

        return (is_array($customButtons) && !empty($customButtons))
            ? array_values(array_map('strval', $customButtons))
            : self::DEFAULT_BUTTONS;
    }

    /**
     * @param mixed $plugins
     * @return array<string, string>
     */
    public function registerExternalPlugins($plugins): array
    {
        $plugins = is_array($plugins) ? $plugins : [];
        $plugins['table'] = WPS_PLUGIN_URL . 'public/js/tinymce/table.plugin.min.js';
        $plugins['small'] = WPS_PLUGIN_URL . 'public/js/tinymce/small.plugin.min.js';

        return $plugins;
    }
}
