<?php

declare(strict_types=1);

namespace WPS\Plugins\AdvancedCustomFields;

use WPS\Support\Config;

class BlockRegistrar
{
    private FieldFactory $fieldFactory;
    /** @var array<string, mixed> */
    private array $registeredBlocks;

    /**
     * @param array<string, mixed> $registeredBlocks
     */
    public function __construct(FieldFactory $fieldFactory, array $registeredBlocks)
    {
        $this->fieldFactory = $fieldFactory;
        $this->registeredBlocks = $registeredBlocks;
    }

    public function registerGlobalHooks(): void
    {
        add_filter('render_block_data', [$this, 'ensureBlockDataArray']);
        add_filter('block_categories_all', [$this, 'addBlockCategories'], 10, 2);
        add_action('init', [$this, 'registerBlocks']);
    }

    public function registerAdminHooks(): void
    {
        add_action('acf/input/admin_footer', [$this, 'renderNodeAttributeParserScript']);
        add_filter('acf/location/match_rule', [$this, 'matchLocationRules'], 10, 4);
        add_filter('acf/location/screen', [$this, 'injectPostIdIntoBlockScreen']);
        add_filter('allowed_block_types_all', [$this, 'filterAllowedBlockTypes'], 99, 2);
    }

    /**
     * @param mixed $parsedBlock
     * @return mixed
     */
    public function ensureBlockDataArray($parsedBlock)
    {
        if (is_array($parsedBlock) && !is_array($parsedBlock['attrs']['data'] ?? null)) {
            $parsedBlock['attrs']['data'] = [];
        }

        return $parsedBlock;
    }

    /**
     * @param mixed $blockCategories
     * @param mixed $editorContext
     * @return mixed
     */
    public function addBlockCategories($blockCategories, $editorContext)
    {
        if (!is_array($blockCategories) || !is_object($editorContext) || empty($editorContext->post)) {
            return $blockCategories;
        }

        foreach ((array) Config::get('block_categories', []) as $slug => $args) {
            $category = ['slug' => (string) $slug];

            if (is_string($args)) {
                $category['title'] = $args;
            } elseif (is_array($args)) {
                $category = array_merge($category, $args);
            }

            $category['title'] = __t((string) ($category['title'] ?? ''));
            $blockCategories[] = $category;
        }

        return $blockCategories;
    }

    public function registerBlocks(): void
    {
        if (!function_exists('acf_register_block_type')) {
            return;
        }

        $renderTemplate = (string) Config::get('gutenberg.render_template', '');
        $defaultPreview = Config::get('gutenberg.preview_image', false);
        $apiVersion = (int) Config::get('acf.block.api_version', 3);
        $blockVersion = (int) Config::get('acf.block.version', 2);
        $uploadDir = wp_upload_dir();
        $relativeUploadDir = (string) ($uploadDir['relative'] ?? '');

        $preparedBlocks = [];

        foreach ($this->registeredBlocks as $name => $args) {
            if (!is_array($args)) {
                continue;
            }

            $name = (string) $name;
            $supports = is_array($args['supports'] ?? null) ? $args['supports'] : [];
            $supports['align'] = (bool) ($supports['align'] ?? false);
            $supports['align_text'] = (bool) ($supports['align_text'] ?? false);
            $supports['align_content'] = (bool) ($supports['align_content'] ?? false);
            $supports['customClassName'] = (bool) ($supports['customClassName'] ?? false);

            $icon = (string) ($args['icon'] ?? 'admin-comments');
            if (str_ends_with($icon, '.svg')) {
                $svgPath = ABSPATH . '/' . ltrim($icon, '/');
                if (is_file($svgPath)) {
                    $svgContent = file_get_contents($svgPath);
                    if ($svgContent !== false) {
                        $icon = $svgContent;
                    }
                }
            }

            $block = [
                '$schema' => 'https://schemas.wp.org/trunk/block.json',
                'apiVersion' => $apiVersion,
                'name' => $name,
                'title' => (string) __t((string) ($args['title'] ?? $name)),
                'description' => (string) __t((string) ($args['description'] ?? '')),
                'render_template' => $args['render_template'] ?? str_replace('{name}', $name, $renderTemplate),
                'category' => $args['category'] ?? 'layout',
                'icon' => $icon,
                'mode' => $args['mode'] ?? 'preview',
                'keywords' => $args['keywords'] ?? [],
                'post_types' => $args['post_types'] ?? [],
                'supports' => $supports,
                'parent' => $args['parent'] ?? null,
                'front' => $args['front'] ?? true,
                'acf_block_version' => $blockVersion,
                'render_callback' => [$this, 'renderBlockCallback'],
            ];

            $previewSetting = $args['preview_image'] ?? $defaultPreview;
            if ($previewSetting) {
                $previewImage = is_string($previewSetting)
                    ? str_replace('{name}', $name, $previewSetting)
                    : $relativeUploadDir . '/blocks/' . $name . '.jpg';

                $block['example'] = [
                    'attributes' => [
                        'mode' => 'preview',
                        'data' => ['_preview_image' => $previewImage],
                    ],
                ];
            }

            $args['block'] = $block;
            $preparedBlocks[$name] = $args;
        }

        if (Config::get('gutenberg.block_sorting', false)) {
            uasort(
                $preparedBlocks,
                static fn (array $a, array $b): int => strcmp(
                    (string) ($a['block']['title'] ?? ''),
                    (string) ($b['block']['title'] ?? '')
                )
            );
        }

        foreach ($preparedBlocks as $name => $args) {
            acf_register_block_type($args['block']);
            $this->fieldFactory->registerFieldGroup($name, $args, 'group', 'block');
        }
    }

