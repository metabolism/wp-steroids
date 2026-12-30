<?php

declare(strict_types=1);

namespace WPS\Editor;

use WPS\Support\Config;

class Blocks
{
    private const BLOCK_LIBRARY_STYLES = [
        'core-block-supports',
        'wp-block-library',
        'wp-block-library-theme',
        'classic-theme-styles',
        'wc-block-style',
        'global-styles',
    ];

    public function __construct()
    {

        add_filter('run_wptexturize', '__return_false');

        if (Config::get('gutenberg.disable_classic_theme_styles', true)) {
            remove_action('wp_enqueue_scripts', 'wp_enqueue_classic_theme_styles');
        }

        if (!Config::get('gutenberg.load_remote_block_patterns', false)) {
            add_filter('should_load_remote_block_patterns', '__return_false');
        }

        if (Config::get('gutenberg.remove_core_block', false)) {
            add_filter('allowed_block_types_all', [$this, 'removeCoreBlocks'], 25, 2);
        }

        if (Config::get('gutenberg.remove_plugin_block', false)) {
            add_filter('allowed_block_types_all', [$this, 'removePluginBlocks'], 25, 2);
        }

        if (is_admin()) {
            $previewWidth = (int) Config::get('gutenberg.preview_width', 0);
            if ($previewWidth > 0) {
                add_action('admin_head', static function () use ($previewWidth) {
                    printf('<style>.block-editor-inserter__preview-container{ width: %dpx }</style>', $previewWidth);
                });
            }

            add_action('enqueue_block_editor_assets', [$this, 'enqueueBlockEditorAssets']);
            add_action('enqueue_block_assets', [$this, 'addBlockAssets']);
            add_action('init', [$this, 'registerTemplate']);
        } elseif (Config::get('gutenberg.remove_block_library', true)) {
            add_action('wp_enqueue_scripts', [$this, 'removeBlockLibrary'], 100);
            add_action('wp_footer', [$this, 'removeBlockLibrary']);
        }
    }

    public function removeBlockLibrary(): void
    {
        foreach (self::BLOCK_LIBRARY_STYLES as $handle) {
            wp_dequeue_style($handle);
        }
    }

    public function enqueueBlockEditorAssets(): void
    {
        wp_enqueue_script(
            'custom-editor',
            WPS_PLUGIN_URL . 'public/js/editor.js',
            ['wp-blocks', 'wp-dom', 'wp-edit-post'],
            WPS_VERSION,
            true
        );

        wp_localize_script('custom-editor', 'wpsEditor', [
            'class' => [],
            'config' => Config::get('gutenberg', []),
        ]);
    }

    /**
     * @param mixed $allowedBlockTypes
     * @param mixed $editorContext
     * @return array<int, string>
     */
    public function removeCoreBlocks($allowedBlockTypes, $editorContext = null): array
    {
        $blockNames = $this->resolveBlockTypeList($allowedBlockTypes);

        return array_values(
            array_filter(
                $blockNames,
                static fn (string $block): bool => !str_starts_with($block, 'core/')
            )
        );
    }

    /**
     * @param mixed $allowedBlockTypes
     * @param mixed $editorContext
     * @return array<int, string>
     */
    public function removePluginBlocks($allowedBlockTypes, $editorContext = null): array
    {
        $toRemove = array_map('strval', (array) Config::get('gutenberg.remove_plugin_block', []));
        $blockNames = $this->resolveBlockTypeList($allowedBlockTypes);

        return array_values(array_diff($blockNames, $toRemove));
    }

    public function addBlockAssets(): void
    {
        $baseUrl = is_multisite() ? network_home_url() : get_home_url();

        $editorScript = Config::get('gutenberg.block_editor_script', false);
        if (is_string($editorScript) && $editorScript !== '') {
            $jsUrl = (string) apply_filters('block_editor_settings_theme_script', $baseUrl . $editorScript);
            wp_enqueue_script('block_editor_script', $jsUrl, [], null);
        }

        $editorStyle = Config::get('gutenberg.block_editor_style', false);
        if (is_string($editorStyle) && $editorStyle !== '') {
            $cssUrl = (string) apply_filters('block_editor_settings_theme_css', $baseUrl . $editorStyle);
            wp_enqueue_style('block_editor_style', $cssUrl, [], null);
        }

        wp_enqueue_script('block_editor_iframe', WPS_PLUGIN_URL . 'public/js/iframe.js', [], WPS_VERSION);
        wp_enqueue_style('block_editor_reset', WPS_PLUGIN_URL . 'public/css/reset-editor-styles.css', [], WPS_VERSION);
    }

    public function registerTemplate(): void
    {
        foreach (['page', 'post'] as $builtinType) {
            $template = Config::get("post_type.{$builtinType}.template", false);
            if (is_array($template)) {
                $postTypeObject = get_post_type_object($builtinType);
                if ($postTypeObject instanceof \WP_Post_Type) {
                    $postTypeObject->template = $template;
                }
            }
        }
    }

    /**
     * @param mixed $allowedBlockTypes
     * @return array<int, string>
     */
    private function resolveBlockTypeList($allowedBlockTypes): array
    {
        if (!is_array($allowedBlockTypes)) {
            $registered = \WP_Block_Type_Registry::get_instance()->get_all_registered();

            return array_map('strval', array_keys($registered));
        }

        $isAssoc = array_keys($allowedBlockTypes) !== range(0, count($allowedBlockTypes) - 1);

        return array_map('strval', $isAssoc ? array_keys($allowedBlockTypes) : $allowedBlockTypes);
    }
}
