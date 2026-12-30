<?php

declare(strict_types=1);

namespace WPS\Plugins\CarbonFields;

use Carbon_Fields\Block;
use Carbon_Fields\Carbon_Fields;
use Carbon_Fields\Container;
use Carbon_Fields\Field;
use Carbon_Fields\Field\Field as CarbonField;
use WPS\Support\Config;

class CarbonFields
{
    private const COMPLEX_LAYOUTS = ['grid', 'tabbed-horizontal', 'tabbed-vertical'];
    /** @var array<string, mixed> */
    private array $sharedFields = [];
    /** @var array<string, mixed> */
    private array $registeredPostTypes = [];
    /** @var array<string, mixed> */
    private array $registeredTaxonomies = [];
    /** @var array<string, mixed> */
    private array $registeredBlocks = [];

    public function __construct()
    {
        if (!class_exists(Carbon_Fields::class)) {
            return;
        }
        $this->sharedFields = (array) Config::get('carbon_fields.shared_fields', []);

        $postTypes = apply_filters('registered_post_types', Config::get('post_type', []));
        $taxonomies = apply_filters('registered_taxonomies', Config::get('taxonomy', []));
        $blocks = apply_filters('registered_blocks', Config::get('block', []));

        $this->registeredPostTypes = is_array($postTypes) ? $postTypes : [];
        $this->registeredTaxonomies = is_array($taxonomies) ? $taxonomies : [];
        $this->registeredBlocks = is_array($blocks) ? $blocks : [];

        add_filter('carbon_fields_theme_options_container_admin_only_access', '__return_false');
        add_filter('allowed_block_types_all', [$this, 'filterAllowedBlockTypes'], 99, 2);
        add_action('admin_bar_menu', [$this, 'addArchiveOptionsAdminBarLink'], 80);
        add_action('after_setup_theme', [Carbon_Fields::class, 'boot']);
        add_action('carbon_fields_register_fields', [$this, 'registerAllContent']);
        add_action('admin_print_footer_scripts', [$this, 'enqueueAdminStyle']);
    }

    public function registerAllContent(): void
    {
        $this->registerBlocks();
        $this->registerOptionsPages();
        $this->registerGroupFields();
    }

    public function registerGroupFields(): void
    {
        foreach ($this->registeredPostTypes as $postType => $args) {
            if (is_array($args) && isset($args['fields'])) {
                $container = Container::make('post_meta', __t('Settings'));
                $container->where('post_type', '=', (string) $postType);
                $container->set_context('side');
                $this->attachFields($container, $args);
            }
        }

        foreach ($this->registeredTaxonomies as $taxonomy => $args) {
            if (is_array($args) && isset($args['fields'])) {
                $container = Container::make('term_meta', __t('Settings'));
                $container->where('term_taxonomy', '=', (string) $taxonomy);
                $this->attachFields($container, $args);
            }
        }

        $menuPath = Config::get('menu.register', false) ? 'menu.register' : 'menu';
        foreach ((array) Config::get($menuPath, []) as $args) {
            if (is_array($args) && isset($args['fields'])) {
                $container = Container::make('nav_menu_item', __t('Settings'));
                $this->attachFields($container, $args);
            }
        }
    }

    public function registerOptionsPages(): void
    {
        foreach ((array) Config::get('options_page', []) as $optionName => $optionArgs) {
            if (!is_array($optionArgs)) {
                continue;
            }

            $container = Container::make(
                'theme_options',
                __t((string) ($optionArgs['title'] ?? ucfirst((string) $optionName)))
            );
            $this->attachFields($container, $optionArgs);
            $this->applySetters($container, $optionArgs);
        }

        foreach ($this->registeredPostTypes as $postType => $args) {
            if (!is_array($args) || empty($args['has_options'])) {
                continue;
            }

            $container = Container::make('theme_options', __t('Options'));
            $container->set_page_parent('edit.php?post_type=' . $postType);
            $fields = is_array($args['has_options']) ? $args['has_options'] : ($args['fields'] ?? []);
            $this->attachFields($container, ['fields' => $fields]);
        }
    }