    /**
     * @param mixed $block
     * @param mixed $content
     * @param mixed $isPreview
     * @param mixed $postId
     * @param mixed $wpBlock
     * @param mixed $context
     * @return mixed
     */
    public function renderBlockCallback($block, $content = '', $isPreview = false, $postId = 0, $wpBlock = null, $context = null)
    {
        if (is_array($block) && isset($block['post']) && is_array($block['post'])) {
            $currentId = (int) get_the_ID();
            if ($currentId > 0) {
                $post = get_post($currentId);
                if ($post instanceof \WP_Post) {
                    $postCache = wp_cache_get($post->ID, 'posts');
                    if (is_object($postCache)) {
                        foreach ($block['post'] as $key => $value) {
                            if (isset($postCache->$key)) {
                                $postCache->$key = $value;
                            }
                        }
                        wp_cache_set($post->ID, $postCache, 'posts');
                    }

                    if (isset($block['post']['thumbnail_id'])) {
                        $metaCache = wp_cache_get($post->ID, 'post_meta');
                        if (is_array($metaCache)) {
                            $metaCache['_thumbnail_id'] = [$block['post']['thumbnail_id']];
                            wp_cache_set($post->ID, $metaCache, 'post_meta');
                        }
                    }
                }
            }
        }

        return apply_filters('block_render_callback', $block, $content, $isPreview, $postId, $wpBlock, $context);
    }

    /**
     * @param mixed $allowedBlockTypes
     * @param mixed $blockEditorContext
     * @return mixed
     */
    public function filterAllowedBlockTypes($allowedBlockTypes, $blockEditorContext)
    {
        if (
            !is_object($blockEditorContext)
            || empty($blockEditorContext->post)
            || !function_exists('acf_get_store')
        ) {
            return $allowedBlockTypes;
        }

        $store = acf_get_store('block-types');
        if (!$store) {
            return $allowedBlockTypes;
        }

        $blocks = (array) $store->get();
        $fieldGroups = (array) acf_get_field_groups();
        $allowed = [];

        foreach ($blocks as $name => $block) {
            foreach ($fieldGroups as $fieldGroup) {
                if (($fieldGroup['location'][0][0]['value'] ?? '') === $name) {
                    unset($blocks[$name]);

                    if (acf_get_field_group_visibility($fieldGroup, ['block' => $name, 'post_id' => get_the_ID()])) {
                        $allowed[] = $name;
                    }
                }
            }
        }

        return array_merge(array_unique($allowed), array_keys($blocks));
    }

    /**
     * @param mixed $result
     * @param mixed $rule
     * @param mixed $screen
     * @param mixed $fieldGroup
     * @return mixed
     */
    public function matchLocationRules($result, $rule, $screen, $fieldGroup)
    {
        if (!is_array($screen) || !isset($screen['block']) || !is_array($fieldGroup)) {
            return $result;
        }

        $firstGroup = $fieldGroup['location'][0] ?? [];
        if (!is_array($firstGroup)) {
            return false;
        }

        foreach ($firstGroup as $location) {
            if (($location['param'] ?? '') === 'block') {
                return $result;
            }
        }

        return false;
    }

    /**
     * @param mixed $screen
     * @return mixed
     */
    public function injectPostIdIntoBlockScreen($screen)
    {
        if (is_array($screen) && !isset($screen['post_id']) && isset($screen['block'])) {
            $postId = get_the_ID();
            if ($postId) {
                $screen['post_id'] = $postId;
            }
        }

        return $screen;
    }

    public function renderNodeAttributeParserScript(): void
    {
        $nodes = Config::get('acf.block.node', []);
        if (empty($nodes) || !is_array($nodes)) {
            return;
        }

        $encodedRules = wp_json_encode($nodes);
        if (!is_string($encodedRules)) {
            return;
        }

        ?>
        <script>
            (function () {
                if (typeof acf === 'undefined' || typeof acf.addFilter !== 'function') {
                    return;
                }
                const rules = <?= $encodedRules ?>;
                acf.addFilter('acf_blocks_parse_node_attr', function (shortcut, nodeAttr) {
                    if (!Object.prototype.hasOwnProperty.call(rules, nodeAttr.name)) {
                        return shortcut;
                    }
                    const allowedValues = rules[nodeAttr.name];
                    if (!Array.isArray(allowedValues) || allowedValues.length === 0) {
                        return nodeAttr;
                    }
                    for (let i = 0; i < allowedValues.length; i++) {
                        if (String(nodeAttr.value || '').includes(String(allowedValues[i]))) {
                            return nodeAttr;
                        }
                    }
                    return shortcut;
                });
            })();
        </script>
        <?php
    }
}
