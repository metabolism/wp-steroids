<?php

declare(strict_types=1);

namespace WPS\Plugins\AdvancedCustomFields;

use WPS\Support\Config;

class AdvancedCustomFields
{
    /** @var array<string, mixed> */
    private array $registeredPostTypes = [];
    /** @var array<string, mixed> */
    private array $registeredTaxonomies = [];
    private ?FieldFactory $fieldFactory = null;

    public function __construct()
    {
        if (!class_exists('ACF')) {
            return;
        }

        $postTypes = apply_filters('registered_post_types', Config::get('post_type', []));
        $taxonomies = apply_filters('registered_taxonomies', Config::get('taxonomy', []));
        $blocks = apply_filters('registered_blocks', Config::get('block', []));

        $this->registeredPostTypes = is_array($postTypes) ? $postTypes : [];
        $this->registeredTaxonomies = is_array($taxonomies) ? $taxonomies : [];
        $registeredBlocks = is_array($blocks) ? $blocks : [];

        $this->fieldFactory = new FieldFactory();
        $blockRegistrar = new BlockRegistrar($this->fieldFactory, $registeredBlocks);
        $optionsRegistrar = new OptionsPageRegistrar($this->fieldFactory, $this->registeredPostTypes);
        $fieldEnhancer = new FieldEnhancer();

        $blockRegistrar->registerGlobalHooks();
        $optionsRegistrar->registerGlobalHooks();
        $fieldEnhancer->registerGlobalHooks();
        add_action('init', [$this, 'registerEntityFieldGroups']);

        if (is_admin()) {

            $blockRegistrar->registerAdminHooks();
            $optionsRegistrar->registerAdminHooks();
            $fieldEnhancer->registerAdminHooks();
        }
    }

    public function registerEntityFieldGroups(): void
    {
        $this->fieldFactory?->registerConfiguredEntityGroups($this->registeredPostTypes, $this->registeredTaxonomies);
    }
}