    public function registerBlocks(): void
    {
        $renderTemplate = (string) Config::get('gutenberg.render_template', '');
        $defaultPreview = Config::get('gutenberg.preview_image', false);
        $apiVersion = (int) Config::get('carbon_fields.block.api_version', 3);
        $uploadDir = wp_upload_dir();
        $relativeUploadDir = (string) ($uploadDir['relative'] ?? '');

        foreach ($this->registeredBlocks as $blockName => $blockArgs) {
            if (!is_array($blockArgs)) {
                continue;
            }

            $blockName = (string) $blockName;
            $supports = is_array($blockArgs['supports'] ?? null) ? $blockArgs['supports'] : [];
            if ($apiVersion === 3) {
                $supports['mode'] = false;
            }
            $supports['align'] = (bool) ($supports['align'] ?? false);
            $supports['align_text'] = (bool) ($supports['align_text'] ?? false);
            $supports['align_content'] = (bool) ($supports['align_content'] ?? false);
            $supports['customClassName'] = (bool) ($supports['customClassName'] ?? false);

            $icon = (string) ($blockArgs['icon'] ?? 'admin-comments');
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
                'name' => $blockName,
                'title' => (string) __t((string) ($blockArgs['title'] ?? $blockName)),
                'description' => (string) __t((string) ($blockArgs['description'] ?? '')),
                'render_template' => $blockArgs['render_template'] ?? str_replace('{name}', $blockName, $renderTemplate),
                'category' => $blockArgs['category'] ?? 'layout',
                'icon' => $icon,
                'mode' => $blockArgs['mode'] ?? 'preview',
                'keywords' => $blockArgs['keywords'] ?? [],
                'post_types' => $blockArgs['post_types'] ?? [],
                'supports' => $supports,
                'front' => $blockArgs['front'] ?? true,
            ];

            $block['render_callback'] = static function ($fields, $attributes, $innerBlocks) use ($block) {
                $payload = $block;
                $payload['fields'] = $fields;
                apply_filters('block_render_callback', $payload, '', false);
            };

            $previewSetting = $blockArgs['preview_image'] ?? $defaultPreview;
            if ($previewSetting) {
                $previewImage = is_string($previewSetting)
                    ? str_replace('{name}', $blockName, $previewSetting)
                    : $relativeUploadDir . '/blocks/' . $blockName . '.jpg';

                $block['data'] = ['_preview_image' => $previewImage];
            }

            $carbonBlock = Block::make($blockName, $block['title']);
            $this->attachFields($carbonBlock, $blockArgs);
            $this->applySetters($carbonBlock, $block);
        }
    }

    /**
     * @param array<string, mixed> $fieldArgs
     */
    public function createField(string $fieldName, array $fieldArgs): CarbonField
    {
        if (($fieldArgs['type'] ?? '') === 'clone') {
            $componentId = (string) ($fieldArgs['id'] ?? $fieldName);
            $component = $this->sharedFields[$componentId] ?? [];
            unset($fieldArgs['type'], $fieldArgs['id']);
            if (is_array($component)) {
                $fieldArgs = array_merge($component, $fieldArgs);
            }
        }

        $type = (string) ($fieldArgs['type'] ?? 'text');

        if ($type === 'file' && isset($fieldArgs['allow'])) {
            $fieldArgs['type'] = $fieldArgs['allow'];
        } elseif ($type === 'menu') {
            $type = 'select';
            $menus = get_terms(['taxonomy' => 'nav_menu', 'hide_empty' => false]);
            $fieldArgs['options'] = (is_array($menus) && !empty($menus))
                ? array_combine(wp_list_pluck($menus, 'term_id'), wp_list_pluck($menus, 'name'))
                : [];
        } elseif ($type === 'wysiwyg') {
            $type = 'rich_text';
            $fieldArgs['settings'] = array_merge(['media_buttons' => false], (array) ($fieldArgs['settings'] ?? []));
        } elseif ($type === 'link') {
            $type = class_exists('Carbon_Field_UrlPicker\UrlPicker_Field') ? 'urlpicker' : 'text';
        } elseif ($type === 'repeater') {
            $type = 'complex';
            if (!in_array($fieldArgs['layout'] ?? '', self::COMPLEX_LAYOUTS, true)) {
                $fieldArgs['layout'] = 'grid';
            }
        }

        $label = isset($fieldArgs['label']) ? __t((string) $fieldArgs['label']) : null;
        $field = Field::make($type, $fieldName, $label);

        $subDefinitions = $fieldArgs['fields'] ?? $fieldArgs['sub_fields'] ?? null;
        if ($type === 'complex' && is_array($subDefinitions) && !empty($subDefinitions)) {
            $subfields = [];
            foreach ($subDefinitions as $subName => $subArgs) {
                if (is_array($subArgs)) {
                    $subfields[] = $this->createField((string) $subName, $subArgs);
                }
            }

            $field->add_fields($subfields);

            if (!isset($fieldArgs['header_template'])) {
                $firstSubfield = (string) array_key_first($subDefinitions);
                $field->set_header_template('<% if (' . $firstSubfield . ') { %><%- ' . $firstSubfield . ' %><% } %>');
            }

            if (!isset($fieldArgs['collapsed'])) {
                $field->set_collapsed();
            }
        }

        $this->applySetters($field, $fieldArgs);

        if (!isset($fieldArgs['visible_in_rest_api'])) {
            $field->set_visible_in_rest_api();
        }

        return $field;
    }

    /**
     * @param mixed $allowedBlockTypes
     * @param mixed $blockEditorContext
     * @return mixed
     */
    public function filterAllowedBlockTypes($allowedBlockTypes, $blockEditorContext)
    {
        if (!is_object($blockEditorContext) || empty($blockEditorContext->post)) {
            return $allowedBlockTypes;
        }

        if (!is_array($allowedBlockTypes)) {
            $registered = \WP_Block_Type_Registry::get_instance()->get_all_registered();
            $allowedBlockTypes = array_keys($registered);
        }

        $postType = (string) ($blockEditorContext->post->post_type ?? get_post_type((int) ($_GET['post'] ?? 0)));
        $disabled = [];

        foreach ((array) Config::get('block', []) as $blockName => $blockArgs) {
            if (!is_array($blockArgs)) {
                continue;
            }
            $allowedPostTypes = is_array($blockArgs['post_types'] ?? null) ? $blockArgs['post_types'] : [];
            if (!empty($allowedPostTypes) && !in_array($postType, $allowedPostTypes, true)) {
                $disabled[] = 'carbon-fields/' . $blockName;
            }
        }

        return array_values(array_diff($allowedBlockTypes, $disabled));
    }

    /**
     * @param mixed $wpAdminBar
     */
    public function addArchiveOptionsAdminBarLink($wpAdminBar): void
    {
        if (!is_object($wpAdminBar) || is_admin() || !is_post_type_archive()) {
            return;
        }

        $object = get_queried_object();
        if (!is_object($object) || empty($object->name)) {
            return;
        }

        if (
            current_user_can($object->cap->edit_posts ?? 'edit_posts')
            && Config::get('post_type.' . $object->name . '.has_options', false)
        ) {
            $wpAdminBar->add_node([
                'id' => 'archive_options',
                'title' => __t(__t('Edit') . ' ' . __t('options')),
                'href' => get_admin_url(null, '/edit.php?post_type=' . $object->name . '&page=crb_carbon_fields_container_archive_options.php'),
                'meta' => ['class' => 'ab-item'],
            ]);
        }
    }

    public function enqueueAdminStyle(): void
    {
        wp_enqueue_style('wps-carbon_fields', WPS_PLUGIN_URL . 'public/css/carbon_fields.css', [], WPS_VERSION);
    }

    /**
     * @param array<string, mixed> $args
     */
    private function attachFields(object $container, array $args): void
    {
        $fields = [];
        foreach ((array) ($args['fields'] ?? []) as $fieldName => $fieldArgs) {
            if (is_array($fieldArgs)) {
                $fields[] = $this->createField((string) $fieldName, $fieldArgs);
            }
        }

        if (!empty($fields) && method_exists($container, 'add_fields')) {
            $container->add_fields($fields);
        }
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function applySetters(object $target, array $arguments): void
    {
        foreach ($arguments as $key => $value) {
            $method = 'set_' . $key;
            if (method_exists($target, $method)) {
                $target->$method($value);
            }
        }
    }
}
