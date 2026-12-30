<?php

declare(strict_types=1);

namespace WPS\Plugins\AdvancedCustomFields;

use WPS\Support\Config;

class OptionsPageRegistrar
{
    private const EXCLUDED_POST_TYPES = ['post', 'page', 'edition'];

    private FieldFactory $fieldFactory;
    /** @var array<string, mixed> */
    private array $registeredPostTypes;

    /**
     * @param array<string, mixed> $registeredPostTypes
     */
    public function __construct(FieldFactory $fieldFactory, array $registeredPostTypes)
    {
        $this->fieldFactory = $fieldFactory;
        $this->registeredPostTypes = $registeredPostTypes;
    }

    public function registerGlobalHooks(): void
    {
        add_action('admin_bar_menu', [$this, 'addArchiveOptionsAdminBarLink'], 80);
    }

    public function registerAdminHooks(): void
    {
        add_action('init', [$this, 'registerGlobalOptionsPages']);
        add_action('acf/init', [$this, 'registerPostTypeArchiveOptionsPages']);
    }

    public function registerGlobalOptionsPages(): void
    {
        if (!function_exists('acf_add_options_page') || !function_exists('acf_add_options_sub_page')) {
            return;
        }

        acf_add_options_page([
            'autoload' => true,
            'page_title' => __t('Options'),
            'menu_slug' => 'acf-options',
            'capability' => 'edit_theme_options',
        ]);

        $options = array_merge(
            (array) Config::get('options_page', []),
            (array) Config::get('acf.options_page', [])
        );

        foreach ($options as $name => $args) {
            if (is_array($args)) {
                $pageArgs = array_merge([
                    'page_title' => __t($args['title'] ?? ucfirst((string) $name)),
                    'menu_slug' => (string) $name,
                    'autoload' => true,
                    'capability' => 'edit_theme_options',
                ], $args);
            } else {
                $resolvedName = !empty($args) ? (string) $args : (string) $name;
                $pageArgs = [
                    'page_title' => __t(ucfirst($resolvedName)),
                    'menu_slug' => sanitize_title($resolvedName),
                    'autoload' => true,
                    'capability' => 'edit_theme_options',
                ];
            }

            acf_add_options_sub_page($pageArgs);
            $this->fieldFactory->registerFieldGroup((string) $pageArgs['menu_slug'], $pageArgs, 'group', 'options_page');
        }
    }

    public function registerPostTypeArchiveOptionsPages(): void
    {
        if (!function_exists('acf_add_options_sub_page')) {
            return;
        }

        foreach ($this->registeredPostTypes as $postType => $args) {
            $postType = (string) $postType;
            if (in_array($postType, self::EXCLUDED_POST_TYPES, true) || !is_array($args)) {
                continue;
            }

            $hasOptions = $args['has_options'] ?? false;
            $hasArchive = $args['has_archive'] ?? true;
            if (!$hasOptions || !$hasArchive) {
                continue;
            }

            $humanName = ucfirst(str_replace('_', ' ', $postType));

            if (is_string($hasOptions)) {
                $page = [
                    'page_title' => __t($humanName . ' ' . __t(strtolower($hasOptions))),
                    'menu_title' => __t($hasOptions),
                ];
            } else {
                $page = [
                    'page_title' => __t($humanName . ' ' . __t('options')),
                    'menu_title' => __t('Options'),
                ];
            }

            $page['autoload'] = true;
            $page['capability'] = 'edit_theme_options';
            $page['menu_slug'] = 'options_' . $postType;
            $page['parent_slug'] = 'edit.php?post_type=' . $postType;

            acf_add_options_sub_page($page);
            $this->fieldFactory->registerFieldGroup($page['menu_slug'], $args, 'group', 'options_page');
        }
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
                'href' => get_admin_url(null, '/edit.php?post_type=' . $object->name . '&page=options_' . $object->name),
                'meta' => ['class' => 'ab-item'],
            ]);
        }
    }
}
